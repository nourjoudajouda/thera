<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Onboarding\StoreFacilityServiceRequest;
use App\Http\Requests\Facility\Onboarding\UpdateFacilityServiceRequest;
use App\Models\FacilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FacilityServiceController extends Controller
{
    public function store(StoreFacilityServiceRequest $request): JsonResponse|RedirectResponse
    {
        $request->user('facility')->facility->services()->create(
            $this->serviceData($request->validated())
        );

        if ($request->expectsJson()) {
            return $this->jsonResponse('تمت إضافة الخدمة الطبية.');
        }

        return back()->with('status', 'تمت إضافة الخدمة الطبية.');
    }

    public function update(UpdateFacilityServiceRequest $request, FacilityService $facilityService): JsonResponse|RedirectResponse
    {
        $facilityService->update($this->serviceData($request->validated()));

        if ($request->expectsJson()) {
            return $this->jsonResponse('تم تحديث بيانات الخدمة.');
        }

        return back()->with('status', 'تم تحديث بيانات الخدمة.');
    }

    public function destroy(Request $request, FacilityService $facilityService): JsonResponse|RedirectResponse
    {
        abort_unless($facilityService->facility_id === $request->user('facility')->facility_id, 404);
        $facilityService->delete();

        if ($request->expectsJson()) {
            return $this->jsonResponse('تم حذف الخدمة من مسودة المركز.');
        }

        return back()->with('status', 'تم حذف الخدمة من مسودة المركز.');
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

    private function jsonResponse(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'refresh' => true,
            'url' => route('facility.onboarding.services.edit'),
        ]);
    }
}
