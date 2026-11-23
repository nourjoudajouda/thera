<?php

namespace App\Services\Scheduling;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class DoctorScheduleManager
{
    public function assertRevision(int $revision, ?DoctorSchedule $schedule): void
    {
        if ($revision !== ($schedule?->revision ?? 0)) {
            throw ValidationException::withMessages([
                'revision' => __('facility_doctors.stale_revision'),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $periods
     * @return list<array<string, mixed>>
     */
    public function normalizePeriods(array $periods, DoctorFacility $membership): array
    {
        $services = $membership->services()->get()->keyBy('id');
        $normalized = [];

        foreach ($periods as $index => $period) {
            if ($period['end'] <= $period['start']) {
                throw ValidationException::withMessages([
                    "periods.{$index}.end" => __('facility_doctors.period_end'),
                ]);
            }

            $breaks = array_values($period['breaks']);
            usort($breaks, fn (array $first, array $second): int => strcmp($first['start'], $second['start']));
            $lastEnd = $period['start'];

            foreach ($breaks as $break) {
                if ($break['end'] <= $break['start'] || $break['start'] < $lastEnd || $break['end'] > $period['end']) {
                    throw ValidationException::withMessages([
                        "periods.{$index}.breaks" => __('facility_doctors.invalid_breaks'),
                    ]);
                }

                $lastEnd = $break['end'];
            }

            $serviceIds = array_values(array_unique(array_map('intval', $period['service_ids'])));
            $normalizedPeriod = [
                'weekday' => (int) $period['weekday'],
                'start' => $period['start'],
                'end' => $period['end'],
                'breaks' => $breaks,
                'service_ids' => $serviceIds,
            ];
            $maxMinutes = collect(DoctorSchedule::windows($normalizedPeriod))
                ->max(fn (array $window): int => $window[1] - $window[0]) ?? 0;

            foreach ($serviceIds as $serviceId) {
                $service = $services->get($serviceId);

                if (! $service) {
                    throw ValidationException::withMessages([
                        "periods.{$index}.service_ids" => __('facility_doctors.facility_services'),
                    ]);
                }

                if ($service->duration_minutes > $maxMinutes) {
                    throw ValidationException::withMessages([
                        "periods.{$index}.service_ids" => __('facility_doctors.service_too_long', ['service' => $service->name]),
                    ]);
                }
            }

            foreach ($normalized as $otherPeriod) {
                if ($otherPeriod['weekday'] === $normalizedPeriod['weekday']
                    && $this->overlaps($otherPeriod, $normalizedPeriod)) {
                    throw ValidationException::withMessages([
                        'periods' => __('facility_doctors.two_periods_on_the_same_day_cannot'),
                    ]);
                }
            }

            $normalized[] = $normalizedPeriod;
        }

        usort($normalized, fn (array $first, array $second): int => [$first['weekday'], $first['start']] <=> [$second['weekday'], $second['start']]);

        return $normalized;
    }

    public function assertNoDoctorConflicts(Doctor $doctor): void
    {
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $schedules = DoctorSchedule::query()
            ->where('is_active', true)
            ->whereHas('doctorFacility', fn ($query) => $query
                ->whereBelongsTo($doctor)
                ->where('membership_status', DoctorFacility::STATUS_ACTIVE)
                ->whereHas('facility', fn ($facilityQuery) => $facilityQuery->where('is_active', true)))
            ->with([
                'doctorFacility.facility',
                'exceptions' => fn ($query) => $query->where('date', '>=', $today->toDateString()),
            ])
            ->get();
        $exceptionDates = $schedules
            ->flatMap(fn (DoctorSchedule $schedule) => $schedule->exceptions->pluck('date'))
            ->map(fn ($date): string => $date->toDateString())
            ->unique();

        foreach ($schedules as $index => $firstSchedule) {
            foreach ($schedules->slice($index + 1) as $secondSchedule) {
                foreach ($firstSchedule->periods as $firstPeriod) {
                    foreach ($secondSchedule->periods as $secondPeriod) {
                        if ($firstPeriod['weekday'] === $secondPeriod['weekday']
                            && $this->overlaps($firstPeriod, $secondPeriod)) {
                            $this->throwConflict($secondSchedule->doctorFacility->facility->name);
                        }
                    }
                }

                foreach ($exceptionDates as $dateString) {
                    $date = CarbonImmutable::parse($dateString, config('thera.schedule_timezone'));

                    foreach ($firstSchedule->periodsForDate($date) as $firstPeriod) {
                        foreach ($secondSchedule->periodsForDate($date) as $secondPeriod) {
                            if ($this->overlaps($firstPeriod, $secondPeriod)) {
                                $this->throwConflict(__('facility_doctors.conflict_date', ['facility' => $secondSchedule->doctorFacility->facility->name, 'date' => $dateString]));
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     */
    private function overlaps(array $first, array $second): bool
    {
        return $first['start'] < $second['end'] && $first['end'] > $second['start'];
    }

    private function throwConflict(string $facilityName): never
    {
        throw ValidationException::withMessages([
            'periods' => __('facility_doctors.schedule_conflict', ['facility' => $facilityName]),
        ]);
    }
}
