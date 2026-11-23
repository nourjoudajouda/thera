<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DoctorFacilityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['doctor_id', 'facility_id', 'specialty_id', 'role', 'membership_status', 'rejection_reason', 'termination_effective_on', 'termination_reason', 'termination_scheduled_at', 'terminated_at', 'terminated_by_id', 'is_public'])]
class DoctorFacility extends Model
{
    /** @use HasFactory<DoctorFacilityFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING = 'pending';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_ENDED = 'ended';

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(DoctorService::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(DoctorAppointment::class);
    }

    public function staffAuthorizations(): HasMany
    {
        return $this->hasMany(DoctorFacilityStaffAuthorization::class);
    }

    public function schedule(): HasOne
    {
        return $this->hasOne(DoctorSchedule::class);
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    public function terminatedBy(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class, 'terminated_by_id');
    }

    public function hasScheduledTermination(): bool
    {
        return $this->termination_effective_on !== null && $this->terminated_at === null;
    }

    public function acceptsBookingsOn(\DateTimeInterface|string $date): bool
    {
        if ($this->membership_status !== self::STATUS_ACTIVE) {
            return false;
        }

        if (! $this->termination_effective_on) {
            return true;
        }

        $bookingDate = CarbonImmutable::parse($date, config('thera.schedule_timezone'))->toDateString();

        return $bookingDate < $this->termination_effective_on->toDateString();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'termination_effective_on' => 'immutable_date',
            'termination_scheduled_at' => 'immutable_datetime',
            'terminated_at' => 'immutable_datetime',
            'is_public' => 'boolean',
        ];
    }
}
