<?php

namespace App\Models;

use Database\Factories\FacilityAdministrativeEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['facility_id', 'actor_facility_user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'context_label', 'reason', 'before', 'after', 'occurred_at'])]
class FacilityAdministrativeEvent extends Model
{
    /** @use HasFactory<FacilityAdministrativeEventFactory> */
    use HasFactory;

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class, 'actor_facility_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
