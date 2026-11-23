<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\FacilityUser;
use App\Services\Facility\FacilityReception;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FacilityDashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, FacilityReception $reception): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $facility = $facilityUser->facility;
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $memberships = DoctorFacility::query()
            ->where('facility_id', $facility->id)
            ->whereIn('id', $facilityUser->accessibleDoctorFacilityIds('view_appointments'));
        $membershipIds = (clone $memberships)->pluck('id');
        $todayAppointments = DoctorAppointment::query()
            ->whereIn('doctor_facility_id', $membershipIds)
            ->where('starts_at', '>=', $today->utc())
            ->where('starts_at', '<', $today->addDay()->utc());
        $upcomingAppointments = (clone $todayAppointments)
            ->with(['doctor:id,name,account_preferences', 'doctorFacility.doctor', 'queueEntry', 'visit'])
            ->withSum('payments as paid_minor', 'amount_minor')
            ->orderBy('starts_at')
            ->limit(5)
            ->get()
            ->each(fn (DoctorAppointment $appointment) => $appointment->setAttribute('reception_state', $appointment->receptionState()));
        $counts = [
            ...$reception->summary($reception->appointmentsForDay($membershipIds->all(), $today)),
            'appointments' => (clone $todayAppointments)->count(),
            'capacity' => $this->remainingCapacity(clone $memberships, $today, $facility->is_active && $facility->bookings_enabled),
            'doctors' => (clone $memberships)
                ->where('membership_status', DoctorFacility::STATUS_ACTIVE)
                ->count(),
            'doctors_total' => (clone $memberships)
                ->whereNot('membership_status', DoctorFacility::STATUS_REJECTED)
                ->count(),
        ];

        return response()->view('facility.dashboard', compact(
            'facilityUser',
            'facility',
            'today',
            'counts',
            'upcomingAppointments',
        ))->header('Cache-Control', 'private, no-store');
    }

    private function remainingCapacity(Builder $memberships, CarbonImmutable $day, bool $bookingsEnabled): int
    {
        if (! $bookingsEnabled) {
            return 0;
        }
        $memberships = $memberships->where('membership_status', DoctorFacility::STATUS_ACTIVE)
            ->whereHas('doctor', fn (Builder $query): Builder => $query->where('verification_status', 'verified'))
            ->with(['schedule.exceptions', 'services' => fn (HasMany $query): HasMany => $query->where('is_active', true)])
            ->withCount(['appointments as booked_today' => fn (Builder $query): Builder => $query
                ->where('starts_at', '<', $day->addDay()->utc())->where('ends_at', '>', $day->utc())
                ->whereNotIn('status', ['cancelled', 'expired'])
                ->where(fn (Builder $query): Builder => $query->where('status', '!=', 'pending_payment')->orWhere('hold_expires_at', '>', now()))])
            ->get();

        return $memberships->sum(function (DoctorFacility $membership) use ($day): int {
            $schedule = $membership->schedule;
            if (! $schedule?->is_active || ! $membership->acceptsBookingsOn($day)) {
                return 0;
            }
            $serviceIds = collect($schedule->periodsForDate($day))->flatMap(fn (array $period): array => $period['service_ids'] ?? []);
            if ($membership->services->whereIn('id', $serviceIds)->isEmpty()) {
                return 0;
            }

            return max(0, $schedule->daily_capacity - $membership->booked_today);
        });
    }
}
