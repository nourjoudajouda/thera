<?php

namespace App\Services\Facility;

use App\Models\DoctorAppointment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class FacilityReception
{
    public const WAITING_STATES = ['waiting_payment', 'ready', 'called', 'late'];

    /**
     * @param  list<int>  $membershipIds
     * @return Collection<int, DoctorAppointment>
     */
    public function appointmentsForDay(array $membershipIds, CarbonImmutable $day): Collection
    {
        return DoctorAppointment::query()
            ->whereIn('doctor_facility_id', $membershipIds)
            ->where('starts_at', '>=', $day->startOfDay()->utc())
            ->where('starts_at', '<', $day->addDay()->startOfDay()->utc())
            ->whereIn('status', ['confirmed', 'completed', 'no_show'])
            ->with([
                'doctor:id,name,account_preferences',
                'doctorFacility:id,facility_id,doctor_id,specialty_id,membership_status',
                'doctorFacility.specialty:id,name_ar,name_en',
                'doctorFacility.facility:id,name,is_active',
                'queueEntry:id,doctor_appointment_id,called_at',
                'visit:id,doctor_appointment_id,status,started_at,closed_at',
            ])
            ->withSum('payments as paid_minor', 'amount_minor')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->each(fn (DoctorAppointment $appointment) => $appointment->setAttribute('reception_state', $appointment->receptionState()));
    }

    /**
     * @param  Collection<int, DoctorAppointment>  $appointments
     * @return array{expected: int, arrived: int, waiting: int, in_visit: int, completed: int}
     */
    public function summary(Collection $appointments): array
    {
        return [
            'expected' => $appointments->count(),
            'arrived' => $appointments->whereNotNull('arrived_at')->count(),
            'waiting' => $appointments->whereIn('reception_state', self::WAITING_STATES)->count(),
            'in_visit' => $appointments->where('reception_state', 'in_visit')->count(),
            'completed' => $appointments->where('reception_state', 'completed')->count(),
        ];
    }
}
