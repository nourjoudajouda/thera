<?php

namespace App\Models;

use Database\Factories\DoctorFacilityStaffAuthorizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['doctor_facility_id', 'facility_user_id', 'granted_by_id', 'permissions', 'is_active'])]
class DoctorFacilityStaffAuthorization extends Model
{
    /** @use HasFactory<DoctorFacilityStaffAuthorizationFactory> */
    use HasFactory;

    public const PERMISSIONS = [
        'view_appointments' => 'عرض المواعيد',
        'create_appointments' => 'إنشاء موعد',
        'update_appointments' => 'تعديل الموعد',
        'cancel_appointments' => 'إلغاء الموعد',
        'check_in_patients' => 'تسجيل وصول المريض',
        'manage_waiting_queue' => 'إدارة قائمة الانتظار',
        'view_documents' => 'عرض المستندات المعتمدة',
        'print_documents' => 'طباعة المستندات المعتمدة',
    ];

    public function doctorFacility(): BelongsTo
    {
        return $this->belongsTo(DoctorFacility::class);
    }

    public function facilityUser(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class, 'granted_by_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DoctorFacilityStaffAuthorizationEvent::class);
    }

    public function latestEvent(): HasOne
    {
        return $this->hasOne(DoctorFacilityStaffAuthorizationEvent::class)->latestOfMany('created_at');
    }

    public function allows(string $permission): bool
    {
        return $this->is_active && in_array($permission, $this->permissions, true);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
