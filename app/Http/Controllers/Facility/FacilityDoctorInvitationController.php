<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\StoreFacilityDoctorInvitationRequest;
use App\Models\Doctor;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityDoctorInvitationController extends Controller
{
    public function store(StoreFacilityDoctorInvitationRequest $request): JsonResponse|RedirectResponse
    {
        $facilityUser = $request->user('facility');

        abort_unless($facilityUser instanceof FacilityUser, 403);

        $validated = $request->validated();
        $doctor = isset($validated['doctor_id'])
            ? Doctor::query()->with('primarySpecialtyAssignment')->findOrFail($validated['doctor_id'])
            : Doctor::query()->where('email', $validated['email'])->first();
        $specialtyId = $doctor?->primarySpecialtyAssignment?->specialty_id ?? $validated['specialty_id'];

        DB::transaction(function () use ($facilityUser, $doctor, $specialtyId, $validated): void {
            if ($doctor?->primarySpecialtyAssignment !== null) {
                $facilityUser->facility->specialtyAssignments()->firstOrCreate([
                    'specialty_id' => $specialtyId,
                ]);
            }

            $facilityUser->facility->doctorInvitations()->create([
                'doctor_id' => $doctor?->id,
                'specialty_id' => $specialtyId,
                'name' => $doctor?->name ?? $validated['name'],
                'email' => $doctor?->email ?? $validated['email'],
                'role' => $validated['role'],
                'status' => FacilityDoctorInvitation::STATUS_PENDING,
            ]);
        });

        return $this->respond($request, 'تم إنشاء دعوة الطبيب وباتت بانتظار قبوله.');
    }

    public function destroy(
        Request $request,
        FacilityDoctorInvitation $facilityDoctorInvitation,
    ): JsonResponse|RedirectResponse {
        abort_unless(
            $facilityDoctorInvitation->facility_id === $request->user('facility')?->facility_id,
            404,
        );

        if ($facilityDoctorInvitation->status !== FacilityDoctorInvitation::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'invitation' => 'يمكن إلغاء الدعوات التي ما زالت بانتظار الرد فقط.',
            ]);
        }

        $facilityDoctorInvitation->update([
            'status' => FacilityDoctorInvitation::STATUS_CANCELLED,
            'responded_at' => now(),
        ]);

        return $this->respond($request, 'تم إلغاء الدعوة مع الاحتفاظ بسجلها.');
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
