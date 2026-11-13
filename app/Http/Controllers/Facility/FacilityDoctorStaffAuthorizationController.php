<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\StoreFacilityDoctorStaffAuthorizationRequest;
use App\Http\Requests\Facility\Doctors\UpdateFacilityDoctorStaffAuthorizationRequest;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use App\Models\FacilityUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityDoctorStaffAuthorizationController extends Controller
{
    public function store(
        StoreFacilityDoctorStaffAuthorizationRequest $request,
        DoctorFacility $doctorFacility,
    ): JsonResponse|RedirectResponse {
        DB::transaction(function () use ($request, $doctorFacility): void {
            $membership = DoctorFacility::query()->lockForUpdate()->findOrFail($doctorFacility->id);
            $this->ensureConfigurableMembership($membership);

            $staffMember = FacilityUser::query()
                ->where('facility_id', $membership->facility_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->findOrFail($request->integer('facility_user_id'));
            $permissions = $this->normalizePermissions($request->validated('permissions'));
            $authorization = $membership->staffAuthorizations()->create([
                'facility_user_id' => $staffMember->id,
                'granted_by_id' => $request->user('facility')->id,
                'permissions' => $permissions,
                'is_active' => $request->boolean('is_active'),
            ]);

            $authorization->events()->create([
                'actor_facility_user_id' => $request->user('facility')->id,
                'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_GRANTED,
                'before_permissions' => null,
                'after_permissions' => $permissions,
                'before_active' => null,
                'after_active' => $authorization->is_active,
                'created_at' => now(),
            ]);
        });

        return $this->respond($request, $doctorFacility, 'تم منح الموظف صلاحيات المواعيد للطبيب.');
    }

    public function update(
        UpdateFacilityDoctorStaffAuthorizationRequest $request,
        DoctorFacility $doctorFacility,
        DoctorFacilityStaffAuthorization $doctorFacilityStaffAuthorization,
    ): JsonResponse|RedirectResponse {
        DB::transaction(function () use ($request, $doctorFacility, $doctorFacilityStaffAuthorization): void {
            $membership = DoctorFacility::query()->lockForUpdate()->findOrFail($doctorFacility->id);
            $this->ensureConfigurableMembership($membership);
            $authorization = DoctorFacilityStaffAuthorization::query()
                ->where('doctor_facility_id', $membership->id)
                ->lockForUpdate()
                ->findOrFail($doctorFacilityStaffAuthorization->id);
            $beforePermissions = $authorization->permissions;
            $beforeActive = $authorization->is_active;
            $permissions = $this->normalizePermissions($request->validated('permissions'));

            $authorization->update([
                'granted_by_id' => $request->user('facility')->id,
                'permissions' => $permissions,
                'is_active' => $request->boolean('is_active'),
            ]);
            $authorization->events()->create([
                'actor_facility_user_id' => $request->user('facility')->id,
                'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_UPDATED,
                'before_permissions' => $beforePermissions,
                'after_permissions' => $permissions,
                'before_active' => $beforeActive,
                'after_active' => $authorization->is_active,
                'created_at' => now(),
            ]);
        });

        return $this->respond($request, $doctorFacility, 'تم تحديث صلاحيات الموظف.');
    }

    public function destroy(
        Request $request,
        DoctorFacility $doctorFacility,
        DoctorFacilityStaffAuthorization $doctorFacilityStaffAuthorization,
    ): JsonResponse|RedirectResponse {
        $facilityUser = $request->user('facility');

        abort_unless(
            $facilityUser instanceof FacilityUser
            && $doctorFacility->facility_id === $facilityUser->facility_id
            && $doctorFacilityStaffAuthorization->doctor_facility_id === $doctorFacility->id,
            404,
        );
        abort_unless($facilityUser->canManageDoctorStaffAuthorizations(), 403);

        DB::transaction(function () use ($facilityUser, $doctorFacility, $doctorFacilityStaffAuthorization): void {
            $membership = DoctorFacility::query()->lockForUpdate()->findOrFail($doctorFacility->id);
            $this->ensureConfigurableMembership($membership);
            $authorization = DoctorFacilityStaffAuthorization::query()
                ->where('doctor_facility_id', $membership->id)
                ->lockForUpdate()
                ->findOrFail($doctorFacilityStaffAuthorization->id);

            if (! $authorization->is_active) {
                throw ValidationException::withMessages([
                    'authorization' => 'صلاحيات هذا الموظف ملغاة بالفعل.',
                ]);
            }

            $authorization->update([
                'granted_by_id' => $facilityUser->id,
                'is_active' => false,
            ]);
            $authorization->events()->create([
                'actor_facility_user_id' => $facilityUser->id,
                'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_REVOKED,
                'before_permissions' => $authorization->permissions,
                'after_permissions' => $authorization->permissions,
                'before_active' => true,
                'after_active' => false,
                'created_at' => now(),
            ]);
        });

        return $this->respond($request, $doctorFacility, 'تم إلغاء تخويل الموظف مع الاحتفاظ بسجل العملية.');
    }

    private function ensureConfigurableMembership(DoctorFacility $membership): void
    {
        if (! in_array($membership->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true)) {
            throw ValidationException::withMessages([
                'membership' => 'يمكن إدارة الموظفين المخوّلين بعد قبول الطبيب للدعوة فقط.',
            ]);
        }
    }

    /**
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    private function normalizePermissions(array $permissions): array
    {
        return array_values(array_intersect(
            array_keys(DoctorFacilityStaffAuthorization::PERMISSIONS),
            $permissions,
        ));
    }

    private function respond(
        Request $request,
        DoctorFacility $membership,
        string $message,
    ): JsonResponse|RedirectResponse {
        $url = route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'staff']);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
