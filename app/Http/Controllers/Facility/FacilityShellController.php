<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\FacilityUser;
use App\Services\FacilityNotificationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FacilityShellController extends Controller
{
    public function notifications(Request $request, FacilityNotificationPresenter $presenter): JsonResponse
    {
        $facilityUser = $request->user('facility');

        abort_unless($facilityUser instanceof FacilityUser, 403);

        $notificationsQuery = $facilityUser->notifications()
            ->whereIn('type', FacilityNotificationController::TYPES)
            ->where('data->facility_id', $facilityUser->facility_id);
        app(FacilityNotificationController::class)->scopeToAuthorizedDoctors($notificationsQuery, $facilityUser);
        $notifications = $notificationsQuery
            ->latest()
            ->limit(10)
            ->get();

        $items = $notifications->map(fn ($notification): array => $presenter->present($notification))->all();

        $unreadTotal = app(FacilityNotificationController::class)->unreadTotal($facilityUser);

        return response()->json([
            'items' => $items,
            'unread_total' => $unreadTotal,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function readNotifications(Request $request): JsonResponse
    {
        $facilityUser = $request->user('facility');

        abort_unless($facilityUser instanceof FacilityUser, 403);

        $notifications = $facilityUser->unreadNotifications()
            ->whereIn('type', FacilityNotificationController::TYPES)
            ->where('data->facility_id', $facilityUser->facility_id);
        app(FacilityNotificationController::class)->scopeToAuthorizedDoctors($notifications, $facilityUser);
        $notifications->update(['read_at' => now()]);

        return response()->json([
            'message' => __('تم تعليم جميع الإشعارات كمقروءة.'),
            'refresh' => true,
            'unread_total' => 0,
        ]);
    }
}
