<?php

namespace App\Models;

use Database\Factories\PatientRefundFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['patient_bank_transfer_id', 'requested_by', 'requested_by_admin', 'request_key', 'request_fingerprint', 'amount_minor', 'currency', 'reason', 'status', 'revision', 'reviewed_by', 'reviewed_at', 'review_reason', 'completed_by', 'completed_at', 'reference', 'proof', 'completion_key', 'completion_fingerprint', 'doctor_payment_id'])]
#[Hidden(['proof', 'request_key', 'request_fingerprint', 'completion_key', 'completion_fingerprint'])]
class PatientRefund extends Model
{
    /** @use HasFactory<PatientRefundFactory> */
    use HasFactory;

    public const STATUSES = ['pending' => 'قيد المراجعة', 'approved' => 'معتمد بانتظار التحويل', 'completed' => 'تم الاسترداد', 'rejected' => 'مرفوض'];

    protected static function booted(): void
    {
        static::updating(function (self $refund): void {
            if ($refund->getOriginal('status') === 'completed') {
                throw new LogicException('لا يعدّل سجل استرداد موثق بإثبات التحويل.');
            }
        });
        static::deleting(function (self $refund): void {
            throw new LogicException('لا يحذف سجل الاسترداد المالي.');
        });
    }

    public function bankTransfer(): BelongsTo
    {
        return $this->belongsTo(PatientBankTransfer::class, 'patient_bank_transfer_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(DoctorPayment::class, 'doctor_payment_id');
    }

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'revision' => 'integer', 'proof' => 'array', 'reviewed_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }
}
