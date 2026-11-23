<?php

namespace App\Services\Scheduling;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DoctorScheduleImpact
{
    /** @return Collection<int, DoctorAppointment> */
    public function financialReviews(DoctorFacility $membership): Collection
    {
        return $membership->appointments()->where('status', 'cancelled')->where('is_test', false)
            ->whereHas('events', fn (Builder $query): Builder => $query
                ->where('action', 'cancelled')->where('after->financial_review_minor', '>', 0))
            ->withSum('payments as paid_minor', 'amount_minor')
            ->orderByDesc('updated_at')->orderByDesc('id')->get()
            ->filter(fn (DoctorAppointment $appointment): bool => $appointment->paidMinor() > 0)->values();
    }

    /** @return Collection<int, array{appointment: DoctorAppointment, reason: string}> */
    public function appointments(DoctorFacility $membership): Collection
    {
        $schedule = $membership->schedule()->with('exceptions')->first();
        if (! $schedule) {
            return collect();
        }
        $appointments = $membership->appointments()->where('ends_at', '>', now('UTC'))
            ->where(fn (Builder $query): Builder => $query->where('status', 'confirmed')
                ->orWhere(fn (Builder $hold): Builder => $hold->where('status', 'pending_payment')->where('hold_expires_at', '>', now('UTC'))))
            ->with(['doctor', 'visit'])->withSum('payments as paid_minor', 'amount_minor')
            ->orderBy('starts_at')->orderBy('id')->get();
        $counts = [];

        return $appointments->map(function (DoctorAppointment $appointment) use ($schedule, &$counts): array {
            $day = $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString();
            $counts[$day] = ($counts[$day] ?? 0) + 1;
            $reason = $this->outsideHoursReason($schedule, $appointment);
            if ($reason === '' && $counts[$day] > $schedule->daily_capacity) {
                $reason = __('الحجز يتجاوز السعة اليومية الجديدة.');
            }

            return ['appointment' => $appointment, 'reason' => $reason];
        })->filter(fn (array $item): bool => $item['reason'] !== '')->values();
    }

    private function outsideHoursReason(DoctorSchedule $schedule, DoctorAppointment $appointment): string
    {
        if (! $schedule->is_active) {
            return __('الجدول غير مفعّل.');
        }
        $start = $appointment->starts_at->setTimezone(config('thera.schedule_timezone'));
        $end = $appointment->ends_at->setTimezone(config('thera.schedule_timezone'));
        $date = CarbonImmutable::parse($start->toDateString(), config('thera.schedule_timezone'));
        foreach ($schedule->periodsForDate($date) as $period) {
            if (! in_array($appointment->doctor_service_id, $period['service_ids'], true)) {
                continue;
            }
            foreach (DoctorSchedule::windows($period) as [$from, $to]) {
                if ($start->greaterThanOrEqualTo($date->addMinutes($from)) && $end->lessThanOrEqualTo($date->addMinutes($to))) {
                    return '';
                }
            }
        }

        return __('الموعد خارج فترات الخدمة أو يتداخل مع استراحة أو إجازة.');
    }
}
