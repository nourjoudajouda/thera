<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\StoreFacilityDoctorInvitationRequest;
use App\Models\Doctor;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use App\Notifications\UnregisteredDoctorFacilityInvitation;
use App\Services\Facility\FacilityAuditRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class FacilityDoctorInvitationController extends Controller
{
    public function store(StoreFacilityDoctorInvitationRequest $request, FacilityAuditRecorder $auditRecorder): JsonResponse|RedirectResponse
    {
        $facilityUser = $request->user('facility');

        abort_unless($facilityUser instanceof FacilityUser, 403);

        $validated = $request->validated();
        $doctor = isset($validated['doctor_id'])
            ? Doctor::query()->with('primarySpecialtyAssignment')->findOrFail($validated['doctor_id'])
            : Doctor::query()->where('email', $validated['email'])->first();
        $specialtyId = $doctor?->primarySpecialtyAssignment?->specialty_id ?? $validated['specialty_id'];

        $invitation = DB::transaction(function () use ($facilityUser, $doctor, $specialtyId, $validated): FacilityDoctorInvitation {
            if ($doctor?->primarySpecialtyAssignment !== null) {
                $facilityUser->facility->specialtyAssignments()->firstOrCreate([
                    'specialty_id' => $specialtyId,
                ]);
            }

            return $facilityUser->facility->doctorInvitations()->create([
                'doctor_id' => $doctor?->id,
                'specialty_id' => $specialtyId,
                'name' => $doctor?->name ?? $validated['name'],
                'email' => $doctor?->email ?? $validated['email'],
                'role' => $validated['role'],
                'status' => FacilityDoctorInvitation::STATUS_PENDING,
            ]);
        });
        $auditRecorder->record(
            $facilityUser->facility_id,
            $facilityUser,
            'doctor_invitation_created',
            'doctor_invitation',
            $invitation->id,
            $invitation->name,
            [],
            $invitation->only(['email', 'specialty_id', 'role', 'status']),
        );

        if ($doctor === null) {
            Notification::route('mail', $invitation->email)
                ->notify(new UnregisteredDoctorFacilityInvitation($invitation));
        }

        $message = $doctor === null
            ? __('facility.doctors.invitation_backend.emailed')
            : __('facility.doctors.invitation_backend.created');

        return $this->respond($request, $message);
    }

    public function destroy(
        Request $request,
        FacilityDoctorInvitation $facilityDoctorInvitation,
        FacilityAuditRecorder $auditRecorder,
    ): JsonResponse|RedirectResponse {
        abort_unless($request->user('facility')?->canManageFacilityDoctors(), 403);
        abort_unless(
            $facilityDoctorInvitation->facility_id === $request->user('facility')?->facility_id,
            404,
        );

        if ($facilityDoctorInvitation->status !== FacilityDoctorInvitation::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'invitation' => __('facility.doctors.invitation_backend.pending_only'),
            ]);
        }

        $before = $facilityDoctorInvitation->only(['email', 'specialty_id', 'role', 'status']);
        $facilityDoctorInvitation->update([
            'status' => FacilityDoctorInvitation::STATUS_CANCELLED,
            'responded_at' => now(),
        ]);
        $auditRecorder->record(
            $facilityDoctorInvitation->facility_id,
            $request->user('facility'),
            'doctor_invitation_cancelled',
            'doctor_invitation',
            $facilityDoctorInvitation->id,
            $facilityDoctorInvitation->name,
            $before,
            $facilityDoctorInvitation->fresh()->only(['email', 'specialty_id', 'role', 'status']),
        );

        return $this->respond($request, __('facility.doctors.invitation_backend.cancelled'));
    }

    private function respond(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'refresh' => true,
                'url' => route('facility.doctors.index'),
            ]);
        }

        return redirect()->route('facility.doctors.index')->with('status', $message);
    }
}
