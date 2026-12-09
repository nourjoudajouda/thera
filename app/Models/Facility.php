<?php

namespace App\Models;

use Database\Factories\FacilityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'type', 'city', 'phone', 'email', 'area', 'address', 'logo_path', 'photo_path', 'latitude', 'longitude', 'location_url', 'responsible_name', 'responsible_job_title', 'administrative_phone', 'administrative_email', 'bookings_enabled', 'is_active', 'verification_status', 'profile_completed_at'])]
class Facility extends Model
{
    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    public function publishedReviews(): HasMany
    {
        return $this->hasMany(FacilityReview::class)->where('status', 'approved');
    }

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

    public function operationalDepartments(): HasMany
    {
        return $this->hasMany(OperationalDepartment::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'bookings_enabled' => 'boolean',
            'is_active' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'profile_completed_at' => 'datetime',
        ];
    }
}
