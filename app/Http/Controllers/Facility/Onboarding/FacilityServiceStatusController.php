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
        $facilityService->update(['is_active' => ! $facilityService->is_active]);

        $message = $facilityService->is_active
            ? 'تم تفعيل الخدمة.'
            : 'تم إيقاف الخدمة مؤقتًا.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'refresh' => true,
                'url' => route('facility.onboarding.services.edit'),
            ]);
        }

        return back()->with('status', $message);
    }
}
