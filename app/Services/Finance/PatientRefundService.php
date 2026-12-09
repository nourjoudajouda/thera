<?php

namespace App\Services\Finance;

use App\Models\Admin;
use App\Models\Doctor;
use App\Models\DoctorPayment;
use App\Models\PatientBankTransfer;
use App\Models\PatientRefund;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class PatientRefundService
{
    public function available(PatientBankTransfer $transfer): int
    {
        if ($transfer->status !== 'approved' || $transfer->doctorAppointment->status !== 'cancelled') {
            return 0;
        }
        $refunded = (int) ($transfer->relationLoaded('refunds')
            ? $transfer->refunds->where('status', 'completed')->sum('amount_minor')
            : $transfer->refunds()->where('status', 'completed')->sum('amount_minor'));
        if ($transfer->doctorAppointment->is_test) {
            return max(0, min($transfer->amount_minor - $refunded, $transfer->doctorAppointment->test_paid_minor));
        }
        $payment = $transfer->payment;
        if (! $payment || $payment->kind !== 'payment' || ($payment->relationLoaded('reversal') ? $payment->reversal !== null : $payment->reversal()->exists())) {
            return 0;
        }

        return max(0, min($transfer->amount_minor, $payment->amount_minor) - $refunded);
    }

    public function request(PatientBankTransfer $transfer, User|Admin $actor, string $requestKey, string $reason): PatientRefund
    {
        abort_if($actor instanceof Admin && ! $actor->is_active, 403);

        return DB::transaction(function () use ($transfer, $actor, $requestKey, $reason): PatientRefund {
            Doctor::query()->lockForUpdate()->findOrFail($transfer->doctorAppointment->doctor_id);
            $transfer->refresh()->load('doctorAppointment', 'payment');
            $fingerprint = hash('sha256', json_encode([$actor::class, $actor->id, $reason], JSON_THROW_ON_ERROR));
            $existing = $transfer->refunds()->where('request_key', $requestKey)->first();
            if ($existing) {
                abort_unless(hash_equals($existing->request_fingerprint, $fingerprint), 409, 'استُخدم مفتاح الطلب لبيانات مختلفة.');

                return $existing;
            }
            $amount = $this->available($transfer);
            abort_unless($amount > 0, 409, 'لا يوجد رصيد متاح للاسترداد من هذه الحوالة.');
            abort_if($transfer->refunds()->whereIn('status', ['pending', 'approved'])->exists(), 409, 'يوجد طلب استرداد جارٍ لهذه الحوالة.');
            $refund = $transfer->refunds()->create([
                'requested_by' => $actor instanceof User ? $actor->id : null,
                'requested_by_admin' => $actor instanceof Admin ? $actor->id : null,
                'request_key' => $requestKey, 'request_fingerprint' => $fingerprint,
                'amount_minor' => $amount, 'currency' => $transfer->currency, 'reason' => $reason, 'status' => 'pending',
            ]);
            $transfer->doctorAppointment->events()->create(['doctor_id' => $transfer->doctorAppointment->doctor_id, 'action' => 'refund_requested', 'reason' => $reason, 'after' => ['refund_id' => $refund->id, 'transfer_id' => $transfer->id, 'user_id' => $refund->requested_by, 'admin_id' => $refund->requested_by_admin]]);

            return $refund;
        });
    }

    public function decide(PatientRefund $refund, Admin $admin, string $decision, int $revision, string $reason, ?int $amount): void
    {
        abort_unless($admin->is_active, 403);
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);
        DB::transaction(function () use ($refund, $admin, $decision, $revision, $reason, $amount): void {
            Doctor::query()->lockForUpdate()->findOrFail($refund->bankTransfer->doctorAppointment->doctor_id);
            $refund->refresh()->load('bankTransfer.doctorAppointment', 'bankTransfer.payment');
            abort_unless($refund->status === 'pending' && $refund->revision === $revision, 409, 'تغيّر طلب الاسترداد؛ حدّث الصفحة.');
            if ($decision === 'approve') {
                if (! $amount || $amount < 1 || $amount > $refund->amount_minor || $amount > $this->available($refund->bankTransfer)) {
                    throw ValidationException::withMessages(['amount' => 'مبلغ الاسترداد يجب أن يكون موجبًا ولا يتجاوز الرصيد المتاح أو المبلغ المطلوب.']);
                }
                $refund->amount_minor = $amount;
            }
            $refund->fill(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'review_reason' => $reason, 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'revision' => $refund->revision + 1])->save();
            $refund->bankTransfer->doctorAppointment->events()->create(['doctor_id' => $refund->bankTransfer->doctorAppointment->doctor_id, 'action' => 'refund_'.$refund->status, 'reason' => $reason, 'after' => ['refund_id' => $refund->id, 'admin_id' => $admin->id, 'amount_minor' => $refund->amount_minor]]);
        });
    }

    public function complete(PatientRefund $refund, Admin $admin, int $revision, string $requestKey, string $reference, UploadedFile $proof): void
    {
        abort_unless($admin->is_active, 403);
        $checksum = hash_file('sha256', $proof->getRealPath());
        $fingerprint = hash('sha256', json_encode([$reference, $checksum], JSON_THROW_ON_ERROR));
        $path = null;
        try {
            DB::transaction(function () use ($refund, $admin, $revision, $requestKey, $reference, $proof, $checksum, $fingerprint, &$path): void {
                Doctor::query()->lockForUpdate()->findOrFail($refund->bankTransfer->doctorAppointment->doctor_id);
                $refund->refresh()->load('bankTransfer.doctorAppointment', 'bankTransfer.payment');
                if ($refund->status === 'completed') {
                    abort_unless($refund->completion_key === $requestKey && hash_equals($refund->completion_fingerprint, $fingerprint), 409, 'تم توثيق الاسترداد بالفعل ببيانات أخرى.');

                    return;
                }
                abort_unless($refund->status === 'approved' && $refund->revision === $revision, 409, 'اعتمد طلب الاسترداد وحدّث الصفحة قبل توثيق التحويل.');
                abort_if($refund->amount_minor > $this->available($refund->bankTransfer), 409, 'تغيّر الرصيد المتاح؛ راجع القيود المالية.');
                $path = $proof->store('patient-refunds', 'local');
                abort_unless(is_string($path), 500, 'تعذّر حفظ إثبات الاسترداد.');
                $evidence = ['path' => $path, 'checksum' => $checksum, 'mime_type' => $proof->getMimeType(), 'size' => $proof->getSize()];
                $appointment = $refund->bankTransfer->doctorAppointment;
                if ($appointment->is_test) {
                    $appointment->test_paid_minor -= $refund->amount_minor;
                } else {
                    $original = $refund->bankTransfer->payment;
                    $payment = DoctorPayment::create([
                        'doctor_appointment_id' => $appointment->id, 'doctor_id' => $appointment->doctor_id,
                        'kind' => 'refund', 'amount_minor' => -$refund->amount_minor, 'currency' => $refund->currency,
                        'method' => 'bank_transfer', 'reference' => $reference,
                        'reason' => $refund->review_reason, 'request_key' => $requestKey, 'request_fingerprint' => $fingerprint,
                        'receipt_snapshot' => $original->receipt_snapshot + ['original_payment_id' => $original->id, 'refund_id' => $refund->id],
                    ]);
                    $refund->doctor_payment_id = $payment->id;
                }
                $appointment->revision++;
                $appointment->save();
                $refund->fill(['status' => 'completed', 'completed_by' => $admin->id, 'completed_at' => now(), 'reference' => $reference, 'proof' => $evidence, 'completion_key' => $requestKey, 'completion_fingerprint' => $fingerprint, 'revision' => $refund->revision + 1])->save();
                $appointment->events()->create(['doctor_id' => $appointment->doctor_id, 'action' => 'refund_completed', 'reason' => $refund->review_reason, 'after' => ['refund_id' => $refund->id, 'admin_id' => $admin->id, 'payment_id' => $refund->doctor_payment_id, 'amount_minor' => $refund->amount_minor, 'is_test' => $appointment->is_test]]);
            });
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }
}
