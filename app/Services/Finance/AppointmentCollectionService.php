<?php

namespace App\Services\Finance;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorPayment;
use App\Models\FacilityUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentCollectionService
{
    public function record(
        DoctorAppointment $appointment,
        int $amountMinor,
        string $method,
        ?string $reference,
        ?string $reason,
        int $revision,
        string $requestKey,
        ?FacilityUser $facilityUser = null,
        ?array $transferProof = null,
        ?Doctor $actorDoctor = null,
    ): DoctorPayment {
        return $this->save(
            $appointment,
            $amountMinor,
            $method,
            $reference,
            $reason,
            $revision,
            $requestKey,
            $facilityUser,
            null,
            $transferProof,
            $actorDoctor,
        );
    }

    public function reverse(
        DoctorPayment $original,
        string $reason,
        int $revision,
        string $requestKey,
        ?FacilityUser $facilityUser = null,
        ?Doctor $actorDoctor = null,
    ): DoctorPayment {
        return $this->save(
            $original->doctorAppointment,
            -$original->amount_minor,
            $original->method,
            $original->reference,
            $reason,
            $revision,
            $requestKey,
            $facilityUser,
            $original,
            null,
            $actorDoctor,
        );
    }

    private function save(
        DoctorAppointment $appointment,
        int $amountMinor,
        string $method,
        ?string $reference,
        ?string $reason,
        int $revision,
        string $requestKey,
        ?FacilityUser $facilityUser = null,
        ?DoctorPayment $original = null,
        ?array $transferProof = null,
        ?Doctor $actorDoctor = null,
    ): DoctorPayment {
        return DB::transaction(function () use ($appointment, $amountMinor, $method, $reference, $reason, $revision, $requestKey, $facilityUser, $original, $transferProof, $actorDoctor): DoctorPayment {
            Doctor::query()->lockForUpdate()->findOrFail($appointment->doctor_id);
            $appointment->refresh()
                ->load(['doctorFacility.facility', 'queueEntry'])
                ->loadSum('payments as paid_minor', 'amount_minor');

            abort_if($appointment->is_test, 409, __('هذا موعد تجريبي؛ لا يسجل تحصيل حقيقي عليه.'));
            abort_if(
                $facilityUser && $facilityUser->facility_id !== $appointment->doctorFacility->facility_id,
                404,
            );

            $kind = $original ? 'reversal' : 'payment';
            $payload = [
                'appointment' => $appointment->id,
                'kind' => $kind,
                'amount' => $amountMinor,
                'method' => $method,
                'reference' => $reference,
                'transfer_proof' => $transferProof ? [
                    'checksum' => $transferProof['checksum'] ?? null,
                    'mime_type' => $transferProof['mime_type'] ?? null,
                    'size' => $transferProof['size'] ?? null,
                ] : null,
                'reason' => $reason,
                'original' => $original?->id,
                'facility_user' => $facilityUser?->id,
            ];
            $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $existing = DoctorPayment::query()
                ->where('doctor_id', $appointment->doctor_id)
                ->where('request_key', $requestKey)
                ->first();

            if ($existing) {
                if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages([
                        'request_key' => __('استُخدم مفتاح العملية لبيانات مختلفة؛ أعد فتح النموذج.'),
                    ]);
                }

                return $existing;
            }

            if ($appointment->revision !== $revision) {
                throw ValidationException::withMessages([
                    'revision' => __('تغيّر الموعد أو التحصيل؛ حدّث البيانات قبل المتابعة.'),
                ]);
            }

            if ($original) {
                if ($original->requestedRefunds()->whereIn('patient_refunds.status', ['pending', 'approved', 'completed'])->exists()) {
                    throw ValidationException::withMessages(['reason' => 'توجد مراجعة استرداد مرتبطة بهذه الدفعة؛ تابعها من إدارة ثيرا.']);
                }
                if ($original->doctor_appointment_id !== $appointment->id
                    || $original->kind !== 'payment'
                    || $original->reversal()->exists()) {
                    throw ValidationException::withMessages([
                        'reason' => __('لا يمكن عكس هذا القيد أو عكسه أكثر من مرة.'),
                    ]);
                }
                if ($appointment->queueEntry) {
                    throw ValidationException::withMessages([
                        'reason' => __('لا يُعكس القيد بعد استدعاء المريض من هذه الشاشة؛ يلزم مسار مراجعة مالية منفصل.'),
                    ]);
                }
            } else {
                if (! in_array($appointment->status, ['confirmed', 'completed'], true)
                    || $appointment->doctorFacility->membership_status !== DoctorFacility::STATUS_ACTIVE
                    || ! $appointment->doctorFacility->facility->is_active) {
                    throw ValidationException::withMessages([
                        'amount' => __('لا يُسجل تحصيل لموعد ملغى أو عدم حضور، أو خارج عضوية ومنشأة نشطتين.'),
                    ]);
                }
                if ($amountMinor > $appointment->remainingMinor()) {
                    throw ValidationException::withMessages([
                        'amount' => __('المبلغ أكبر من المتبقي على هذا الموعد؛ حدّث البيانات قبل المتابعة.'),
                    ]);
                }
            }

            $payment = $appointment->payments()->create([
                'doctor_id' => $appointment->doctor_id,
                'facility_user_id' => $facilityUser?->id,
                'kind' => $kind,
                'amount_minor' => $amountMinor,
                'currency' => $appointment->currency,
                'method' => $method,
                'reference' => $reference,
                'transfer_proof' => $transferProof,
                'reason' => $reason,
                'reversal_of_id' => $original?->id,
                'request_key' => $requestKey,
                'request_fingerprint' => $fingerprint,
                'receipt_snapshot' => $original?->receipt_snapshot ?? [
                    'patient_name' => $appointment->patient_name,
                    'service_name' => $appointment->service_name,
                    'facility_name' => $appointment->doctorFacility->facility->name,
                    'starts_at' => $appointment->starts_at->toIso8601String(),
                    'price_minor' => $appointment->price_minor,
                    'currency' => $appointment->currency,
                ],
            ]);
            $before = [
                'paid_minor' => $appointment->paidMinor(),
                'revision' => $appointment->revision,
            ];
            $appointment->update(['revision' => $appointment->revision + 1]);
            $appointment->events()->create([
                'doctor_id' => $appointment->doctor_id,
                'actor_facility_user_id' => $facilityUser?->id,
                'actor_doctor_id' => $actorDoctor?->id,
                'action' => $original ? 'payment_reversed' : 'payment_recorded',
                'reason' => $reason,
                'before' => $before,
                'after' => [
                    'payment_id' => $payment->id,
                    'amount_minor' => $amountMinor,
                    'currency' => $payment->currency,
                    'paid_minor' => $before['paid_minor'] + $amountMinor,
                    'revision' => $appointment->revision,
                ],
            ]);

            return $payment;
        }, 3);
    }
}
