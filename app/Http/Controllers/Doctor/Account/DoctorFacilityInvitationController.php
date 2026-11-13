<?php

namespace App\Http\Controllers\Doctor\Account;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use App\Notifications\FacilityDoctorInvitationResponded;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class DoctorFacilityInvitationController extends Controller
{
    public function index(Request $request): Response
    {
        $doctor = $request->user('doctor');

        abort_unless($doctor instanceof Doctor, 403);

        $invitations = FacilityDoctorInvitation::query()
            ->whereBelongsTo($doctor)
            ->with(['facility:id,name,type,city,verification_status', 'specialty:id,name_ar'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [FacilityDoctorInvitation::STATUS_PENDING])
            ->latest()
            ->get();

        $counts = [
            'pending' => $invitations->where('status', FacilityDoctorInvitation::STATUS_PENDING)->count(),
            'accepted' => $invitations->where('status', FacilityDoctorInvitation::STATUS_ACCEPTED)->count(),
            'rejected' => $invitations->where('status', FacilityDoctorInvitation::STATUS_REJECTED)->count(),
        ];

        return response()->view('doctor.account.facility-invitations', compact('doctor', 'invitations', 'counts'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function accept(
        Request $request,
        FacilityDoctorInvitation $facilityDoctorInvitation,
    ): JsonResponse|RedirectResponse {
        $doctor = $request->user('doctor');

        abort_unless($doctor instanceof Doctor, 403);

        $invitation = DB::transaction(function () use ($doctor, $facilityDoctorInvitation): FacilityDoctorInvitation {
            $invitation = $this->pendingInvitationForDoctor($facilityDoctorInvitation, $doctor);

            DoctorFacility::query()->updateOrCreate(
                [
                    'doctor_id' => $doctor->id,
                    'facility_id' => $invitation->facility_id,
                ],
                [
                    'specialty_id' => $invitation->specialty_id,
                    'role' => $invitation->role,
                    'membership_status' => DoctorFacility::STATUS_ACTIVE,
                    'rejection_reason' => null,
                    'is_public' => $doctor->verification_status === 'verified',
                ],
            );

            $invitation->update([
                'status' => FacilityDoctorInvitation::STATUS_ACCEPTED,
                'responded_at' => now(),
            ]);

            return $invitation;
        });

        $this->notifyFacilityUsers($invitation);

        return $this->respond(
            $request,
            $facilityDoctorInvitation,
            FacilityDoctorInvitation::STATUS_ACCEPTED,
            'تم قبول الدعوة وربط عضويتك بالمركز.',
        );
    }

    public function reject(
        Request $request,
        FacilityDoctorInvitation $facilityDoctorInvitation,
    ): JsonResponse|RedirectResponse {
        $doctor = $request->user('doctor');

        abort_unless($doctor instanceof Doctor, 403);

        $invitation = DB::transaction(function () use ($doctor, $facilityDoctorInvitation): FacilityDoctorInvitation {
            $invitation = $this->pendingInvitationForDoctor($facilityDoctorInvitation, $doctor);
            $invitation->update([
                'status' => FacilityDoctorInvitation::STATUS_REJECTED,
                'responded_at' => now(),
            ]);

            return $invitation;
        });

        $this->notifyFacilityUsers($invitation);

        return $this->respond(
            $request,
            $facilityDoctorInvitation,
            FacilityDoctorInvitation::STATUS_REJECTED,
            'تم رفض الدعوة مع الاحتفاظ بسجلها.',
        );
    }

    private function pendingInvitationForDoctor(
        FacilityDoctorInvitation $facilityDoctorInvitation,
        Doctor $doctor,
    ): FacilityDoctorInvitation {
        $invitation = FacilityDoctorInvitation::query()
            ->whereKey($facilityDoctorInvitation->getKey())
            ->whereBelongsTo($doctor)
            ->lockForUpdate()
            ->firstOrFail();

        if ($invitation->status !== FacilityDoctorInvitation::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'invitation' => 'تمت معالجة هذه الدعوة مسبقًا، ولا يمكن تغيير الرد عليها.',
            ]);
        }

        return $invitation;
    }

    private function respond(
        Request $request,
        FacilityDoctorInvitation $invitation,
        string $status,
        string $message,
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'invitation_id' => $invitation->id,
                'status' => $status,
            ]);
        }

        return redirect()->route('doctor.account.facility-invitations.index')->with('status', $message);
    }

    private function notifyFacilityUsers(FacilityDoctorInvitation $invitation): void
    {
        $facilityUsers = FacilityUser::query()
            ->where('facility_id', $invitation->facility_id)
            ->where('status', 'active')
            ->get();

        Notification::send($facilityUsers, new FacilityDoctorInvitationResponded($invitation));
    }
}
