<?php

namespace App\Models;

use Database\Factories\FacilityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'type', 'city', 'phone', 'email', 'area', 'address', 'bookings_enabled', 'is_active', 'verification_status', 'profile_completed_at'])]
class Facility extends Model
{
    public function checkInCode(): string
    {
        return 'THERA:'.$this->id.':'.hash_hmac('sha256', (string) $this->id, config('app.key'));
    }

    /** @use HasFactory<FacilityFactory> */
    use HasFactory;

    public function doctorMemberships(): HasMany
    {
        return $this->hasMany(DoctorFacility::class);
    }

    public function doctorInvitations(): HasMany
    {
        return $this->hasMany(FacilityDoctorInvitation::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(FacilityUser::class);
    }

    public function specialtyAssignments(): HasMany
    {
        return $this->hasMany(FacilitySpecialty::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(FacilityService::class);
    }

    public function verificationRequests(): HasMany
    {
        return $this->hasMany(FacilityVerificationRequest::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'bookings_enabled' => 'boolean',
            'is_active' => 'boolean',
            'profile_completed_at' => 'datetime',
        ];
    }
}
