<?php

namespace App\Models;

use Database\Factories\PatientBankTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['doctor_appointment_id', 'user_id', 'request_key', 'request_fingerprint', 'amount_minor', 'currency', 'reference', 'proof', 'status', 'reviewed_by', 'reviewed_at', 'review_reason', 'review_expires_at', 'doctor_payment_id'])]
#[Hidden(['proof', 'request_fingerprint', 'request_key'])]
class PatientBankTransfer extends Model
{
    /** @use HasFactory<PatientBankTransferFactory> */
    use HasFactory;

    public function doctorAppointment(): BelongsTo
    {
        return $this->belongsTo(DoctorAppointment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(PatientRefund::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(DoctorPayment::class, 'doctor_payment_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['proof' => 'array', 'amount_minor' => 'integer', 'reviewed_at' => 'immutable_datetime', 'review_expires_at' => 'immutable_datetime'];
    }
}
