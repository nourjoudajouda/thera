<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Models\Specialty;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FacilityServicesStepController extends Controller
{
    public function __invoke(Request $request): View
    {
        $facilityUser = $request->user('facility');
        $facility = $facilityUser->facility;
        $facility->load([
            'specialtyAssignments.specialty',
            'services' => fn ($query) => $query->with('specialty')->latest(),
        ]);

        $availableSpecialties = Specialty::query()
            ->where('is_active', true)
            ->whereNotIn('id', $facility->specialtyAssignments->pluck('specialty_id'))
            ->orderBy('name_ar')
            ->get();
        $canContinue = $facility->profile_completed_at !== null
            && $facility->specialtyAssignments->isNotEmpty()
            && $facility->services->contains('is_active', true);

        return view('facility.onboarding.services', compact(
            'availableSpecialties',
            'canContinue',
            'facility',
            'facilityUser',
        ));
    }
}
