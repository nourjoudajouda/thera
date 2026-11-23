<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Onboarding\StoreFacilitySpecialtyRequest;
use App\Models\FacilitySpecialty;
use App\Services\Facility\FacilityAuditRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FacilitySpecialtyController extends Controller
{
    public function store(StoreFacilitySpecialtyRequest $request, FacilityAuditRecorder $auditRecorder): JsonResponse|RedirectResponse
    {
        $facilitySpecialty = $request->user('facility')->facility->specialtyAssignments()->create(
            $request->safe()->only(['specialty_id'])
        );
        $facilitySpecialty->load('specialty');
        $auditRecorder->record(
            $facilitySpecialty->facility_id,
            $request->user('facility'),
            'facility_specialty_added',
            'facility_specialty',
            $facilitySpecialty->id,
            $facilitySpecialty->specialty->name_ar,
            [],
            ['specialty_id' => $facilitySpecialty->specialty_id],
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('تمت إضافة التخصص إلى المركز.'),
                'refresh' => true,
                'url' => route('facility.onboarding.services.edit'),
            ]);
        }

        return back()->with('status', __('تمت إضافة التخصص إلى المركز.'));
    }

    public function destroy(Request $request, FacilitySpecialty $facilitySpecialty, FacilityAuditRecorder $auditRecorder): JsonResponse|RedirectResponse
    {
        $facility = $request->user('facility')->facility;
        abort_unless($facilitySpecialty->facility_id === $facility->id, 404);

        if ($facility->services()->where('specialty_id', $facilitySpecialty->specialty_id)->exists()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => __('لا يمكن حذف التخصص قبل معالجة الخدمات المرتبطة به.'),
                    'errors' => [
                        'specialty_id' => [__('لا يمكن حذف التخصص قبل حذف الخدمات المرتبطة به أو نقلها.')],
                    ],
                ], 422);
            }

            return back()->withErrors([
                'specialty_id' => __('لا يمكن حذف التخصص قبل حذف الخدمات المرتبطة به أو نقلها.'),
            ]);
        }

        $facilitySpecialty->load('specialty');
        $before = ['specialty_id' => $facilitySpecialty->specialty_id];
        $subjectLabel = $facilitySpecialty->specialty->name_ar;
        $subjectId = $facilitySpecialty->id;
        $facilitySpecialty->delete();
        $auditRecorder->record(
            $facility->id,
            $request->user('facility'),
            'facility_specialty_removed',
            'facility_specialty',
            $subjectId,
            $subjectLabel,
            $before,
            [],
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('تم حذف التخصص من مسودة المركز.'),
                'refresh' => true,
                'url' => route('facility.onboarding.services.edit'),
            ]);
        }

        return back()->with('status', __('تم حذف التخصص من مسودة المركز.'));
    }
}
