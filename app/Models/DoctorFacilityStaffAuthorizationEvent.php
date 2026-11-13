<?php

namespace App\Models;

use Database\Factories\DoctorFacilityStaffAuthorizationEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['doctor_facility_staff_authorization_id', 'actor_facility_user_id', 'event_type', 'before_permissions', 'after_permissions', 'before_active', 'after_active', 'created_at'])]
class DoctorFacilityStaffAuthorizationEvent extends Model
{
    /** @use HasFactory<DoctorFacilityStaffAuthorizationEventFactory> */
    use HasFactory;

    public const TYPE_GRANTED = 'granted';

    public const TYPE_UPDATED = 'updated';

    public const TYPE_REVOKED = 'revoked';

    public $timestamps = false;

    public function authorization(): BelongsTo
    {
        return $this->belongsTo(DoctorFacilityStaffAuthorization::class, 'doctor_facility_staff_authorization_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class, 'actor_facility_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'before_permissions' => 'array',
            'after_permissions' => 'array',
            'before_active' => 'boolean',
            'after_active' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
