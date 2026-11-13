<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Onboarding\StoreFacilitySpecialtyRequest;
use App\Models\FacilitySpecialty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FacilitySpecialtyController extends Controller
{
    public function store(StoreFacilitySpecialtyRequest $request): JsonResponse|RedirectResponse
    {
        $request->user('facility')->facility->specialtyAssignments()->create(
            $request->safe()->only(['specialty_id'])
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'تمت إضافة التخصص إلى المركز.',
                'refresh' => true,
                'url' => route('facility.onboarding.services.edit'),
            ]);
        }

        return back()->with('status', 'تمت إضافة التخصص إلى المركز.');
    }

    public function destroy(Request $request, FacilitySpecialty $facilitySpecialty): JsonResponse|RedirectResponse
    {
        $facility = $request->user('facility')->facility;
        abort_unless($facilitySpecialty->facility_id === $facility->id, 404);

        if ($facility->services()->where('specialty_id', $facilitySpecialty->specialty_id)->exists()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'لا يمكن حذف التخصص قبل معالجة الخدمات المرتبطة به.',
                    'errors' => [
                        'specialty_id' => ['لا يمكن حذف التخصص قبل حذف الخدمات المرتبطة به أو نقلها.'],
                    ],
                ], 422);
            }

            return back()->withErrors([
                'specialty_id' => 'لا يمكن حذف التخصص قبل حذف الخدمات المرتبطة به أو نقلها.',
            ]);
        }

        $facilitySpecialty->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'تم حذف التخصص من مسودة المركز.',
                'refresh' => true,
                'url' => route('facility.onboarding.services.edit'),
            ]);
        }

        return back()->with('status', 'تم حذف التخصص من مسودة المركز.');
    }
}
