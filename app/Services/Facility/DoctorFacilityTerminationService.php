<?php

namespace App\Services\Facility;

use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use App\Models\FacilityUser;
use App\Notifications\DoctorFacilityTerminationChanged;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DoctorFacilityTerminationService
{
    public function __construct(private readonly FacilityAuditRecorder $auditRecorder) {}

    public function schedule(
        DoctorFacility $doctorFacility,
        FacilityUser $actor,
        CarbonImmutable $effectiveOn,
        string $reason,
    ): DoctorFacility {
        $membership = DB::transaction(function () use ($doctorFacility, $actor, $effectiveOn, $reason): DoctorFacility {
            $membership = DoctorFacility::query()
                ->with(['doctor', 'facility'])
                ->lockForUpdate()
                ->findOrFail($doctorFacility->id);

            if (! in_array($membership->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true)) {
                throw ValidationException::withMessages([
                    'membership' => __('facility_doctors.this_membership_cannot_be_terminated_in_its'),
                ]);
            }

            $before = $membership->only([
                'membership_status', 'termination_effective_on', 'termination_reason', 'terminated_at',
            ]);

            $blockingCount = $this->blockingAppointments($membership, $effectiveOn)->count();
            if ($blockingCount > 0) {
                throw ValidationException::withMessages([
                    'termination_effective_on' => __('facility_doctors.blocking_appointments', ['count' => $blockingCount]),
                ]);
            }

            $membership->update([
                'termination_effective_on' => $effectiveOn->toDateString(),
                'termination_reason' => $reason,
                'termination_scheduled_at' => now('UTC'),
                'terminated_at' => null,
                'terminated_by_id' => $actor->id,
            ]);

            if ($effectiveOn->isSameDay(CarbonImmutable::today(config('thera.schedule_timezone')))) {
                $this->finalizeLocked($membership, $actor);
            }

            $membership->refresh();
            $this->auditRecorder->record(
                $membership->facility_id,
                $actor,
                $membership->terminated_at ? 'doctor_termination_completed' : 'doctor_termination_scheduled',
                'doctor_membership',
                $membership->id,
                $membership->doctor->name,
                $before,
                $membership->only(['membership_status', 'termination_effective_on', 'termination_reason', 'terminated_at']),
                $reason,
            );

            return $membership->fresh(['doctor', 'facility', 'terminatedBy']);
        }, 3);

        $action = $membership->terminated_at ? 'ended' : 'scheduled';
        $membership->doctor->notify(new DoctorFacilityTerminationChanged($membership, $action, $actor));

        return $membership;
    }

    /** @return array{blocking_appointments: int, active_staff: int} */
    public function impact(DoctorFacility $membership, CarbonImmutable $effectiveOn): array
    {
        $blocking = $this->blockingAppointments($membership, $effectiveOn);

        return [
            'blocking_appointments' => (clone $blocking)->count(),
            'active_staff' => $membership->staffAuthorizations()->where('is_active', true)->count(),
        ];
    }

    public function finalizeDue(CarbonImmutable $today): int
    {
        $finalized = 0;
        $membershipIds = DoctorFacility::query()
            ->whereIn('membership_status', [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED])
            ->whereNull('terminated_at')
            ->whereDate('termination_effective_on', '<=', $today->toDateString())
            ->orderBy('id')
            ->pluck('id');

        foreach ($membershipIds as $membershipId) {
            $result = DB::transaction(function () use ($membershipId): ?array {
                $membership = DoctorFacility::query()
                    ->with(['doctor', 'facility', 'terminatedBy'])
                    ->lockForUpdate()
                    ->find($membershipId);

                if (! $membership || $membership->terminated_at || ! in_array($membership->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true)) {
                    return null;
                }

                $beforeStatus = $membership->membership_status;
                $this->finalizeLocked($membership, $membership->terminatedBy);

                return [
                    'membership' => $membership->fresh(['doctor', 'facility', 'terminatedBy']),
                    'before_status' => $beforeStatus,
                ];
            }, 3);

            if (! $result) {
                continue;
            }

            $membership = $result['membership'];

            $membership->doctor->notify(new DoctorFacilityTerminationChanged($membership, 'ended', $membership->terminatedBy));
            $this->auditRecorder->record(
                $membership->facility_id,
                $membership->terminatedBy,
                'doctor_termination_completed',
                'doctor_membership',
                $membership->id,
                $membership->doctor->name,
                ['membership_status' => $result['before_status'], 'terminated_at' => null],
                $membership->only(['membership_status', 'termination_effective_on', 'termination_reason', 'terminated_at']),
                $membership->termination_reason,
            );
            $finalized++;
        }

        return $finalized;
    }

    private function blockingAppointments(DoctorFacility $membership, CarbonImmutable $effectiveOn): HasMany
    {
        return $membership->appointments()
            ->where('starts_at', '>=', $effectiveOn->startOfDay()->utc())
            ->where(function (Builder $query): void {
                $query->where('status', 'confirmed')
                    ->orWhere(function (Builder $pending): void {
                        $pending->where('status', 'pending_payment')
                            ->where('hold_expires_at', '>', now('UTC'));
                    });
            });
    }

    private function finalizeLocked(DoctorFacility $membership, ?FacilityUser $actor): void
    {
        $authorizations = DoctorFacilityStaffAuthorization::query()
            ->where('doctor_facility_id', $membership->id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->get();

        foreach ($authorizations as $authorization) {
            $authorization->update([
                'granted_by_id' => $actor?->id ?? $authorization->granted_by_id,
                'is_active' => false,
            ]);
            $authorization->events()->create([
                'actor_facility_user_id' => $actor?->id,
                'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_REVOKED,
                'before_permissions' => $authorization->permissions,
                'after_permissions' => $authorization->permissions,
                'before_active' => true,
                'after_active' => false,
                'created_at' => now('UTC'),
            ]);
        }

        $membership->update([
            'membership_status' => DoctorFacility::STATUS_ENDED,
            'is_public' => false,
            'terminated_at' => now('UTC'),
        ]);
    }
}
