<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Onboarding\StoreFacilityServiceRequest;
use App\Http\Requests\Facility\Onboarding\UpdateFacilityServiceRequest;
use App\Models\FacilityService;
use App\Services\Facility\FacilityAuditRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FacilityServiceController extends Controller
{
    public function store(StoreFacilityServiceRequest $request, FacilityAuditRecorder $auditRecorder): JsonResponse|RedirectResponse
    {
        $facilityService = $request->user('facility')->facility->services()->create(
            $this->serviceData($request->validated())
        );
        $auditRecorder->record(
            $facilityService->facility_id,
            $request->user('facility'),
            'facility_service_created',
            'facility_service',
            $facilityService->id,
            $facilityService->name,
            [],
            $this->serviceSnapshot($facilityService),
        );

        if ($request->expectsJson()) {
            return $this->jsonResponse($request, __('تمت إضافة الخدمة الطبية.'));
        }

        return back()->with('status', __('تمت إضافة الخدمة الطبية.'));
    }

    public function update(UpdateFacilityServiceRequest $request, FacilityService $facilityService, FacilityAuditRecorder $auditRecorder): JsonResponse|RedirectResponse
    {
        $before = $this->serviceSnapshot($facilityService);
        $facilityService->update($this->serviceData($request->validated()));
        $auditRecorder->record(
            $facilityService->facility_id,
            $request->user('facility'),
            'facility_service_updated',
            'facility_service',
            $facilityService->id,
            $facilityService->name,
            $before,
            $this->serviceSnapshot($facilityService->refresh()),
        );

        if ($request->expectsJson()) {
            return $this->jsonResponse($request, __('تم تحديث بيانات الخدمة.'));
        }

        return back()->with('status', __('تم تحديث بيانات الخدمة.'));
    }

    public function destroy(Request $request, FacilityService $facilityService, FacilityAuditRecorder $auditRecorder): JsonResponse|RedirectResponse
    {
        abort_unless($facilityService->facility_id === $request->user('facility')->facility_id, 404);
        abort_unless($request->user('facility')->canManageFacilityServices(), 403);
        $before = $this->serviceSnapshot($facilityService);
        $subjectId = $facilityService->id;
        $subjectLabel = $facilityService->name;
        $facilityId = $facilityService->facility_id;
        $facilityService->delete();
        $auditRecorder->record(
            $facilityId,
            $request->user('facility'),
            'facility_service_deleted',
            'facility_service',
            $subjectId,
            $subjectLabel,
            $before,
            [],
        );

        if ($request->expectsJson()) {
            return $this->jsonResponse($request, __('تم حذف الخدمة من مسودة المركز.'));
        }

        return back()->with('status', __('تم حذف الخدمة من مسودة المركز.'));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function serviceData(array $validated): array
    {
        return [
            'specialty_id' => $validated['specialty_id'],
            'name' => $validated['name'],
            'price_minor' => $this->priceToMinor((string) $validated['price']),
            'currency' => $validated['currency'],
            'duration_minutes' => $validated['duration_minutes'],
            'notes' => $validated['notes'] ?: null,
            'is_active' => $validated['is_active'],
        ];
    }

    private function priceToMinor(string $price): int
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');

        return ((int) $whole * 1000) + (int) str_pad(substr($fraction, 0, 3), 3, '0');
    }

    /** @return array<string, mixed> */
    private function serviceSnapshot(FacilityService $facilityService): array
    {
        return $facilityService->only([
            'specialty_id', 'name', 'price_minor', 'currency', 'duration_minutes', 'notes', 'is_active',
        ]);
    }

    private function jsonResponse(Request $request, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'refresh' => true,
            'url' => $request->input('return_to') === 'services'
                ? route('facility.services.index')
                : route('facility.onboarding.services.edit'),
        ]);
    }
}
