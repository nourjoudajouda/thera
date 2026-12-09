<?php

namespace App\Models;

use Database\Factories\DoctorAppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

#[Fillable(['doctor_id', 'doctor_patient_id', 'doctor_facility_id', 'doctor_service_id', 'patient_name', 'patient_phone', 'service_name', 'price_minor', 'currency', 'duration_minutes', 'starts_at', 'ends_at', 'status', 'source', 'arrived_at', 'queue_order', 'queue_status', 'notes', 'revision', 'request_key', 'request_fingerprint'])]
class DoctorAppointment extends Model
{
    /** @use HasFactory<DoctorAppointmentFactory> */
    use HasFactory;

    public const STATUSES = ['pending_payment' => 'بانتظار الدفع', 'expired' => 'انتهت مهلة الدفع', 'confirmed' => 'مؤكد', 'cancelled' => 'ملغى', 'completed' => 'مكتمل', 'no_show' => 'لم يحضر'];

    public const SOURCE_PATIENT_APP = 'patient_app';

    public const SOURCE_DOCTOR = 'doctor';

    public const SOURCE_FACILITY = 'facility';

    public const QUEUE_STATUSES = ['late' => 'متأخر', 'departed' => 'غادر'];

    protected static function booted(): void
    {
        static::saving(function (self $appointment): void {
            if ($appointment->is_test && $appointment->status === 'cancelled') {
                $centralBalance = $appointment->exists
                    ? (int) $appointment->bankTransfers()->where('status', 'approved')->sum('amount_minor') - (int) $appointment->refunds()->where('patient_refunds.status', 'completed')->sum('patient_refunds.amount_minor')
                    : 0;
                $appointment->test_paid_minor = min(max(0, (int) $appointment->test_paid_minor), max(0, $centralBalance));
            }
            if ($appointment->doctor_patient_id && (! $appointment->exists || $appointment->isDirty(['doctor_patient_id', 'doctor_id']))) {
                if (! DoctorPatient::whereKey($appointment->doctor_patient_id)->where('doctor_id', $appointment->doctor_id)->exists()) {
                    throw ValidationException::withMessages(['doctor_patient_id' => 'ملف المريض لا يتبع هذا الطبيب.']);
                }
            }
            if ($appointment->exists && $appointment->getOriginal('doctor_patient_id') && $appointment->isDirty(['doctor_patient_id', 'doctor_id'])) {
                throw ValidationException::withMessages(['doctor_patient_id' => 'هوية المستفيد وبياناته المحفوظة لا تبدل بعد الربط.']);
            }
            if ($appointment->status !== 'completed' || ($appointment->exists && ! $appointment->isDirty(['status', 'arrived_at']))) {
                return;
            }

            if (! $appointment->arrived_at) {
                throw ValidationException::withMessages(['status' => 'لا يمكن إكمال الموعد قبل تسجيل حضور المريض وإغلاق زيارته الطبية.']);
            }

            if (! $appointment->exists || ! $appointment->visit()->where('doctor_id', $appointment->doctor_id)->where('doctor_facility_id', $appointment->doctor_facility_id)->where('status', 'completed')->whereNotNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['status' => 'إكمال الموعد يتطلب زيارة طبية مغلقة مرتبطة به.']);
            }
        });
        static::updated(function (self $appointment): void {
            if ($appointment->is_test && $appointment->wasChanged('status') && $appointment->status === 'cancelled') {
                PatientPaymentAttempt::where('doctor_appointment_id', $appointment->id)->whereIn('status', ['succeeded', 'pending'])->update(['status' => 'reversed']);
            }
        });
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(DoctorPatient::class, 'doctor_patient_id');
    }

    public function visit(): HasOne
    {
        return $this->hasOne(DoctorVisit::class);
    }

    public function doctorFacility(): BelongsTo
    {
        return $this->belongsTo(DoctorFacility::class);
    }

    public function doctorService(): BelongsTo
    {
        return $this->belongsTo(DoctorService::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(DoctorAppointmentEvent::class)->orderBy('id');
    }

    public function latestChange(): HasOne
    {
        return $this->hasOne(DoctorAppointmentEvent::class)->ofMany(['id' => 'max'], fn (Builder $query) => $query->whereIn('action', ['rescheduled', 'cancelled']));
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PatientPaymentAttempt::class);
    }

    public function bankTransfers(): HasMany
    {
        return $this->hasMany(PatientBankTransfer::class);
    }

    public function refunds(): HasManyThrough
    {
        return $this->hasManyThrough(PatientRefund::class, PatientBankTransfer::class);
    }

    public function latestBankTransfer(): HasOne
    {
        return $this->hasOne(PatientBankTransfer::class)->latestOfMany();
    }

    public function priceForDisplay(): string
    {
        return self::formatMoney($this->price_minor, $this->currency);
    }

    public static function formatMoney(int $amount, string $currency): string
    {
        $decimals = (int) config('thera.currencies.'.$currency.'.decimals', 2);
        $absolute = abs($amount);
        $scale = 10 ** $decimals;

        return ($amount < 0 ? '-' : '').intdiv($absolute, $scale).($decimals ? '.'.str_pad((string) ($absolute % $scale), $decimals, '0', STR_PAD_LEFT) : '');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DoctorPayment::class);
    }

    public function platformPayments(): HasMany
    {
        return $this->hasMany(DoctorPayment::class)->where(fn (Builder $query) => $query
            ->whereHas('bankTransfer', fn (Builder $transfer) => $transfer->where('status', 'approved'))
            ->orWhereHas('original.bankTransfer', fn (Builder $transfer) => $transfer->where('status', 'approved'))
            ->orWhereHas('refund.bankTransfer', fn (Builder $transfer) => $transfer->where('status', 'approved')));
    }

    public function queueEntry(): HasOne
    {
        return $this->hasOne(DoctorQueueEntry::class);
    }

    public function paidMinor(): int
    {
        return (int) ($this->paid_minor ?? 0) + ($this->is_test ? (int) $this->test_paid_minor : 0);
    }

    public function remainingMinor(): int
    {
        return max(0, $this->price_minor - $this->paidMinor());
    }

    public function paymentStatus(): string
    {
        return $this->remainingMinor() === 0 ? 'paid' : ($this->paidMinor() > 0 ? 'partial' : 'unpaid');
    }

    public function queueState(): string
    {
        if ($this->status !== 'confirmed' || ! $this->starts_at->setTimezone(config('thera.schedule_timezone'))->isToday()) {
            return 'closed';
        }

        return $this->receptionState();
    }

    public function receptionState(): string
    {
        if (! in_array($this->status, ['confirmed', 'completed', 'no_show'], true)) {
            return 'closed';
        }
        if ($this->status === 'completed' || $this->visit?->closed_at) {
            return 'completed';
        }
        if ($this->status === 'no_show') {
            return 'no_show';
        }
        if ($this->visit) {
            return 'in_visit';
        }
        if (array_key_exists((string) $this->queue_status, self::QUEUE_STATUSES)) {
            return $this->queue_status;
        }
        if (! $this->arrived_at) {
            return 'not_arrived';
        }
        $requiresCollection = $this->payment_policy_snapshot ? ($this->payment_policy_snapshot['remaining_timing'] ?? 'before_visit') !== 'after_visit' : $this->doctor->requiresCollectionBeforeVisit();
        if ($this->remainingMinor() > 0 && $requiresCollection) {
            return 'waiting_payment';
        }

        return $this->queueEntry ? 'called' : 'ready';
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return $this->only(['doctor_facility_id', 'doctor_service_id', 'service_name', 'price_minor', 'currency', 'duration_minutes', 'starts_at', 'ends_at', 'status', 'arrived_at', 'queue_order', 'queue_status', 'revision']);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payment_policy_snapshot' => 'array', 'hold_expires_at' => 'immutable_datetime', 'is_test' => 'boolean', 'test_paid_minor' => 'integer', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'arrived_at' => 'immutable_datetime', 'queue_order' => 'integer', 'price_minor' => 'integer', 'duration_minutes' => 'integer', 'revision' => 'integer'];
    }
}
