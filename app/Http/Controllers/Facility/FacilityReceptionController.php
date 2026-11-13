<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\FacilityUser;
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
        'in_visit' => 'داخل الزيارة',
        'completed' => 'انتهت الزيارة',
        'no_show' => 'لم يحضر',
    ];

    public function __invoke(Request $request): Response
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
        $allAppointments = DoctorAppointment::query()
            ->whereIn('doctor_facility_id', $memberships->modelKeys())
            ->where('starts_at', '>=', $day->startOfDay()->utc())
            ->where('starts_at', '<', $day->addDay()->startOfDay()->utc())
            ->where('status', '!=', 'cancelled')
            ->with([
                'doctor:id,name,account_preferences',
                'doctorFacility:id,facility_id,doctor_id,specialty_id,membership_status',
                'doctorFacility.specialty:id,name_ar',
                'doctorFacility.facility:id,name,is_active',
                'queueEntry:id,doctor_appointment_id,called_at',
                'visit:id,doctor_appointment_id,status,started_at,closed_at',
            ])
            ->withSum('payments as paid_minor', 'amount_minor')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->each(fn (DoctorAppointment $appointment) => $appointment->setAttribute('reception_state', $this->state($appointment)));
        $appointments = $this->filteredAppointments($allAppointments, $filters);
        $summary = [
            'expected' => $allAppointments->count(),
            'arrived' => $allAppointments->whereNotNull('arrived_at')->count(),
            'waiting' => $allAppointments->whereIn('reception_state', ['waiting_payment', 'ready', 'called'])->count(),
            'in_visit' => $allAppointments->where('reception_state', 'in_visit')->count(),
            'completed' => $allAppointments->where('reception_state', 'completed')->count(),
        ];
        $permissions = $this->permissionMap($facilityUser, $memberships);
        $doctorQueues = $memberships->map(function (DoctorFacility $membership) use ($allAppointments): array {
            $doctorAppointments = $allAppointments->where('doctor_facility_id', $membership->id);

            return [
                'membership' => $membership,
                'waiting' => $doctorAppointments->whereIn('reception_state', ['waiting_payment', 'ready', 'called'])->count(),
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
            'states' => self::STATES,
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
            ->with(['doctor:id,name,verification_status', 'specialty:id,name_ar'])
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

        $rank = ['waiting_payment' => 0, 'ready' => 1, 'called' => 2, 'not_arrived' => 3, 'in_visit' => 4, 'completed' => 5, 'no_show' => 6];

        return $filtered->sortBy(fn (DoctorAppointment $appointment): string => sprintf(
            '%02d-%s-%010d',
            $rank[$appointment->reception_state] ?? 9,
            ($appointment->arrived_at ?? $appointment->starts_at)->format('YmdHis'),
            $appointment->id,
        ))->values();
    }

    private function state(DoctorAppointment $appointment): string
    {
        if ($appointment->status === 'completed' || $appointment->visit?->closed_at) {
            return 'completed';
        }

        if ($appointment->status === 'no_show') {
            return 'no_show';
        }

        if (! $appointment->arrived_at) {
            return 'not_arrived';
        }

        if ($appointment->visit && ! $appointment->visit->closed_at) {
            return 'in_visit';
        }

        if ($appointment->remainingMinor() > 0 && $appointment->doctor->requiresCollectionBeforeVisit()) {
            return 'waiting_payment';
        }

        return $appointment->queueEntry ? 'called' : 'ready';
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
