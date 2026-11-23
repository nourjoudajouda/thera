<?php

namespace App\Services\Facility;

use App\Models\DoctorAppointment;
use App\Models\DoctorPayment;
use App\Models\DoctorVisit;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FacilityReport
{
    public const TYPES = ['appointments' => 'المواعيد', 'visits' => 'الزيارات', 'collections' => 'التحصيل', 'balances' => 'الأرصدة'];

    /** @param array<string, mixed> $filters */
    public function query(FacilityUser $actor, string $report, array $filters): Builder
    {
        $from = CarbonImmutable::parse($filters['from'], config('thera.schedule_timezone'))->startOfDay()->utc();
        $until = CarbonImmutable::parse($filters['to'], config('thera.schedule_timezone'))->addDay()->startOfDay()->utc();
        $query = DoctorAppointment::query()->toBase()
            ->join('doctor_facilities as membership', 'membership.id', '=', 'doctor_appointments.doctor_facility_id')
            ->join('doctors as doctor', 'doctor.id', '=', 'membership.doctor_id')
            ->where('membership.facility_id', $actor->facility_id)
            ->whereIn('membership.id', $actor->accessibleDoctorFacilityIds('view_appointments'))
            ->where('doctor_appointments.is_test', false)
            ->when($filters['doctor_facility_id'] ?? null, fn (Builder $query, mixed $id): Builder => $query->where('membership.id', $id))
            ->when($filters['source'] ?? null, fn (Builder $query, string $source): Builder => $query->where('doctor_appointments.source', $source))
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(fn (Builder $query): Builder => $query
                    ->where('doctor_appointments.patient_name', 'like', '%'.$search.'%')
                    ->orWhere('doctor.name', 'like', '%'.$search.'%')
                    ->orWhere('doctor_appointments.id', $search));
            });

        $columns = ['doctor_appointments.id as appointment_id', 'doctor_appointments.starts_at as appointment_starts_at', 'doctor_appointments.patient_name', 'doctor.name as doctor_name', 'doctor_appointments.service_name', 'doctor_appointments.source'];
        if ($report === 'collections') {
            $query->join('doctor_payments as payment', 'payment.doctor_appointment_id', '=', 'doctor_appointments.id')
                ->leftJoin('facility_users as employee', 'employee.id', '=', 'payment.facility_user_id')
                ->where('payment.created_at', '>=', $from)->where('payment.created_at', '<', $until)
                ->when($filters['status'] ?? null, fn (Builder $query, string $kind): Builder => $query->where('payment.kind', $kind))
                ->when($filters['method'] ?? null, fn (Builder $query, string $method): Builder => $query->where('payment.method', $method))
                ->when($filters['currency'] ?? null, fn (Builder $query, string $currency): Builder => $query->where('payment.currency', $currency))
                ->select([...$columns, 'payment.id', 'payment.created_at as occurred_at', 'payment.kind as status', 'payment.currency', 'payment.method', 'payment.reason', 'payment.reversal_of_id',
                    DB::raw('COALESCE(employee.name, doctor.name) as actor_name'), DB::raw('0 as charge_minor'), 'payment.amount_minor as paid_minor',
                    DB::raw('CASE WHEN payment.amount_minor > 0 THEN payment.amount_minor ELSE 0 END as collected_minor'),
                    DB::raw('CASE WHEN payment.amount_minor < 0 THEN -payment.amount_minor ELSE 0 END as reversed_minor'),
                    DB::raw('0 as due_minor'), DB::raw('0 as credit_minor')]);
        } elseif ($report === 'visits') {
            $query->join('doctor_visits as visit', 'visit.doctor_appointment_id', '=', 'doctor_appointments.id')
                ->whereColumn('visit.doctor_facility_id', 'membership.id')->whereColumn('visit.doctor_id', 'membership.doctor_id')
                ->where('visit.started_at', '>=', $from)->where('visit.started_at', '<', $until)
                ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('visit.status', $status))
                ->select([...$columns, 'visit.id', 'visit.started_at as occurred_at', 'visit.closed_at', 'visit.status', 'doctor_appointments.currency',
                    DB::raw('0 as charge_minor'), DB::raw('0 as paid_minor'), DB::raw('0 as collected_minor'), DB::raw('0 as reversed_minor'), DB::raw('0 as due_minor'), DB::raw('0 as credit_minor')]);
        } else {
            $payments = DoctorPayment::query()->selectRaw('COALESCE(SUM(amount_minor), 0)')
                ->whereColumn('doctor_appointment_id', 'doctor_appointments.id')
                ->whereColumn('currency', 'doctor_appointments.currency')->where('created_at', '<', $until);
            $query->where('doctor_appointments.starts_at', '>=', $from)->where('doctor_appointments.starts_at', '<', $until)
                ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('doctor_appointments.status', $status))
                ->select([...$columns, 'doctor_appointments.id', 'doctor_appointments.starts_at as occurred_at', 'doctor_appointments.status', 'doctor_appointments.currency',
                    DB::raw($report === 'balances' ? "CASE WHEN doctor_appointments.status IN ('confirmed', 'completed') THEN doctor_appointments.price_minor ELSE 0 END as charge_minor" : 'doctor_appointments.price_minor as charge_minor'),
                    DB::raw('0 as collected_minor'), DB::raw('0 as reversed_minor')])->selectSub($payments, 'paid_minor');
            $query = DB::query()->fromSub($query, 'booking_totals')->select('*')
                ->selectRaw('CASE WHEN charge_minor > paid_minor THEN charge_minor - paid_minor ELSE 0 END as due_minor')
                ->selectRaw('CASE WHEN paid_minor > charge_minor THEN paid_minor - charge_minor ELSE 0 END as credit_minor');
        }

        if ($report !== 'collections' && isset($filters['currency'])) {
            $query->where($report === 'visits' ? 'doctor_appointments.currency' : 'currency', $filters['currency']);
        }
        $query = DB::query()->fromSub($query, 'report_rows');
        if ($report === 'balances' && isset($filters['balance'])) {
            match ($filters['balance']) {
                'due' => $query->where('due_minor', '>', 0),
                'credit' => $query->where('credit_minor', '>', 0),
                'settled' => $query->where('due_minor', 0)->where('credit_minor', 0),
            };
        }

        return $query;
    }

    /** @return Collection<int, object> */
    public function totals(Builder $query): Collection
    {
        return (clone $query)->select('currency')->selectRaw('COUNT(*) as records_count, SUM(charge_minor) as charge_minor, SUM(paid_minor) as paid_minor, SUM(collected_minor) as collected_minor, SUM(reversed_minor) as reversed_minor, SUM(due_minor) as due_minor, SUM(credit_minor) as credit_minor')
            ->groupBy('currency')->orderBy('currency')->get()->map(function (object $total): object {
                foreach (['records_count', 'charge_minor', 'paid_minor', 'collected_minor', 'reversed_minor', 'due_minor', 'credit_minor'] as $field) {
                    $total->{$field} = (int) $total->{$field};
                }

                return $total;
            });
    }

    /** @return array<string, string> */
    public function columns(string $report): array
    {
        $base = ['id' => 'رقم السجل', 'appointment_id' => 'رقم الموعد', 'occurred_at' => 'التاريخ والوقت', 'doctor_name' => 'الطبيب', 'patient_name' => 'المريض', 'service_name' => 'الخدمة', 'source' => 'مصدر الحجز', 'status' => 'الحالة', 'currency' => 'العملة'];

        return $base + match ($report) {
            'visits' => ['closed_at' => 'وقت إغلاق الزيارة'],
            'collections' => ['method' => 'طريقة التحصيل', 'actor_name' => 'المنفذ', 'paid_minor' => 'قيمة القيد', 'reversal_of_id' => 'القيد الأصلي', 'reason' => 'السبب'],
            'balances' => ['charge_minor' => 'المستحق على الموعد', 'paid_minor' => 'صافي التحصيل', 'due_minor' => 'الرصيد المطلوب', 'credit_minor' => 'رصيد لصالح المريض'],
            default => ['charge_minor' => 'قيمة الحجز'],
        };
    }

    public function value(object $row, string $field, string $report): string
    {
        $value = $row->{$field} ?? null;
        if ($value === null || $value === '') {
            return '—';
        }
        if (str_ends_with($field, '_minor')) {
            return DoctorAppointment::formatMoney((int) $value, $row->currency);
        }
        if (in_array($field, ['occurred_at', 'closed_at'], true)) {
            return CarbonImmutable::parse($value)->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i');
        }
        if ($field === 'status') {
            return __((match ($report) {
                'visits' => DoctorVisit::STATUSES,
                'collections' => ['payment' => 'تحصيل', 'reversal' => 'قيد عكسي'],
                default => DoctorAppointment::STATUSES,
            })[$value] ?? $value);
        }
        if ($field === 'method') {
            return __(DoctorPayment::METHODS[$value] ?? $value);
        }
        if ($field === 'source') {
            return __(['facility' => 'المركز', 'doctor' => 'الطبيب', 'patient_app' => 'تطبيق المريض'][$value] ?? $value);
        }

        return (string) $value;
    }
}
