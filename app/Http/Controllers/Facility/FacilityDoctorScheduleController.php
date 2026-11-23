<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\SaveFacilityDoctorScheduleExceptionRequest;
use App\Http\Requests\Facility\Doctors\SaveFacilityDoctorScheduleRequest;
use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorScheduleException;
use App\Services\Scheduling\DoctorScheduleImpact;
use App\Services\Scheduling\DoctorScheduleManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityDoctorScheduleController extends Controller
{
    public function __construct(private DoctorScheduleManager $scheduleManager, private DoctorScheduleImpact $scheduleImpact) {}

    public function store(
        SaveFacilityDoctorScheduleRequest $request,
        DoctorFacility $doctorFacility,
    ): JsonResponse|RedirectResponse {
        DB::transaction(function () use ($request, $doctorFacility): void {
            $membership = $this->configurableMembership($doctorFacility->id);
            $schedule = $membership->schedule()->lockForUpdate()->first();
            $this->scheduleManager->assertRevision($request->integer('revision'), $schedule);
            $this->ensureCanActivate($membership, $request->boolean('is_active'));
            $periods = $this->scheduleManager->normalizePeriods(
                $request->validated('periods'),
                $membership,
            );
            $data = [
                ...$request->safe()->only(['daily_capacity', 'is_active']),
                'periods' => $periods,
                'revision' => ($schedule?->revision ?? 0) + 1,
            ];

            if ($schedule) {
                $schedule->update($data);
            } else {
                $membership->schedule()->create($data);
            }

            $this->scheduleManager->assertNoDoctorConflicts($membership->doctor);
        });

        return $this->respond($request, $doctorFacility, __('facility_doctors.the_doctor_schedule_and_booking_capacity_were'));
    }

    public function storeException(
        SaveFacilityDoctorScheduleExceptionRequest $request,
        DoctorFacility $doctorFacility,
    ): JsonResponse|RedirectResponse {
        $this->saveException($request, $doctorFacility);

        return $this->respond($request, $doctorFacility, __('facility_doctors.the_schedule_exception_was_added'));
    }

    public function updateException(
        SaveFacilityDoctorScheduleExceptionRequest $request,
        DoctorFacility $doctorFacility,
        DoctorScheduleException $doctorScheduleException,
    ): JsonResponse|RedirectResponse {
        $this->saveException($request, $doctorFacility, $doctorScheduleException);

        return $this->respond($request, $doctorFacility, __('facility_doctors.the_schedule_exception_was_updated'));
    }

    public function destroyException(
        Request $request,
        DoctorFacility $doctorFacility,
        DoctorScheduleException $doctorScheduleException,
    ): JsonResponse|RedirectResponse {
        $this->ensureOwnedException($request, $doctorFacility, $doctorScheduleException);
        $validated = $request->validate(
            ['revision' => ['required', 'integer', 'min:1']],
            ['revision.*' => __('facility_doctors.the_schedule_revision_is_invalid_refresh_the')],
        );

        DB::transaction(function () use ($doctorFacility, $doctorScheduleException, $validated): void {
            $membership = $this->configurableMembership($doctorFacility->id);
            $schedule = $membership->schedule()->lockForUpdate()->firstOrFail();
            $this->scheduleManager->assertRevision((int) $validated['revision'], $schedule);
            $doctorScheduleException->delete();
            $schedule->increment('revision');
            $this->scheduleManager->assertNoDoctorConflicts($membership->doctor);
        });

        return $this->respond($request, $doctorFacility, __('facility_doctors.the_exception_was_deleted_and_the_weekly'));
    }

    private function saveException(
        SaveFacilityDoctorScheduleExceptionRequest $request,
        DoctorFacility $doctorFacility,
        ?DoctorScheduleException $exception = null,
    ): void {
        DB::transaction(function () use ($request, $doctorFacility, $exception): void {
            $membership = $this->configurableMembership($doctorFacility->id);
            $schedule = $membership->schedule()->lockForUpdate()->first();

            if (! $schedule) {
                throw ValidationException::withMessages([
                    'revision' => __('facility_doctors.save_the_doctor_schedule_before_adding_exceptions'),
                ]);
            }

            if ($exception) {
                abort_unless($exception->doctor_schedule_id === $schedule->id, 404);
            }

            $this->scheduleManager->assertRevision($request->integer('revision'), $schedule);
            $date = CarbonImmutable::parse($request->validated('date'), config('thera.schedule_timezone'));
            $duplicateExists = $schedule->exceptions()
                ->whereDate('date', $date->toDateString())
                ->when($exception, fn ($query) => $query->whereKeyNot($exception->id))
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'date' => __('facility_doctors.an_exception_already_exists_for_this_date'),
                ]);
            }

            $periods = $request->validated('type') === DoctorScheduleException::TYPE_SPECIAL
                ? $this->scheduleManager->normalizePeriods(
                    array_map(
                        fn (array $period): array => array_replace($period, ['weekday' => $date->dayOfWeek]),
                        $request->validated('periods'),
                    ),
                    $membership,
                )
                : null;
            $data = [
                ...$request->safe()->only(['date', 'type', 'note']),
                'periods' => $periods,
            ];

            if ($exception) {
                $exception->update($data);
            } else {
                $schedule->exceptions()->create($data);
            }

            $schedule->increment('revision');
            $this->scheduleManager->assertNoDoctorConflicts($membership->doctor);
        });
    }

    private function configurableMembership(int $membershipId): DoctorFacility
    {
        $doctorId = DoctorFacility::query()->findOrFail($membershipId)->doctor_id;
        Doctor::query()->lockForUpdate()->findOrFail($doctorId);
        $membership = DoctorFacility::query()
            ->with(['doctor', 'facility'])
            ->lockForUpdate()
            ->findOrFail($membershipId);

        if (! in_array($membership->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true)
            || ! $membership->facility->is_active) {
            throw ValidationException::withMessages([
                'membership' => __('facility_doctors.the_schedule_can_be_configured_after_the'),
            ]);
        }

        return $membership;
    }

    private function ensureCanActivate(DoctorFacility $membership, bool $activate): void
    {
        if (! $activate) {
            return;
        }

        if ($membership->membership_status !== DoctorFacility::STATUS_ACTIVE
            || $membership->doctor->verification_status !== 'verified'
            || ! $membership->facility->bookings_enabled) {
            throw ValidationException::withMessages([
                'is_active' => __('facility_doctors.activating_the_schedule_requires_an_active_membership'),
            ]);
        }
    }

    private function ensureOwnedException(
        Request $request,
        DoctorFacility $membership,
        DoctorScheduleException $exception,
    ): void {
        $facilityUser = $request->user('facility');

        abort_unless(
            $membership->facility_id === $facilityUser?->facility_id
            && $exception->doctorSchedule->doctor_facility_id === $membership->id,
            404,
        );
        abort_unless($facilityUser?->canManageFacilitySchedules(), 403);
    }

    private function respond(
        Request $request,
        DoctorFacility $membership,
        string $message,
    ): JsonResponse|RedirectResponse {
        $url = route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']);
        $affectedCount = $this->scheduleImpact->appointments($membership)->count();
        if ($affectedCount > 0) {
            $message .= ' '.__('يوجد :count موعدًا متأثرًا. راجع قائمة المواعيد المتأثرة لمعالجتها.', ['count' => $affectedCount]);
        }

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url, 'affected_count' => $affectedCount])
            : redirect()->to($url)->with('status', $message);
    }
}
