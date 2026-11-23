<?php

namespace App\Services\Facility;

use App\Models\FacilityAdministrativeEvent;
use App\Models\FacilityUser;

class FacilityAuditRecorder
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(
        int $facilityId,
        ?FacilityUser $actor,
        string $action,
        string $subjectType,
        int|string|null $subjectId,
        string $subjectLabel,
        array $before,
        array $after,
        ?string $reason = null,
        ?string $contextLabel = null,
    ): FacilityAdministrativeEvent {
        return FacilityAdministrativeEvent::query()->create([
            'facility_id' => $facilityId,
            'actor_facility_user_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => is_numeric($subjectId) ? (int) $subjectId : null,
            'subject_label' => $subjectLabel,
            'context_label' => $contextLabel,
            'reason' => $reason,
            'before' => $before ?: null,
            'after' => $after ?: null,
            'occurred_at' => now('UTC'),
        ]);
    }
}
