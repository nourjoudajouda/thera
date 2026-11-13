<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FacilityDashboardController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): Response
    {
        $facilityUser = $request->user('facility');
        $facility = $facilityUser->facility;
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $memberships = DoctorFacility::query()->where('facility_id', $facility->id);
        $membershipIds = (clone $memberships)->pluck('id');
        $todayAppointments = DoctorAppointment::query()
            ->whereIn('doctor_facility_id', $membershipIds)
            ->where('starts_at', '>=', $today->utc())
            ->where('starts_at', '<', $today->addDay()->utc());
        $upcomingAppointments = (clone $todayAppointments)
            ->with(['doctorFacility.doctor', 'visit'])
            ->withSum('payments as paid_minor', 'amount_minor')
            ->orderBy('starts_at')
            ->limit(5)
            ->get();
        $counts = [
            'appointments' => (clone $todayAppointments)->count(),
            'expected' => (clone $todayAppointments)->whereIn('status', ['confirmed', 'completed'])->count(),
            'completed' => (clone $todayAppointments)->where('status', 'completed')->count(),
            'arrived' => (clone $todayAppointments)->whereNotNull('arrived_at')->count(),
            'waiting' => (clone $todayAppointments)->where('status', 'confirmed')->whereNotNull('arrived_at')->count(),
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
}
