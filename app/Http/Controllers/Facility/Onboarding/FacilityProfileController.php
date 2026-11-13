<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Onboarding\UpdateFacilityProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FacilityProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $facilityUser = $request->user('facility');

        return view('facility.onboarding.profile', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
        ]);
    }

    public function update(UpdateFacilityProfileRequest $request): JsonResponse|RedirectResponse
    {
        $facility = $request->user('facility')->facility;
        $profileData = $request->safe()->only(['name', 'type', 'phone', 'email', 'city', 'area', 'address']);

        if ($request->input('intent') === 'draft') {
            $facility->update($profileData);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'تم حفظ مسودة بيانات المركز.',
                ]);
            }

            return redirect()->route('facility.onboarding.profile.edit')
                ->with('status', 'تم حفظ مسودة بيانات المركز.');
        }

        $facility->update([
            ...$profileData,
            'profile_completed_at' => now(),
            'verification_status' => $facility->verification_status === 'profile_incomplete'
                ? 'services_required'
                : $facility->verification_status,
        ]);

        $servicesUrl = route('facility.onboarding.services.edit');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'تم حفظ البيانات الأساسية. الخطوة التالية: التخصصات والخدمات.',
                'navigate' => true,
                'url' => $servicesUrl,
            ]);
        }

        return redirect()->to($servicesUrl)
            ->with('status', 'تم حفظ البيانات الأساسية. الخطوة التالية: التخصصات والخدمات.');
    }
}
