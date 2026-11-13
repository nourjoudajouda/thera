<?php

namespace App\Models;

use Database\Factories\FacilityUserEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['facility_user_id', 'actor_facility_user_id', 'event_type', 'before_role', 'after_role', 'before_status', 'after_status', 'created_at'])]
class FacilityUserEvent extends Model
{
    /** @use HasFactory<FacilityUserEventFactory> */
    use HasFactory;

    public const TYPE_CREATED = 'created';

    public const TYPE_UPDATED = 'updated';

    public const TYPE_DEACTIVATED = 'deactivated';

    public const TYPE_REACTIVATED = 'reactivated';

    public const TYPE_PASSWORD_CHANGED = 'password_changed';

    public $timestamps = false;

    public function facilityUser(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class, 'actor_facility_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
