<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Models\FacilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FacilityServiceStatusController extends Controller
{
    public function __invoke(Request $request, FacilityService $facilityService): JsonResponse|RedirectResponse
    {
        abort_unless($facilityService->facility_id === $request->user('facility')->facility_id, 404);
        abort_unless($request->user('facility')->canManageFacilityServices(), 403);
        $data = $request->validate(['return_to' => ['nullable', 'in:services']]);
        $facilityService->update(['is_active' => ! $facilityService->is_active]);

        $message = $facilityService->is_active
            ? __('تم تفعيل الخدمة.')
            : __('تم إيقاف الخدمة مؤقتًا.');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'refresh' => true,
                'url' => ($data['return_to'] ?? null) === 'services'
                    ? route('facility.services.index')
                    : route('facility.onboarding.services.edit'),
            ]);
        }

        return back()->with('status', $message);
    }
}
