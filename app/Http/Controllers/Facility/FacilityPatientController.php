<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorPatient;
use App\Models\DoctorPayment;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FacilityPatientController extends Controller
{
    public const DIRECTORY_STATES = ['upcoming', 'visited', 'balance_due'];

    public function __invoke(Request $request): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'doctor_facility_id' => ['nullable', 'integer', 'min:1'],
            'state' => ['nullable', Rule::in(self::DIRECTORY_STATES)],
            'patient' => ['nullable', 'integer', 'min:1'],
        ]);
        $filters = collect($filters)
            ->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)
            ->filter(fn (mixed $value): bool => $value !== null && $value !== '')
            ->all();
        $memberships = $this->accessibleMemberships($facilityUser);
        $membershipIds = $memberships->modelKeys();

        if (isset($filters['doctor_facility_id'])) {
            abort_unless(in_array((int) $filters['doctor_facility_id'], $membershipIds, true), 404);
        }

        $now = CarbonImmutable::now('UTC');
        $accessibleAppointments = $this->accessibleAppointments($membershipIds);
        $summary = $this->summary(clone $accessibleAppointments, $now);
        $directoryQuery = clone $accessibleAppointments;
        $this->applyFilters($directoryQuery, $filters, $now);
        $patients = $directoryQuery
            ->leftJoin('doctor_patients', 'doctor_patients.id', '=', 'doctor_appointments.doctor_patient_id')
            ->selectRaw($this->identityExpression().' as patient_key')
            ->selectRaw('COUNT(*) as appointments_count')
            ->selectRaw('MAX(doctor_appointments.starts_at) as latest_activity_at')
            ->selectRaw('MAX(doctor_appointments.id) as record_id')
            ->groupByRaw($this->identityExpression())
            ->orderByDesc('latest_activity_at')
            ->orderByDesc('record_id')
            ->paginate(20)
            ->withQueryString();
        $patientKeys = $patients->getCollection()->pluck('patient_key')->map(fn (mixed $key): int => (int) $key)->all();
        $appointmentGroups = $this->appointmentsForPatientKeys($membershipIds, $patientKeys);
        $patients->setCollection($patients->getCollection()->map(
            fn (DoctorAppointment $row): array => $this->directoryEntry($row, $appointmentGroups->get((int) $row->patient_key, new Collection), $now),
        ));
        $selectedPatient = isset($filters['patient'])
            ? $this->selectedPatient($membershipIds, (int) $filters['patient'], $now)
            : null;

        return response()->view('facility.patients.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
            'memberships' => $memberships,
            'patients' => $patients,
            'selectedPatient' => $selectedPatient,
            'summary' => $summary,
            'filters' => $filters,
            'states' => __('facility.patients.states'),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @return Collection<int, DoctorFacility> */
    private function accessibleMemberships(FacilityUser $facilityUser): Collection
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
            ->with('doctor:id,name')
            ->orderBy('id')
            ->get();
    }

    /** @param list<int> $membershipIds */
    private function accessibleAppointments(array $membershipIds): Builder
    {
        return DoctorAppointment::query()
            ->whereIn('doctor_facility_id', $membershipIds)
            ->where('is_test', false);
    }

    private function identityExpression(): string
    {
        return 'CASE '
            .'WHEN doctor_patients.patient_id IS NOT NULL THEN -doctor_patients.patient_id '
            .'WHEN doctor_appointments.doctor_patient_id IS NOT NULL THEN doctor_appointments.doctor_patient_id '
            .'ELSE 1000000000 + doctor_appointments.id END';
    }

    /** @param array<string, mixed> $filters */
    private function applyFilters(Builder $query, array $filters, CarbonImmutable $now): void
    {
        $paid = DoctorPayment::query()
            ->selectRaw('COALESCE(SUM(amount_minor), 0)')
            ->whereColumn('doctor_appointment_id', 'doctor_appointments.id');

        $query
            ->when(isset($filters['doctor_facility_id']), fn (Builder $appointmentQuery): Builder => $appointmentQuery->where('doctor_facility_id', (int) $filters['doctor_facility_id']))
            ->when(isset($filters['search']), function (Builder $appointmentQuery) use ($filters): Builder {
                $search = $filters['search'];
                $appointmentId = ltrim($search, '#');

                return $appointmentQuery->where(function (Builder $searchQuery) use ($search, $appointmentId): void {
                    $searchQuery
                        ->where('doctor_appointments.patient_name', 'like', '%'.$search.'%')
                        ->orWhere('doctor_appointments.patient_phone', 'like', '%'.$search.'%')
                        ->when(ctype_digit($appointmentId), fn (Builder $idQuery): Builder => $idQuery->orWhereKey((int) $appointmentId));
                });
            })
            ->when(($filters['state'] ?? null) === 'upcoming', fn (Builder $appointmentQuery): Builder => $appointmentQuery
                ->where('status', 'confirmed')
                ->where('starts_at', '>=', $now))
            ->when(($filters['state'] ?? null) === 'visited', fn (Builder $appointmentQuery): Builder => $appointmentQuery
                ->where(fn (Builder $historyQuery): Builder => $historyQuery
                    ->where('starts_at', '<', $now)
                    ->orWhereIn('status', ['completed', 'no_show', 'cancelled'])))
            ->when(($filters['state'] ?? null) === 'balance_due', fn (Builder $appointmentQuery): Builder => $appointmentQuery
                ->whereIn('status', ['confirmed', 'completed'])
                ->where('price_minor', '>', $paid));
    }

    /** @return array{total: int, upcoming: int, visited: int, balance_due: int} */
    private function summary(Builder $query, CarbonImmutable $now): array
    {
        $paid = DoctorPayment::query()
            ->selectRaw('COALESCE(SUM(amount_minor), 0)')
            ->whereColumn('doctor_appointment_id', 'doctor_appointments.id');
        $total = fn (Builder $appointments): int => (int) $appointments
            ->leftJoin('doctor_patients', 'doctor_patients.id', '=', 'doctor_appointments.doctor_patient_id')
            ->distinct()
            ->count(DB::raw($this->identityExpression()));

        return [
            'total' => $total(clone $query),
            'upcoming' => $total((clone $query)->where('status', 'confirmed')->where('starts_at', '>=', $now)),
            'visited' => $total((clone $query)->where('status', 'completed')),
            'balance_due' => $total((clone $query)->whereIn('status', ['confirmed', 'completed'])->where('price_minor', '>', $paid)),
        ];
    }

    /**
     * @param  list<int>  $membershipIds
     * @param  list<int>  $patientKeys
     * @return SupportCollection<int, Collection<int, DoctorAppointment>>
     */
    private function appointmentsForPatientKeys(array $membershipIds, array $patientKeys): SupportCollection
    {
        if ($patientKeys === []) {
            return collect();
        }

        $globalPatientIds = collect($patientKeys)->filter(fn (int $key): bool => $key < 0)->map(fn (int $key): int => abs($key))->values();
        $localPatientIds = collect($patientKeys)->filter(fn (int $key): bool => $key > 0 && $key < 1000000000)->values();
        $orphanAppointmentIds = collect($patientKeys)->filter(fn (int $key): bool => $key >= 1000000000)->map(fn (int $key): int => $key - 1000000000)->values();

        return $this->accessibleAppointments($membershipIds)
            ->where(function (Builder $query) use ($globalPatientIds, $localPatientIds, $orphanAppointmentIds): void {
                $query
                    ->when($globalPatientIds->isNotEmpty(), fn (Builder $identityQuery): Builder => $identityQuery->orWhereHas('patient', fn (Builder $patientQuery): Builder => $patientQuery->whereIn('patient_id', $globalPatientIds)))
                    ->when($localPatientIds->isNotEmpty(), fn (Builder $identityQuery): Builder => $identityQuery->orWhereIn('doctor_patient_id', $localPatientIds))
                    ->when($orphanAppointmentIds->isNotEmpty(), fn (Builder $identityQuery): Builder => $identityQuery->orWhereIn('id', $orphanAppointmentIds));
            })
            ->with(['doctor:id,name', 'doctorFacility:id,facility_id,doctor_id', 'patient:id,patient_id'])
            ->withSum('payments as paid_minor', 'amount_minor')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (DoctorAppointment $appointment): int => $this->appointmentIdentity($appointment));
    }

    private function appointmentIdentity(DoctorAppointment $appointment): int
    {
        if ($appointment->patient?->patient_id) {
            return -$appointment->patient->patient_id;
        }

        return $appointment->doctor_patient_id ?? 1000000000 + $appointment->id;
    }

    /**
     * @param  Collection<int, DoctorAppointment>  $appointments
     * @return array<string, mixed>
     */
    private function directoryEntry(DoctorAppointment $row, Collection $appointments, CarbonImmutable $now): array
    {
        $latest = $appointments->first();
        $upcoming = $appointments
            ->filter(fn (DoctorAppointment $appointment): bool => $appointment->status === 'confirmed' && $appointment->starts_at->greaterThanOrEqualTo($now))
            ->sortBy('starts_at')
            ->first();
        $doctors = $appointments->pluck('doctor.name')->filter()->unique()->values();
        $remainingByCurrency = $appointments
            ->whereIn('status', ['confirmed', 'completed'])
            ->groupBy('currency')
            ->map(fn (Collection $currencyAppointments): int => $currencyAppointments->sum(fn (DoctorAppointment $appointment): int => $appointment->remainingMinor()))
            ->filter(fn (int $amount): bool => $amount > 0);

        return [
            'record_id' => (int) $row->record_id,
            'patient_key' => (int) $row->patient_key,
            'name' => $latest?->patient_name ?? __('facility.patients.center_patient'),
            'phone' => $latest?->patient_phone ?? '—',
            'appointments_count' => (int) $row->appointments_count,
            'latest' => $latest,
            'upcoming' => $upcoming,
            'doctors' => $doctors,
            'remaining_by_currency' => $remainingByCurrency,
        ];
    }

    /**
     * @param  list<int>  $membershipIds
     * @return array<string, mixed>
     */
    private function selectedPatient(array $membershipIds, int $appointmentId, CarbonImmutable $now): array
    {
        $anchor = $this->accessibleAppointments($membershipIds)->with('patient:id,patient_id')->findOrFail($appointmentId);
        $identity = $this->appointmentIdentity($anchor);
        $appointments = $this->appointmentsForPatientKeys($membershipIds, [$identity])
            ->get($identity, new Collection)
            ->take(30)
            ->values();
        $latest = $appointments->firstOrFail();
        $upcoming = $appointments
            ->filter(fn (DoctorAppointment $appointment): bool => $appointment->status === 'confirmed' && $appointment->starts_at->greaterThanOrEqualTo($now))
            ->sortBy('starts_at')
            ->first();
        $doctorPatientIds = $appointments->pluck('doctor_patient_id')->filter()->unique()->values();
        $hasTheraAccount = $doctorPatientIds->isNotEmpty() && DoctorPatient::query()
            ->whereIn('id', $doctorPatientIds)
            ->whereNotNull('patient_id')
            ->exists();

        return [
            'name' => $latest->patient_name,
            'phone' => $latest->patient_phone,
            'appointments' => $appointments,
            'upcoming' => $upcoming,
            'doctors' => $appointments->pluck('doctor.name')->filter()->unique()->values(),
            'has_thera_account' => $hasTheraAccount,
        ];
    }
}
