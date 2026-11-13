<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\SaveFacilityDoctorScheduleExceptionRequest;
use App\Http\Requests\Facility\Doctors\SaveFacilityDoctorScheduleRequest;
use App\Models\DoctorFacility;
use App\Models\DoctorScheduleException;
use App\Services\Scheduling\DoctorScheduleManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityDoctorScheduleController extends Controller
{
    public function __construct(private DoctorScheduleManager $scheduleManager) {}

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

        return $this->respond($request, $doctorFacility, 'تم حفظ جدول الطبيب وسعة الحجز.');
    }

    public function storeException(
        SaveFacilityDoctorScheduleExceptionRequest $request,
        DoctorFacility $doctorFacility,
    ): JsonResponse|RedirectResponse {
        $this->saveException($request, $doctorFacility);

        return $this->respond($request, $doctorFacility, 'تمت إضافة استثناء الجدول.');
    }

    public function updateException(
        SaveFacilityDoctorScheduleExceptionRequest $request,
        DoctorFacility $doctorFacility,
        DoctorScheduleException $doctorScheduleException,
    ): JsonResponse|RedirectResponse {
        $this->saveException($request, $doctorFacility, $doctorScheduleException);

        return $this->respond($request, $doctorFacility, 'تم تحديث استثناء الجدول.');
    }

    public function destroyException(
        Request $request,
        DoctorFacility $doctorFacility,
        DoctorScheduleException $doctorScheduleException,
    ): JsonResponse|RedirectResponse {
        $this->ensureOwnedException($request, $doctorFacility, $doctorScheduleException);
        $validated = $request->validate(
            ['revision' => ['required', 'integer', 'min:1']],
            ['revision.*' => 'نسخة الجدول غير صالحة. حدّث الصفحة.'],
        );

        DB::transaction(function () use ($doctorFacility, $doctorScheduleException, $validated): void {
            $membership = $this->configurableMembership($doctorFacility->id);
            $schedule = $membership->schedule()->lockForUpdate()->firstOrFail();
            $this->scheduleManager->assertRevision((int) $validated['revision'], $schedule);
            $doctorScheduleException->delete();
            $schedule->increment('revision');
            $this->scheduleManager->assertNoDoctorConflicts($membership->doctor);
        });

        return $this->respond($request, $doctorFacility, 'تم حذف الاستثناء وإعادة تطبيق الجدول الأسبوعي.');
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
                    'revision' => 'احفظ جدول الطبيب قبل إضافة الاستثناءات.',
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
                    'date' => 'يوجد استثناء لهذا التاريخ. عدّل الاستثناء الموجود بدلًا من إضافته مرتين.',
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
        $membership = DoctorFacility::query()
            ->with(['doctor', 'facility'])
            ->lockForUpdate()
            ->findOrFail($membershipId);

        if (! in_array($membership->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true)
            || ! $membership->facility->is_active) {
            throw ValidationException::withMessages([
                'membership' => 'يمكن إعداد الجدول بعد قبول الطبيب، ويجب أن يكون المركز نشطًا.',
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
                'is_active' => 'تفعيل الجدول يتطلب عضوية نشطة وطبيبًا موثقًا وتفعيل حجوزات المركز. يمكنك حفظه متوقفًا مؤقتًا.',
            ]);
        }
    }

    private function ensureOwnedException(
        Request $request,
        DoctorFacility $membership,
        DoctorScheduleException $exception,
    ): void {
        abort_unless(
            $membership->facility_id === $request->user('facility')?->facility_id
            && $exception->doctorSchedule->doctor_facility_id === $membership->id,
            404,
        );
    }

    private function respond(
        Request $request,
        DoctorFacility $membership,
        string $message,
    ): JsonResponse|RedirectResponse {
        $url = route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
