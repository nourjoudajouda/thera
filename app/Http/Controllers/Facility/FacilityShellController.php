<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use App\Notifications\FacilityDoctorInvitationResponded;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FacilityShellController extends Controller
{
    public function notifications(Request $request): JsonResponse
    {
        $facilityUser = $request->user('facility');

        abort_unless($facilityUser instanceof FacilityUser, 403);

        $notifications = $facilityUser->notifications()
            ->where('type', FacilityDoctorInvitationResponded::class)
            ->latest()
            ->limit(10)
            ->get()
            ->filter(fn ($notification): bool => (int) ($notification->data['facility_id'] ?? 0) === $facilityUser->facility_id)
            ->values();

        $items = $notifications->map(function ($notification): array {
            $status = $notification->data['status'] ?? '';
            $doctorName = $notification->data['doctor_name'] ?? 'الطبيب';

            return [
                'id' => $notification->id,
                'label' => $status === FacilityDoctorInvitation::STATUS_ACCEPTED
                    ? "قبل {$doctorName} دعوة الانضمام إلى المركز"
                    : "رفض {$doctorName} دعوة الانضمام إلى المركز",
                'icon' => $status === FacilityDoctorInvitation::STATUS_ACCEPTED ? 'person_check' : 'person_cancel',
                'tone' => $status === FacilityDoctorInvitation::STATUS_ACCEPTED ? 'accepted' : 'rejected',
                'read' => $notification->read_at !== null,
                'time' => $notification->created_at->diffForHumans(),
                'url' => route('facility.doctors.index', [
                    'status' => $status === FacilityDoctorInvitation::STATUS_ACCEPTED ? 'active' : 'rejected',
                ]),
            ];
        })->all();

        $unreadTotal = $facilityUser->unreadNotifications()
            ->where('type', FacilityDoctorInvitationResponded::class)
            ->count();

        return response()->json([
            'items' => $items,
            'unread_total' => $unreadTotal,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function readNotifications(Request $request): JsonResponse
    {
        $facilityUser = $request->user('facility');

        abort_unless($facilityUser instanceof FacilityUser, 403);

        $facilityUser->unreadNotifications()
            ->where('type', FacilityDoctorInvitationResponded::class)
            ->update(['read_at' => now()]);

        return response()->json(['unread_total' => 0]);
    }
}
