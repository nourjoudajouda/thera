<?php

namespace App\Models;

use Database\Factories\DoctorPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

#[Fillable(['doctor_appointment_id', 'doctor_id', 'facility_user_id', 'kind', 'amount_minor', 'currency', 'method', 'reference', 'transfer_proof', 'reason', 'reversal_of_id', 'request_key', 'request_fingerprint', 'receipt_snapshot'])]
class DoctorPayment extends Model
{
    /** @use HasFactory<DoctorPaymentFactory> */
    use HasFactory;

    public const METHODS = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي مسجل يدويًا'];

    protected static function booted(): void
    {
        static::updating(function (self $payment): void {
            throw new LogicException('لا يعدّل قيد التحصيل؛ يُسجّل قيد عكسي مستقل مع السبب.');
        });
        static::deleting(function (self $payment): void {
            throw new LogicException('لا يجوز حذف قيد التحصيل.');
        });
    }

    public function doctorAppointment(): BelongsTo
    {
        return $this->belongsTo(DoctorAppointment::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function facilityUser(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class);
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function bankTransfer(): HasOne
    {
        return $this->hasOne(PatientBankTransfer::class);
    }

    public function refund(): HasOne
    {
        return $this->hasOne(PatientRefund::class);
    }

    public function requestedRefunds(): HasManyThrough
    {
        return $this->hasManyThrough(PatientRefund::class, PatientBankTransfer::class, 'doctor_payment_id', 'patient_bank_transfer_id');
    }

    public function receiptReference(): string
    {
        return 'THR-'.$this->created_at->format('Y').'-'.str_pad((string) $this->id, 7, '0', STR_PAD_LEFT);
    }

    public function amountForDisplay(): string
    {
        return DoctorAppointment::formatMoney($this->amount_minor, $this->currency);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'transfer_proof' => 'array',
            'receipt_snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
