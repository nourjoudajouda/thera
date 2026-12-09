<?php

namespace App\Services\Finance;

use App\Models\Admin;
use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\PatientBankTransfer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PatientBankTransferService
{
    /** @return array<string, mixed> */
    public static function bankDetails(): array
    {
        $details = collect(config('patient.bank_transfer'))->only(['bank_name', 'account_holder', 'account_number', 'iban'])->all();
        $configured = filled($details['bank_name']) && filled($details['account_holder']) && (filled($details['account_number']) || filled($details['iban']));
        $demo = ! $configured && app()->environment(['local', 'testing']);

        return [
            ...($demo ? ['bank_name' => 'بنك تجريبي — لا تحول أموالًا', 'account_holder' => 'THERA — حساب تجريبي', 'account_number' => 'TEST-THERA-0001', 'iban' => null] : $details),
            'is_demo' => $demo,
            'available' => (bool) config('patient.bank_transfer.enabled') && ($configured || $demo),
        ];
    }

    public static function amountDue(DoctorAppointment $appointment): int
    {
        $policy = $appointment->payment_policy_snapshot ?? [];
        $required = match ($policy['type'] ?? 'none') {
            'full' => $appointment->price_minor,
            'percentage' => intdiv($appointment->price_minor * (int) ($policy['deposit_percent'] ?? 0) + 99, 100),
            default => 0,
        };
        $depositDue = max(0, $required - $appointment->paidMinor());
        if (in_array($appointment->status, ['pending_payment', 'confirmed'], true) && $depositDue > 0) {
            return min($depositDue, $appointment->remainingMinor());
        }
        if (($appointment->status === 'confirmed' && $appointment->arrived_at && ($policy['remaining_timing'] ?? null) !== 'after_visit')
            || ($appointment->status === 'completed' && ($policy['remaining_timing'] ?? null) === 'after_visit')) {
            return $appointment->remainingMinor();
        }

        return 0;
    }

    public function submit(DoctorAppointment $appointment, User $user, UploadedFile $proof, string $requestKey, ?string $reference): PatientBankTransfer
    {
        abort_unless(self::bankDetails()['available'], 503, 'التحويل البنكي غير متاح حاليًا.');
        $checksum = hash_file('sha256', $proof->getRealPath());
        $fingerprint = hash('sha256', json_encode([$user->id, $checksum, $reference], JSON_THROW_ON_ERROR));
        $storedPath = null;
        try {
            return DB::transaction(function () use ($appointment, $user, $proof, $requestKey, $reference, $checksum, $fingerprint, &$storedPath): PatientBankTransfer {
                Doctor::query()->lockForUpdate()->findOrFail($appointment->doctor_id);
                $appointment->refresh()->loadSum('payments as paid_minor', 'amount_minor');
                $existing = $appointment->bankTransfers()->where('request_key', $requestKey)->first();
                if ($existing) {
                    abort_unless(hash_equals($existing->request_fingerprint, $fingerprint), 409, 'استُخدم مفتاح الإرسال لحوالة مختلفة.');

                    return $existing;
                }
                abort_unless(in_array($appointment->status, ['pending_payment', 'confirmed', 'completed'], true), 409, 'لا يمكن إرفاق حوالة لهذا الموعد.');
                abort_if($appointment->status === 'pending_payment' && (! $appointment->hold_expires_at || $appointment->hold_expires_at->isPast()), 409, 'انتهت مهلة الحجز. احجز موعدًا جديدًا.');
                abort_if($appointment->bankTransfers()->where('status', 'pending')->where('review_expires_at', '>', now())->exists()
                    || $appointment->paymentAttempts()->where('status', 'pending')->exists(), 409, 'توجد دفعة بانتظار المراجعة بالفعل.');
                $amount = self::amountDue($appointment);
                abort_unless($amount > 0, 422, 'لا يوجد مبلغ مستحق الآن.');
                $storedPath = $proof->store('patient-bank-transfers', 'local');
                abort_unless(is_string($storedPath), 500, 'تعذّر حفظ مرفق الحوالة.');
                $deadline = now()->addHours((int) config('patient.bank_transfer.review_hours', 24));
                if ($appointment->status === 'pending_payment' && $appointment->starts_at->isBefore($deadline)) {
                    $deadline = $appointment->starts_at;
                }
                abort_if($deadline->isPast(), 409, 'لا يمكن اعتماد دفعة لموعد انتهى.');
                $transfer = $appointment->bankTransfers()->create([
                    'user_id' => $user->id, 'request_key' => $requestKey, 'request_fingerprint' => $fingerprint,
                    'amount_minor' => $amount, 'currency' => $appointment->currency, 'reference' => $reference,
                    'proof' => ['path' => $storedPath, 'checksum' => $checksum, 'mime_type' => $proof->getMimeType(), 'size' => $proof->getSize()],
                    'status' => 'pending', 'review_expires_at' => $deadline,
                ]);
                if ($appointment->status === 'pending_payment') {
                    $appointment->hold_expires_at = $deadline;
                }
                $appointment->revision++;
                $appointment->save();
                $appointment->events()->create(['doctor_id' => $appointment->doctor_id, 'action' => 'bank_transfer_submitted', 'after' => ['transfer_id' => $transfer->id, 'user_id' => $user->id, 'amount_minor' => $amount]]);

                return $transfer;
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }
    }

    public function review(PatientBankTransfer $transfer, Admin $admin, string $decision, string $reason): void
    {
        abort_unless($admin->is_active, 403);
        DB::transaction(function () use ($transfer, $admin, $decision, $reason): void {
            $appointment = $transfer->doctorAppointment;
            Doctor::query()->lockForUpdate()->findOrFail($appointment->doctor_id);
            $appointment->refresh()->loadSum('payments as paid_minor', 'amount_minor');
            $transfer->refresh();
            abort_unless($transfer->status === 'pending', 409, 'تمت مراجعة هذه الحوالة بالفعل.');
            if ($decision === 'approve') {
                abort_unless(in_array($appointment->status, ['pending_payment', 'confirmed', 'completed'], true)
                    && $transfer->review_expires_at->isFuture()
                    && ($appointment->status !== 'pending_payment' || $appointment->hold_expires_at?->isFuture()), 409, 'انتهت مهلة الحجز أو أُلغي الموعد؛ تحتاج الحوالة مراجعة مالية منفصلة.');
                abort_if($transfer->amount_minor > $appointment->remainingMinor(), 409, 'تغيّر المبلغ المتبقي؛ راجع التحصيل قبل الاعتماد.');
                $appointment->status = $appointment->status === 'pending_payment' ? 'confirmed' : $appointment->status;
                $appointment->hold_expires_at = null;
                $appointment->save();
                if ($appointment->is_test) {
                    $appointment->test_paid_minor += $transfer->amount_minor;
                    $appointment->revision++;
                    $appointment->save();
                } else {
                    $payment = app(AppointmentCollectionService::class)->record(
                        $appointment, $transfer->amount_minor, 'bank_transfer', $transfer->reference,
                        'اعتماد إدارة ثيرا للحوالة #'.$transfer->id, $appointment->revision, (string) Str::uuid(), transferProof: $transfer->proof,
                    );
                    $transfer->doctor_payment_id = $payment->id;
                }
            } elseif ($appointment->status === 'pending_payment' && $appointment->starts_at->isFuture() && $appointment->hold_expires_at?->isFuture()) {
                $appointment->hold_expires_at = now()->addMinutes(60)->min($appointment->starts_at);
                $appointment->revision++;
                $appointment->save();
            }
            $transfer->fill(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_reason' => $reason])->save();
            $appointment->events()->create(['doctor_id' => $appointment->doctor_id, 'action' => 'bank_transfer_'.$transfer->status, 'reason' => $reason, 'after' => ['transfer_id' => $transfer->id, 'admin_id' => $admin->id, 'amount_minor' => $transfer->amount_minor]]);
        });
    }
}
