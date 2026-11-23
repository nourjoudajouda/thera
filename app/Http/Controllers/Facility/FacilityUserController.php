<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Staff\StoreFacilityUserRequest;
use App\Http\Requests\Facility\Staff\UpdateFacilityUserRequest;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use App\Models\FacilityUser;
use App\Models\FacilityUserEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class FacilityUserController extends Controller
{
    public function index(Request $request): Response
    {
        $facilityUser = $request->user('facility');

        abort_unless($facilityUser instanceof FacilityUser && $facilityUser->canManageFacilityUsers(), 403);

        $facility = $facilityUser->facility;
        $facilityUsers = $facility->users()
            ->with(['latestAccountEvent.actor'])
            ->withCount([
                'doctorStaffAuthorizations as active_doctor_authorizations_count' => fn ($query) => $query->where('is_active', true),
            ])
            ->orderByRaw("CASE role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 WHEN 'manager' THEN 2 WHEN 'receptionist' THEN 3 ELSE 4 END")
            ->orderBy('name')
            ->orderBy('id')
            ->get();
        $counts = [
            'total' => $facilityUsers->count(),
            'active' => $facilityUsers->where('status', FacilityUser::STATUS_ACTIVE)->count(),
            'reception' => $facilityUsers->where('role', 'receptionist')->count(),
            'administrative' => $facilityUsers->whereIn('role', ['owner', 'admin', 'manager'])->count(),
        ];

        return response()->view('facility.staff.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facility,
            'facilityUsers' => $facilityUsers,
            'counts' => $counts,
            'assignableRoles' => $facilityUser->assignableFacilityUserRoles(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreFacilityUserRequest $request): JsonResponse|RedirectResponse
    {
        $facilityUser = DB::transaction(function () use ($request): FacilityUser {
            $actor = FacilityUser::query()->lockForUpdate()->findOrFail($request->user('facility')->id);
            abort_unless($actor->canManageFacilityUsers(), 403);

            $data = $request->safe()->only(['name', 'email', 'phone', 'password', 'role', 'status']);
            $facilityUser = $actor->facility->users()->create([
                ...$data,
                'terms_accepted_at' => now(),
            ]);
            $facilityUser->accountEvents()->create([
                'actor_facility_user_id' => $actor->id,
                'event_type' => FacilityUserEvent::TYPE_CREATED,
                'before_role' => null,
                'after_role' => $facilityUser->role,
                'before_status' => null,
                'after_status' => $facilityUser->status,
                'created_at' => now(),
            ]);

            return $facilityUser;
        });

        return $this->respond($request, __('تم إنشاء حساب :name.', ['name' => $facilityUser->name]));
    }

    public function update(
        UpdateFacilityUserRequest $request,
        FacilityUser $facilityUser,
    ): JsonResponse|RedirectResponse {
        DB::transaction(function () use ($request, $facilityUser): void {
            $actor = FacilityUser::query()->lockForUpdate()->findOrFail($request->user('facility')->id);
            $target = FacilityUser::query()->lockForUpdate()->findOrFail($facilityUser->id);
            abort_unless($actor->canManageFacilityUser($target), 403);

            $beforeRole = $target->role;
            $beforeStatus = $target->status;
            $data = $request->safe()->only(['name', 'email', 'phone', 'role', 'status']);

            if ($request->filled('password')) {
                $data['password'] = $request->string('password')->toString();
            }

            $target->update($data);
            $eventType = match (true) {
                $beforeStatus === FacilityUser::STATUS_ACTIVE && $target->status === FacilityUser::STATUS_INACTIVE => FacilityUserEvent::TYPE_DEACTIVATED,
                $beforeStatus === FacilityUser::STATUS_INACTIVE && $target->status === FacilityUser::STATUS_ACTIVE => FacilityUserEvent::TYPE_REACTIVATED,
                $request->filled('password') && $beforeRole === $target->role && $beforeStatus === $target->status => FacilityUserEvent::TYPE_PASSWORD_CHANGED,
                default => FacilityUserEvent::TYPE_UPDATED,
            };
            $target->accountEvents()->create([
                'actor_facility_user_id' => $actor->id,
                'event_type' => $eventType,
                'before_role' => $beforeRole,
                'after_role' => $target->role,
                'before_status' => $beforeStatus,
                'after_status' => $target->status,
                'created_at' => now(),
            ]);

            if ($target->status === FacilityUser::STATUS_INACTIVE) {
                $this->revokeDoctorAuthorizations($target, $actor);
            }
        });

        return $this->respond($request, __('تم تحديث حساب الموظف وصلاحيات دخوله.'));
    }

    private function revokeDoctorAuthorizations(FacilityUser $facilityUser, FacilityUser $actor): void
    {
        $authorizations = DoctorFacilityStaffAuthorization::query()
            ->where('facility_user_id', $facilityUser->id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->get();

        foreach ($authorizations as $authorization) {
            $authorization->update([
                'granted_by_id' => $actor->id,
                'is_active' => false,
            ]);
            $authorization->events()->create([
                'actor_facility_user_id' => $actor->id,
                'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_REVOKED,
                'before_permissions' => $authorization->permissions,
                'after_permissions' => $authorization->permissions,
                'before_active' => true,
                'after_active' => false,
                'created_at' => now(),
            ]);
        }
    }

    private function respond(Request $request, string $message): JsonResponse|RedirectResponse
    {
        $url = route('facility.staff.index');

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
