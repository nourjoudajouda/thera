<?php

namespace App\Models;

use Database\Factories\FacilityUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['facility_id', 'name', 'email', 'phone', 'password', 'role', 'status', 'terms_accepted_at'])]
#[Hidden(['password', 'remember_token'])]
class FacilityUser extends Authenticatable
{
    /** @use HasFactory<FacilityUserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = [
        'owner' => 'مالك المركز',
        'admin' => 'مدير المركز',
        'manager' => 'مشرف تشغيل',
        'receptionist' => 'موظف استقبال',
        'finance' => 'موظف مالي',
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function doctorStaffAuthorizations(): HasMany
    {
        return $this->hasMany(DoctorFacilityStaffAuthorization::class);
    }

    public function grantedDoctorStaffAuthorizations(): HasMany
    {
        return $this->hasMany(DoctorFacilityStaffAuthorization::class, 'granted_by_id');
    }

    public function accountEvents(): HasMany
    {
        return $this->hasMany(FacilityUserEvent::class);
    }

    public function performedAccountEvents(): HasMany
    {
        return $this->hasMany(FacilityUserEvent::class, 'actor_facility_user_id');
    }

    public function latestAccountEvent(): HasOne
    {
        return $this->hasOne(FacilityUserEvent::class)->latestOfMany('created_at');
    }

    public function canManageDoctorStaffAuthorizations(): bool
    {
        return $this->status === 'active'
            && in_array($this->role, ['owner', 'admin', 'manager'], true);
    }

    public function canManageFacilityDoctors(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin', 'manager'], true);
    }

    public function canManageFacilityProfile(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin'], true);
    }

    public function canManageFacilityUsers(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin'], true);
    }

    public function canViewFacilityAuditLog(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin'], true);
    }

    public function canViewFacilityReports(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin', 'manager', 'finance'], true);
    }

    public function canManageFacilityServices(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin', 'manager'], true);
    }

    public function canManageFacilitySchedules(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin', 'manager'], true);
    }

    public function canManageFacilityCollections(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin', 'manager', 'receptionist', 'finance'], true);
    }

    public function canManageAllFacilityAppointments(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && in_array($this->role, ['owner', 'admin', 'manager'], true);
    }

    public function canAccessDoctorAppointments(DoctorFacility $membership, string $permission): bool
    {
        if ($this->status !== self::STATUS_ACTIVE || $this->facility_id !== $membership->facility_id) {
            return false;
        }

        if ($this->canManageAllFacilityAppointments()) {
            return true;
        }

        return $this->doctorStaffAuthorizations()
            ->where('doctor_facility_id', $membership->id)
            ->where('is_active', true)
            ->whereJsonContains('permissions', $permission)
            ->exists();
    }

    /** @return array<int, int> */
    public function accessibleDoctorFacilityIds(?string $permission = null): array
    {
        if ($this->canManageAllFacilityAppointments()) {
            return DoctorFacility::query()
                ->where('facility_id', $this->facility_id)
                ->pluck('id')
                ->all();
        }

        return $this->doctorStaffAuthorizations()
            ->where('is_active', true)
            ->when($permission !== null, fn (Builder $query): Builder => $query
                ->whereJsonContains('permissions', $permission))
            ->whereHas('doctorFacility', fn (Builder $query): Builder => $query
                ->where('facility_id', $this->facility_id))
            ->pluck('doctor_facility_id')
            ->all();
    }

    public function canManageFacilityUser(FacilityUser $facilityUser): bool
    {
        if (! $this->canManageFacilityUsers()
            || $this->facility_id !== $facilityUser->facility_id
            || $this->is($facilityUser)
            || $facilityUser->role === 'owner') {
            return false;
        }

        return $this->role === 'owner' || $facilityUser->role !== 'admin';
    }

    /** @return array<string, string> */
    public function assignableFacilityUserRoles(): array
    {
        $roles = self::ROLES;
        unset($roles['owner']);

        if ($this->role === 'admin') {
            unset($roles['admin']);
        }

        return $roles;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
