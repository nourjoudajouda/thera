<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\FacilityUser;
use App\Services\Facility\FacilityReception;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FacilityReceptionController extends Controller
{
    public const STATES = [
        'not_arrived' => 'لم يصل',
        'waiting_payment' => 'وصل وينتظر التحصيل',
        'ready' => 'جاهز وينتظر',
        'called' => 'تم الاستدعاء',
        'late' => 'متأخر',
        'departed' => 'غادر',
        'in_visit' => 'داخل الزيارة',
        'completed' => 'انتهت الزيارة',
        'no_show' => 'لم يحضر',
    ];

    public function __invoke(Request $request, FacilityReception $reception): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'doctor_facility_id' => ['nullable', 'integer', 'min:1'],
            'state' => ['nullable', Rule::in(array_keys(self::STATES))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $day = CarbonImmutable::parse(
            $filters['date'] ?? CarbonImmutable::today(config('thera.schedule_timezone'))->toDateString(),
            config('thera.schedule_timezone'),
        );
        $memberships = $this->accessibleMemberships($facilityUser);
        $allAppointments = $reception->appointmentsForDay($memberships->modelKeys(), $day);
        $this->addQueueMovementAvailability($allAppointments);
        $appointments = $this->filteredAppointments($allAppointments, $filters);
        $summary = $reception->summary($allAppointments);
        $permissions = $this->permissionMap($facilityUser, $memberships);
        $doctorQueues = $memberships->map(function (DoctorFacility $membership) use ($allAppointments): array {
            $doctorAppointments = $allAppointments->where('doctor_facility_id', $membership->id);

            return [
                'membership' => $membership,
                'waiting' => $doctorAppointments->whereIn('reception_state', FacilityReception::WAITING_STATES)->count(),
                'called' => $doctorAppointments->where('reception_state', 'called')->count(),
            ];
        });

        return response()->view('facility.reception.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
            'appointments' => $appointments,
            'memberships' => $memberships,
            'permissions' => $permissions,
            'doctorQueues' => $doctorQueues,
            'summary' => $summary,
            'filters' => $filters,
            'day' => $day,
            'today' => CarbonImmutable::today(config('thera.schedule_timezone'))->toDateString(),
            'states' => collect(array_keys(self::STATES))
                ->mapWithKeys(fn (string $state): array => [$state => __("facility.reception.states.{$state}")])
                ->all(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @return EloquentCollection<int, DoctorFacility> */
    private function accessibleMemberships(FacilityUser $facilityUser): EloquentCollection
    {
        return DoctorFacility::query()
            ->where('facility_id', $facilityUser->facility_id)
            ->when(! $facilityUser->canManageAllFacilityAppointments(), fn (Builder $query): Builder => $query->whereHas(
                'staffAuthorizations',
                fn (Builder $authorizationQuery): Builder => $authorizationQuery
                    ->where('facility_user_id', $facilityUser->id)
                    ->where('is_active', true)
                    ->whereJsonContains('permissions', 'view_appointments'),
            ))
            ->with(['doctor:id,name,verification_status', 'specialty:id,name_ar,name_en'])
            ->orderBy('id')
            ->get();
    }

    /** @param array<string, mixed> $filters
     * @return Collection<int, DoctorAppointment>
     */
    private function filteredAppointments(EloquentCollection $appointments, array $filters): Collection
    {
        $filtered = $appointments
            ->when(isset($filters['doctor_facility_id']), fn (Collection $items): Collection => $items->where('doctor_facility_id', (int) $filters['doctor_facility_id']))
            ->when(isset($filters['state']), fn (Collection $items): Collection => $items->where('reception_state', $filters['state']))
            ->when(isset($filters['search']), function (Collection $items) use ($filters): Collection {
                $search = Str::lower(trim($filters['search']));

                return $items->filter(fn (DoctorAppointment $appointment): bool => Str::contains(Str::lower(implode(' ', [
                    $appointment->patient_name,
                    $appointment->patient_phone,
                    $appointment->service_name,
                    $appointment->doctor->name,
                    '#'.$appointment->id,
                ])), $search));
            });

        $rank = ['waiting_payment' => 0, 'ready' => 0, 'late' => 0, 'called' => 0, 'not_arrived' => 3, 'in_visit' => 4, 'completed' => 5, 'departed' => 6, 'no_show' => 7];

        return $filtered->sortBy(fn (DoctorAppointment $appointment): string => sprintf(
            '%02d-%01d-%010d-%s-%010d',
            $rank[$appointment->reception_state] ?? 9,
            $appointment->queue_order === null ? 1 : 0,
            $appointment->queue_order ?? 0,
            ($appointment->arrived_at ?? $appointment->starts_at)->format('YmdHis'),
            $appointment->id,
        ))->values();
    }

    /** @param EloquentCollection<int, DoctorAppointment> $appointments */
    private function addQueueMovementAvailability(EloquentCollection $appointments): void
    {
        $appointments->each(function (DoctorAppointment $appointment): void {
            $appointment->setAttribute('can_move_up', false);
            $appointment->setAttribute('can_move_down', false);
        });

        $appointments
            ->filter(fn (DoctorAppointment $appointment): bool => $appointment->status === 'confirmed'
                && $appointment->arrived_at !== null
                && $appointment->visit === null
                && $appointment->queue_status !== 'departed')
            ->groupBy('doctor_facility_id')
            ->each(function (Collection $doctorAppointments): void {
                $queue = $doctorAppointments->sortBy(fn (DoctorAppointment $appointment): string => sprintf(
                    '%01d-%010d-%s-%010d',
                    $appointment->queue_order === null ? 1 : 0,
                    $appointment->queue_order ?? 0,
                    $appointment->arrived_at->format('YmdHis'),
                    $appointment->id,
                ))->values();

                $queue->each(function (DoctorAppointment $appointment, int $index) use ($queue): void {
                    $appointment->setAttribute('can_move_up', $index > 0);
                    $appointment->setAttribute('can_move_down', $index < $queue->count() - 1);
                });
            });
    }

    /** @return array<int, list<string>> */
    private function permissionMap(FacilityUser $facilityUser, EloquentCollection $memberships): array
    {
        if ($facilityUser->canManageAllFacilityAppointments()) {
            return $memberships->mapWithKeys(fn (DoctorFacility $membership): array => [
                $membership->id => array_keys(DoctorFacilityStaffAuthorization::PERMISSIONS),
            ])->all();
        }

        return $facilityUser->doctorStaffAuthorizations()
            ->whereIn('doctor_facility_id', $memberships->modelKeys())
            ->where('is_active', true)
            ->get(['doctor_facility_id', 'permissions'])
            ->mapWithKeys(fn ($authorization): array => [$authorization->doctor_facility_id => $authorization->permissions])
            ->all();
    }
}
