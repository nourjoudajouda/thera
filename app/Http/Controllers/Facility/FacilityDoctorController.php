<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\UpdateFacilityDoctorMembershipRequest;
use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorSchedule;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use App\Services\Facility\DoctorFacilityTerminationService;
use App\Services\Facility\FacilityAuditRecorder;
use App\Services\Scheduling\DoctorScheduleImpact;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class FacilityDoctorController extends Controller
{
    public function index(Request $request): Response
    {
        $facilityUser = $request->user('facility');

        abort_unless($facilityUser instanceof FacilityUser, 403);

        $facility = $facilityUser->facility;
        $memberships = $facility->doctorMemberships()
            ->whereNot('membership_status', DoctorFacility::STATUS_REJECTED)
            ->with([
                'doctor:id,name,email,phone,verification_status',
                'doctor.primarySpecialtyAssignment.specialty:id,name_ar,name_en',
                'schedule:id,doctor_facility_id,daily_capacity,is_active',
            ])
            ->withCount([
                'services as active_services_count' => fn ($query) => $query->where('is_active', true),
            ])
            ->latest()
            ->get();
        $invitations = $facility->doctorInvitations()
            ->whereNot('status', FacilityDoctorInvitation::STATUS_ACCEPTED)
            ->with(['doctor:id,name,email,verification_status', 'specialty:id,name_ar,name_en'])
            ->latest()
            ->get();
        $pendingInvitations = $invitations->where('status', FacilityDoctorInvitation::STATUS_PENDING);
        $pendingInvitationDoctorIds = $pendingInvitations->pluck('doctor_id')->filter();
        $pendingInvitationEmails = $pendingInvitations->pluck('email');
        $availableDoctors = Doctor::query()
            ->whereNotIn('id', $memberships->pluck('doctor_id'))
            ->whereNotIn('id', $pendingInvitationDoctorIds)
            ->whereNotIn('email', $pendingInvitationEmails)
            ->with('primarySpecialtyAssignment.specialty:id,name_ar,name_en')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'verification_status']);
        $facilitySpecialties = $facility->specialtyAssignments()
            ->with('specialty:id,name_ar,name_en')
            ->get()
            ->pluck('specialty')
            ->sortBy('name_ar')
            ->values();
        $invitationSpecialties = $facilitySpecialties
            ->concat($availableDoctors->pluck('primarySpecialtyAssignment.specialty')->filter())
            ->unique('id')
            ->sortBy('name_ar')
            ->values();
        $counts = [
            'active' => $memberships->where('membership_status', DoctorFacility::STATUS_ACTIVE)->count(),
            'pending' => $memberships->where('membership_status', DoctorFacility::STATUS_PENDING)->count() + $pendingInvitations->count(),
            'suspended' => $memberships->where('membership_status', DoctorFacility::STATUS_SUSPENDED)->count(),
            'total' => $memberships->count() + $invitations->count(),
        ];

        return response()->view('facility.doctors.index', compact(
            'facilityUser',
            'facility',
            'memberships',
            'invitations',
            'availableDoctors',
            'facilitySpecialties',
            'invitationSpecialties',
            'counts',
        ))->header('Cache-Control', 'private, no-store');
    }

    public function show(
        Request $request,
        DoctorFacility $doctorFacility,
        DoctorFacilityTerminationService $terminationService,
        DoctorScheduleImpact $scheduleImpact,
    ): Response {
        $this->ensureMembershipBelongsToFacility($request, $doctorFacility);

        $doctorFacility->load([
            'doctor:id,name,email,phone,verification_status',
            'doctor.primarySpecialtyAssignment.specialty:id,name_ar,name_en',
            'facility:id,name,is_active,bookings_enabled',
            'specialty:id,name_ar,name_en',
            'services' => fn ($query) => $query
                ->with('facilityService.specialty:id,name_ar,name_en')
                ->latest('updated_at'),
            'schedule' => fn ($query) => $query->with([
                'exceptions' => fn ($exceptionQuery) => $exceptionQuery->orderBy('date'),
            ]),
            'staffAuthorizations' => fn ($query) => $query
                ->with(['facilityUser', 'latestEvent.actor'])
                ->latest('updated_at'),
        ]);

        $specialty = $doctorFacility->specialty
            ?? $doctorFacility->doctor->primarySpecialtyAssignment?->specialty;
        $assignedCatalogServiceIds = $doctorFacility->services
            ->pluck('facility_service_id')
            ->filter();
        $catalogServices = $doctorFacility->facility->services()
            ->with('specialty:id,name_ar,name_en')
            ->where('is_active', true)
            ->when($specialty, fn ($query) => $query->where('specialty_id', $specialty->id))
            ->when(! $specialty, fn ($query) => $query->whereRaw('1 = 0'))
            ->whereNotIn('id', $assignedCatalogServiceIds)
            ->orderBy('name')
            ->get();
        $tab = $request->string('tab')->toString();
        $tab = in_array($tab, ['summary', 'services', 'schedule', 'staff'], true) ? $tab : 'summary';
        $assignedStaffUserIds = $doctorFacility->staffAuthorizations->pluck('facility_user_id');
        $availableStaff = $doctorFacility->facility->users()
            ->where('status', 'active')
            ->whereNotIn('id', $assignedStaffUserIds)
            ->orderBy('name')
            ->get();
        $facilityUser = $request->user('facility');
        $canManageStaff = $facilityUser instanceof FacilityUser
            && $facilityUser->canManageDoctorStaffAuthorizations()
            && in_array($doctorFacility->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true);
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $periods = $doctorFacility->schedule?->periods ?? [];
        $weeklyMinutes = collect($periods)->sum(fn (array $period): int => collect(DoctorSchedule::windows($period))
            ->sum(fn (array $window): int => $window[1] - $window[0]));

        return response()->view('facility.doctors.show', [
            'facilityUser' => $facilityUser,
            'facility' => $doctorFacility->facility,
            'membership' => $doctorFacility,
            'scheduleImpact' => $tab === 'schedule' && $facilityUser?->canManageFacilitySchedules()
                ? $scheduleImpact->appointments($doctorFacility) : collect(),
            'scheduleFinancialReviews' => $tab === 'schedule' && $facilityUser?->canManageFacilitySchedules()
                ? $scheduleImpact->financialReviews($doctorFacility) : collect(),
            'specialty' => $specialty,
            'catalogServices' => $catalogServices,
            'tab' => $tab,
            'availableStaff' => $availableStaff,
            'canManageStaff' => $canManageStaff,
            'staffSummary' => [
                'total' => $doctorFacility->staffAuthorizations->count(),
                'active' => $doctorFacility->staffAuthorizations->where('is_active', true)->count(),
                'permissions' => $doctorFacility->staffAuthorizations
                    ->where('is_active', true)
                    ->pluck('permissions')
                    ->flatten()
                    ->unique()
                    ->count(),
                'updated_at' => $doctorFacility->staffAuthorizations->max('updated_at'),
            ],
            'today' => $today->toDateString(),
            'maxScheduleDate' => $today->addYear()->toDateString(),
            'scheduleSummary' => [
                'days' => collect($periods)->pluck('weekday')->unique()->count(),
                'hours' => round($weeklyMinutes / 60, 1),
                'breaks' => collect($periods)->sum(fn (array $period): int => count($period['breaks'])),
                'exceptions' => $doctorFacility->schedule?->exceptions
                    ->where('date', '>=', $today)
                    ->count() ?? 0,
            ],
            'canEditSchedule' => in_array($doctorFacility->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true)
                && $doctorFacility->facility->is_active
                && $facilityUser instanceof FacilityUser
                && $facilityUser->canManageFacilitySchedules(),
            'canActivateServices' => $doctorFacility->membership_status === DoctorFacility::STATUS_ACTIVE
                && $doctorFacility->acceptsBookingsOn($today)
                && $doctorFacility->doctor->verification_status === 'verified'
                && $doctorFacility->facility->is_active
                && $doctorFacility->facility->bookings_enabled,
            'terminationImpact' => $terminationService->impact($doctorFacility, $today),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(
        UpdateFacilityDoctorMembershipRequest $request,
        DoctorFacility $doctorFacility,
        FacilityAuditRecorder $auditRecorder,
    ): JsonResponse|RedirectResponse {
        $this->ensureMembershipCanBeManaged($request, $doctorFacility);

        if ($doctorFacility->membership_status === DoctorFacility::STATUS_ENDED) {
            throw ValidationException::withMessages([
                'membership' => __('facility.doctors.backend.ended'),
            ]);
        }

        $data = $request->validated();
        $before = $doctorFacility->only(['role', 'membership_status', 'is_public']);
        $doctorFacility->update([
            'role' => $data['role'],
            'membership_status' => $data['membership_status'],
            'is_public' => $data['membership_status'] === DoctorFacility::STATUS_ACTIVE
                ? $doctorFacility->is_public
                : false,
            'rejection_reason' => null,
        ]);
        $doctorFacility->loadMissing('doctor:id,name');
        $auditRecorder->record(
            $doctorFacility->facility_id,
            $request->user('facility'),
            'doctor_membership_updated',
            'doctor_membership',
            $doctorFacility->id,
            $doctorFacility->doctor->name,
            $before,
            $doctorFacility->fresh()->only(['role', 'membership_status', 'is_public']),
        );

        $url = ($data['context'] ?? null) === 'summary'
            ? route('facility.doctors.show', ['doctorFacility' => $doctorFacility, 'tab' => 'summary'])
            : route('facility.doctors.index');

        return $this->respond($request, __('facility.doctors.backend.updated'), $url);
    }

    public function destroy(Request $request, DoctorFacility $doctorFacility, FacilityAuditRecorder $auditRecorder): JsonResponse|RedirectResponse
    {
        $this->ensureMembershipCanBeManaged($request, $doctorFacility);

        if ($doctorFacility->membership_status !== DoctorFacility::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'membership' => __('facility.doctors.backend.pending_only'),
            ]);
        }

        $before = $doctorFacility->only(['role', 'membership_status', 'is_public', 'rejection_reason']);
        $doctorFacility->update([
            'membership_status' => DoctorFacility::STATUS_REJECTED,
            'is_public' => false,
            'rejection_reason' => __('facility.doctors.backend.rejection_reason'),
        ]);
        $doctorFacility->loadMissing('doctor:id,name');
        $auditRecorder->record(
            $doctorFacility->facility_id,
            $request->user('facility'),
            'doctor_membership_rejected',
            'doctor_membership',
            $doctorFacility->id,
            $doctorFacility->doctor->name,
            $before,
            $doctorFacility->fresh()->only(['role', 'membership_status', 'is_public', 'rejection_reason']),
            $doctorFacility->rejection_reason,
        );

        return $this->respond($request, __('facility.doctors.backend.rejected'));
    }

    private function ensureMembershipBelongsToFacility(Request $request, DoctorFacility $doctorFacility): void
    {
        abort_unless(
            $doctorFacility->facility_id === $request->user('facility')?->facility_id,
            404,
        );
    }

    private function ensureMembershipCanBeManaged(Request $request, DoctorFacility $doctorFacility): void
    {
        abort_unless($request->user('facility')?->canManageFacilityDoctors(), 403);
        $this->ensureMembershipBelongsToFacility($request, $doctorFacility);
    }

    private function respond(Request $request, string $message, ?string $url = null): JsonResponse|RedirectResponse
    {
        $url ??= route('facility.doctors.index');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'refresh' => true,
                'url' => $url,
            ]);
        }

        return redirect()->to($url)->with('status', $message);
    }
}
