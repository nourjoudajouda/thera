<?php

namespace App\Services;

use App\Models\DoctorDiagnosticOrder;
use App\Models\DoctorFacility;
use App\Models\DoctorPrescription;
use App\Models\DoctorVisit;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class FacilityDocumentCatalog
{
    public const TYPES = [
        'visit_summary' => 'ملخص الزيارة',
        'prescription' => 'وصفة طبية',
        'lab_order' => 'طلب مختبر',
        'radiology_order' => 'طلب أشعة',
    ];

    /** @return EloquentCollection<int, DoctorFacility> */
    public function accessibleMemberships(FacilityUser $facilityUser): EloquentCollection
    {
        return DoctorFacility::query()
            ->where('facility_id', $facilityUser->facility_id)
            ->when(! $facilityUser->canManageAllFacilityAppointments(), fn (Builder $query): Builder => $query->whereHas(
                'staffAuthorizations',
                fn (Builder $authorizationQuery): Builder => $authorizationQuery
                    ->where('facility_user_id', $facilityUser->id)
                    ->where('is_active', true)
                    ->whereJsonContains('permissions', 'view_documents'),
            ))
            ->with(['doctor:id,name', 'specialty:id,name_ar,name_en'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function records(FacilityUser $facilityUser, array $filters): Collection
    {
        $memberships = $this->accessibleMemberships($facilityUser);
        $membershipIds = $memberships->modelKeys();

        if ($membershipIds === []) {
            return collect();
        }

        $records = collect();
        $type = $filters['type'] ?? null;

        if (! $type || $type === 'visit_summary') {
            $records->push(...$this->visits($membershipIds, $filters));
        }
        if (! $type || $type === 'prescription') {
            $records->push(...$this->prescriptions($membershipIds, $filters));
        }
        if (! $type || $type === 'lab_order') {
            $records->push(...$this->orders($membershipIds, $filters, 'lab'));
        }
        if (! $type || $type === 'radiology_order') {
            $records->push(...$this->orders($membershipIds, $filters, 'radiology'));
        }

        return $records
            ->sortByDesc(fn (array $record): string => $record['document_at']->format('YmdHis').sprintf('%010d', $record['id']))
            ->values();
    }

    /**
     * @param  list<int>  $membershipIds
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function visits(array $membershipIds, array $filters): Collection
    {
        return DoctorVisit::query()
            ->whereIn('doctor_facility_id', $membershipIds)
            ->where('status', 'completed')
            ->whereNotNull('closed_at')
            ->when(isset($filters['doctor_facility_id']), fn (Builder $query): Builder => $query->where('doctor_facility_id', (int) $filters['doctor_facility_id']))
            ->when(isset($filters['search']), fn (Builder $query): Builder => $this->filterVisitSearch($query, (string) $filters['search']))
            ->when(isset($filters['from']), fn (Builder $query): Builder => $query->where('closed_at', '>=', $this->dayStart((string) $filters['from'])))
            ->when(isset($filters['to']), fn (Builder $query): Builder => $query->where('closed_at', '<', $this->dayStart((string) $filters['to'])->addDay()))
            ->with(['doctor:id,name,professional_title', 'doctorAppointment:id,doctor_id,doctor_facility_id,patient_name,patient_phone,service_name,starts_at'])
            ->get()
            ->map(function (DoctorVisit $visit): array {
                $appointment = $visit->doctorAppointment;

                return [
                    'id' => $visit->id,
                    'type' => 'visit_summary',
                    'type_label' => __(self::TYPES['visit_summary']),
                    'reference' => 'VIS-'.$visit->id,
                    'document_at' => $visit->closed_at,
                    'patient_name' => $appointment->patient_name,
                    'patient_phone' => $appointment->patient_phone,
                    'doctor_name' => $visit->doctor->name,
                    'doctor_facility_id' => $visit->doctor_facility_id,
                    'service_name' => $appointment->service_name,
                    'appointment_id' => $appointment->id,
                    'visit_id' => $visit->id,
                    'summary' => __('ملخص زيارة مغلقة ومعتمد من الطبيب'),
                    'icon' => 'clinical_notes',
                    'tone' => 'blue',
                    'print_url' => route('facility.documents.visits.print', $visit),
                ];
            });
    }

    /**
     * @param  list<int>  $membershipIds
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function prescriptions(array $membershipIds, array $filters): Collection
    {
        return DoctorPrescription::query()
            ->where('status', 'approved')
            ->whereNotNull('approved_at')
            ->whereNotNull('issued_snapshot')
            ->whereDoesntHave('correction', fn (Builder $query): Builder => $query->whereNotNull('approved_at'))
            ->whereHas('doctorVisit', fn (Builder $query): Builder => $query->whereIn('doctor_facility_id', $membershipIds)
                ->when(isset($filters['doctor_facility_id']), fn (Builder $membershipQuery): Builder => $membershipQuery->where('doctor_facility_id', (int) $filters['doctor_facility_id'])))
            ->when(isset($filters['search']), fn (Builder $query): Builder => $this->filterDocumentSearch($query, (string) $filters['search']))
            ->when(isset($filters['from']), fn (Builder $query): Builder => $query->where('approved_at', '>=', $this->dayStart((string) $filters['from'])))
            ->when(isset($filters['to']), fn (Builder $query): Builder => $query->where('approved_at', '<', $this->dayStart((string) $filters['to'])->addDay()))
            ->with(['doctor:id,name', 'doctorVisit:id,doctor_appointment_id,doctor_facility_id', 'doctorVisit.doctorAppointment:id,doctor_id,doctor_facility_id,patient_name,patient_phone,service_name,starts_at'])
            ->get()
            ->map(function (DoctorPrescription $prescription): array {
                $appointment = $prescription->doctorVisit->doctorAppointment;
                $itemCount = count($prescription->content['items'] ?? []);

                return [
                    'id' => $prescription->id,
                    'type' => 'prescription',
                    'type_label' => __(self::TYPES['prescription']),
                    'reference' => 'RX-'.$prescription->id,
                    'document_at' => $prescription->approved_at,
                    'patient_name' => $prescription->issued_snapshot['patient_name'] ?? $appointment->patient_name,
                    'patient_phone' => $prescription->issued_snapshot['patient_phone'] ?? $appointment->patient_phone,
                    'doctor_name' => $prescription->doctor->name,
                    'doctor_facility_id' => $prescription->doctorVisit->doctor_facility_id,
                    'service_name' => $appointment->service_name,
                    'appointment_id' => $appointment->id,
                    'visit_id' => $prescription->doctor_visit_id,
                    'summary' => $itemCount.' '.($itemCount === 1 ? __('دواء موصوف') : __('أدوية وتعليمات')),
                    'icon' => 'prescriptions',
                    'tone' => 'green',
                    'print_url' => route('facility.documents.prescriptions.print', $prescription),
                ];
            });
    }

    /**
     * @param  list<int>  $membershipIds
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function orders(array $membershipIds, array $filters, string $kind): Collection
    {
        return DoctorDiagnosticOrder::query()
            ->where('kind', $kind)
            ->where('status', 'approved')
            ->whereNotNull('approved_at')
            ->whereNotNull('issued_snapshot')
            ->whereDoesntHave('correction', fn (Builder $query): Builder => $query->whereNotNull('approved_at'))
            ->whereHas('doctorVisit', fn (Builder $query): Builder => $query->whereIn('doctor_facility_id', $membershipIds)
                ->when(isset($filters['doctor_facility_id']), fn (Builder $membershipQuery): Builder => $membershipQuery->where('doctor_facility_id', (int) $filters['doctor_facility_id'])))
            ->when(isset($filters['search']), fn (Builder $query): Builder => $this->filterDocumentSearch($query, (string) $filters['search']))
            ->when(isset($filters['from']), fn (Builder $query): Builder => $query->where('approved_at', '>=', $this->dayStart((string) $filters['from'])))
            ->when(isset($filters['to']), fn (Builder $query): Builder => $query->where('approved_at', '<', $this->dayStart((string) $filters['to'])->addDay()))
            ->with(['doctor:id,name', 'doctorVisit:id,doctor_appointment_id,doctor_facility_id', 'doctorVisit.doctorAppointment:id,doctor_id,doctor_facility_id,patient_name,patient_phone,service_name,starts_at'])
            ->get()
            ->map(function (DoctorDiagnosticOrder $order): array {
                $appointment = $order->doctorVisit->doctorAppointment;
                $items = collect($order->content['items'] ?? [])->pluck('name')->filter()->join(__('، '));
                $type = $order->kind === 'lab' ? 'lab_order' : 'radiology_order';

                return [
                    'id' => $order->id,
                    'type' => $type,
                    'type_label' => __(self::TYPES[$type]),
                    'reference' => $order->reference(),
                    'document_at' => $order->approved_at,
                    'patient_name' => $order->issued_snapshot['patient_name'] ?? $appointment->patient_name,
                    'patient_phone' => $order->issued_snapshot['patient_phone'] ?? $appointment->patient_phone,
                    'doctor_name' => $order->doctor->name,
                    'doctor_facility_id' => $order->doctorVisit->doctor_facility_id,
                    'service_name' => $appointment->service_name,
                    'appointment_id' => $appointment->id,
                    'visit_id' => $order->doctor_visit_id,
                    'summary' => Str::limit($items ?: __('طلب فحوصات معتمد'), 80),
                    'icon' => $order->kind === 'lab' ? 'biotech' : 'radiology',
                    'tone' => $order->kind === 'lab' ? 'purple' : 'amber',
                    'print_url' => route('facility.documents.orders.print', $order),
                ];
            });
    }

    private function filterVisitSearch(Builder $query, string $search): Builder
    {
        return $query->where(function (Builder $searchQuery) use ($search): void {
            $searchQuery->whereHas('doctorAppointment', fn (Builder $appointmentQuery): Builder => $appointmentQuery
                ->where(fn (Builder $patientQuery): Builder => $patientQuery
                    ->where('patient_name', 'like', '%'.$search.'%')
                    ->orWhere('patient_phone', 'like', '%'.$search.'%')
                    ->when(ctype_digit($search), fn (Builder $idQuery): Builder => $idQuery->orWhereKey((int) $search))))
                ->orWhere('id', ctype_digit($search) ? (int) $search : 0);
        });
    }

    private function filterDocumentSearch(Builder $query, string $search): Builder
    {
        return $query->where(function (Builder $searchQuery) use ($search): void {
            $searchQuery
                ->where('issued_snapshot->patient_name', 'like', '%'.$search.'%')
                ->orWhere('issued_snapshot->patient_phone', 'like', '%'.$search.'%')
                ->orWhereHas('doctorVisit.doctorAppointment', fn (Builder $appointmentQuery): Builder => $appointmentQuery
                    ->where('patient_name', 'like', '%'.$search.'%')
                    ->orWhere('patient_phone', 'like', '%'.$search.'%')
                    ->when(ctype_digit($search), fn (Builder $idQuery): Builder => $idQuery->orWhereKey((int) $search)))
                ->when(ctype_digit($search), fn (Builder $idQuery): Builder => $idQuery->orWhereKey((int) $search));
        });
    }

    private function dayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('thera.schedule_timezone'))->startOfDay()->utc();
    }
}
