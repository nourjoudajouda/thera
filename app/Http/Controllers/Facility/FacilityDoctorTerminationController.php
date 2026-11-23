<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\StoreFacilityDoctorTerminationRequest;
use App\Models\DoctorFacility;
use App\Services\Facility\DoctorFacilityTerminationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class FacilityDoctorTerminationController extends Controller
{
    public function store(
        StoreFacilityDoctorTerminationRequest $request,
        DoctorFacility $doctorFacility,
        DoctorFacilityTerminationService $terminationService,
    ): JsonResponse|RedirectResponse {
        $membership = $terminationService->schedule(
            $doctorFacility,
            $request->user('facility'),
            CarbonImmutable::parse($request->validated('termination_effective_on'), config('thera.schedule_timezone')),
            $request->validated('termination_reason'),
        );

        $message = $membership->terminated_at
            ? __('facility_doctors.the_doctor_relationship_with_the_center_ended')
            : __('facility_doctors.the_doctor_relationship_termination_was_scheduled_bookings');
        $url = route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'summary']);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
