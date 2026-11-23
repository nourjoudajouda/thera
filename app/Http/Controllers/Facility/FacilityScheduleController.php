<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorFacility;
use App\Models\DoctorSchedule;
use App\Models\DoctorScheduleException;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class FacilityScheduleController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'specialty_id' => [
                'nullable',
                'integer',
                Rule::exists('facility_specialties', 'specialty_id')->where('facility_id', $facilityUser->facility_id),
            ],
            'doctor_facility_id' => [
                'nullable',
                'integer',
                Rule::exists('doctor_facilities', 'id')->where('facility_id', $facilityUser->facility_id),
            ],
            'state' => ['nullable', Rule::in(['available', 'full', 'leave', 'closure', 'off', 'incomplete', 'blocked', 'inactive', 'missing', 'suspended'])],
        ]);
        $filters = collect($filters)
            ->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)
            ->filter(fn (mixed $value): bool => $value !== null && $value !== '')
            ->all();

        $facility = $facilityUser->facility;
        $date = CarbonImmutable::parse(
            $filters['date'] ?? CarbonImmutable::today(config('thera.schedule_timezone'))->toDateString(),
            config('thera.schedule_timezone'),
        )->startOfDay();
        $startUtc = $date->utc();
        $endUtc = $date->addDay()->utc();

        $memberships = $facility->doctorMemberships()
            ->whereIn('membership_status', [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED])
            ->when($filters['search'] ?? null, fn (Builder $query, string $search): Builder => $query->whereHas(
                'doctor',
                fn (Builder $doctorQuery): Builder => $doctorQuery->where('name', 'like', '%'.$search.'%'),
            ))
            ->when($filters['specialty_id'] ?? null, fn (Builder $query, int $specialtyId): Builder => $query->where('specialty_id', $specialtyId))
            ->when($filters['doctor_facility_id'] ?? null, fn (Builder $query, int $membershipId): Builder => $query->whereKey($membershipId))
            ->with([
                'doctor:id,name,verification_status',
                'specialty:id,name_ar,name_en',
                'services' => fn ($query) => $query
                    ->where('is_active', true)
                    ->select(['id', 'doctor_facility_id', 'name', 'duration_minutes']),
                'schedule' => fn ($query) => $query->with([
                    'exceptions' => fn ($exceptionQuery) => $exceptionQuery
                        ->whereDate('date', $date->toDateString()),
                ]),
                'appointments' => fn ($query) => $query
                    ->select(['id', 'doctor_facility_id', 'starts_at', 'ends_at', 'status'])
                    ->where('starts_at', '<', $endUtc)
                    ->where('ends_at', '>', $startUtc)
                    ->whereNotIn('status', ['cancelled', 'expired'])
                    ->where(fn (Builder $appointmentQuery): Builder => $appointmentQuery
                        ->where('status', '!=', 'pending_payment')
                        ->orWhere('hold_expires_at', '>', now())),
            ])
            ->get()
            ->sortBy('doctor.name')
            ->values();

        $rows = $memberships->map(fn (DoctorFacility $membership): array => $this->scheduleRow(
            $membership,
            $date,
            $facility->bookings_enabled,
        ));
        $rows = $rows
            ->when($filters['state'] ?? null, fn (Collection $items, string $state): Collection => $items->where('state', $state))
            ->values();
        $counts = [
            'doctors' => $rows->count(),
            'working' => $rows->whereIn('state', ['available', 'full'])->count(),
            'booked' => $rows->sum('booked'),
            'remaining' => $rows->sum('remaining'),
        ];

        $doctorOptions = $facility->doctorMemberships()
            ->whereIn('membership_status', [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED])
            ->with(['doctor:id,name', 'specialty:id,name_ar,name_en'])
            ->get()
            ->sortBy('doctor.name')
            ->values();
        $specialties = $facility->specialtyAssignments()
            ->with('specialty:id,name_ar,name_en')
            ->get()
            ->pluck('specialty')
            ->sortBy('name_ar')
            ->values();

        return response()->view('facility.schedules.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facility,
            'rows' => $rows,
            'counts' => $counts,
            'filters' => $filters,
            'date' => $date,
            'doctorOptions' => $doctorOptions,
            'specialties' => $specialties,
            'stateLabels' => $this->stateLabels(),
            'canManage' => $facilityUser->canManageFacilitySchedules(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function scheduleRow(DoctorFacility $membership, CarbonImmutable $date, bool $facilityBookingsEnabled): array
    {
        $schedule = $membership->schedule;
        $exception = $schedule?->exceptions->first();
        $periods = $schedule?->periodsForDate($date) ?? [];
        $booked = $membership->appointments->count();
        $capacity = $schedule?->daily_capacity ?? 0;
        $remaining = max(0, $capacity - $booked);
        $minutes = collect($periods)->sum(fn (array $period): int => collect(DoctorSchedule::windows($period))
            ->sum(fn (array $window): int => $window[1] - $window[0]));
        $serviceIds = collect($periods)
            ->flatMap(fn (array $period): array => $period['service_ids'] ?? [])
            ->map(fn (mixed $serviceId): int => (int) $serviceId)
            ->unique();
        $services = $membership->services
            ->whereIn('id', $serviceIds)
            ->pluck('name')
            ->values();

        $state = match (true) {
            $membership->membership_status === DoctorFacility::STATUS_SUSPENDED => 'suspended',
            $schedule === null => 'missing',
            ! $schedule->is_active => 'inactive',
            $membership->doctor->verification_status !== 'verified' || ! $facilityBookingsEnabled => 'blocked',
            $exception?->type === 'leave' => 'leave',
            $exception?->type === 'closure' => 'closure',
            $periods === [] => 'off',
            $capacity === 0 || $services->isEmpty() => 'incomplete',
            $remaining === 0 => 'full',
            default => 'available',
        };

        return [
            'membership' => $membership,
            'schedule' => $schedule,
            'exception' => $exception,
            'periods' => $periods,
            'services' => $services,
            'minutes' => $minutes,
            'breaks' => collect($periods)->sum(fn (array $period): int => count($period['breaks'] ?? [])),
            'capacity' => $capacity,
            'booked' => $booked,
            'remaining' => $remaining,
            'state' => $state,
        ];
    }

    /** @return array<string, string> */
    private function stateLabels(): array
    {
        return [
            'available' => __('متاح للحجز'),
            'full' => __('مكتمل السعة'),
            'leave' => DoctorScheduleException::TYPES['leave'],
            'closure' => DoctorScheduleException::TYPES['closure'],
            'off' => __('لا يوجد دوام'),
            'incomplete' => __('إعداد الجدول غير مكتمل'),
            'blocked' => __('الحجز غير مفعّل'),
            'inactive' => __('الجدول متوقف'),
            'missing' => __('الجدول غير مُعد'),
            'suspended' => __('العضوية موقوفة'),
        ];
    }
}
