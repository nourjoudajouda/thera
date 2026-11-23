<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Notifications\SendFacilityTestNotificationRequest;
use App\Models\FacilityUser;
use App\Services\FacilityTestNotificationSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class FacilityTestNotificationController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(SendFacilityTestNotificationRequest $request, FacilityTestNotificationSender $sender): JsonResponse|RedirectResponse
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        $deliveries = $sender->send($facilityUser, $request->validated('channels'));
        $sent = $deliveries->where('status', 'sent')->count();
        $failed = $deliveries->where('status', 'failed')->count();
        $skipped = $deliveries->where('status', 'skipped')->count();
        $message = "اكتمل اختبار القنوات: {$sent} ناجح، {$failed} فاشل، {$skipped} متخطى.";

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => route('facility.notifications.index')])
            : redirect()->route('facility.notifications.index')->with('status', $message);
    }
}
