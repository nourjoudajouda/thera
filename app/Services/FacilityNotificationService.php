<?php

namespace App\Services;

use App\Models\DoctorAppointmentEvent;
use App\Models\DoctorDiagnosticOrder;
use App\Models\DoctorPrescription;
use App\Models\Facility;
use App\Models\FacilityUser;
use App\Notifications\FacilityOperationalNotification;
use Illuminate\Support\Facades\Notification;

class FacilityNotificationService
{
    /** @var array<string, array{category: string, title: string, icon: string, tone: string}> */
    private const APPOINTMENT_EVENTS = [
        'created' => ['category' => 'appointments', 'title' => 'تم إنشاء موعد جديد', 'icon' => 'event_available', 'tone' => 'blue'],
        'rescheduled' => ['category' => 'appointments', 'title' => 'تمت إعادة جدولة موعد', 'icon' => 'edit_calendar', 'tone' => 'amber'],
        'cancelled' => ['category' => 'appointments', 'title' => 'تم إلغاء موعد', 'icon' => 'event_busy', 'tone' => 'red'],
        'arrived' => ['category' => 'reception', 'title' => 'وصل المريض إلى المركز', 'icon' => 'how_to_reg', 'tone' => 'green'],
        'no_show' => ['category' => 'reception', 'title' => 'سُجل عدم حضور المريض', 'icon' => 'person_off', 'tone' => 'red'],
        'patient_called' => ['category' => 'reception', 'title' => 'تم استدعاء المريض', 'icon' => 'campaign', 'tone' => 'purple'],
        'visit_completed' => ['category' => 'clinical', 'title' => 'أغلق الطبيب الزيارة', 'icon' => 'clinical_notes', 'tone' => 'green'],
    ];

    public function appointmentEvent(DoctorAppointmentEvent $event): void
    {
        $definition = self::APPOINTMENT_EVENTS[$event->action] ?? null;

        if (! $definition) {
            return;
        }

        $appointment = $event->doctorAppointment()
            ->with(['doctor:id,name', 'doctorFacility.facility:id,name'])
            ->first();

        if (! $appointment?->doctorFacility?->facility) {
            return;
        }

        $title = $definition['title'];
        if ($event->action === 'created' && $appointment->source === $appointment::SOURCE_PATIENT_APP) {
            $title = 'حجز المريض موعداً جديداً';
        }

        $this->send($appointment->doctorFacility->facility, [
            'category' => $definition['category'],
            'kind' => 'appointment_'.$event->action,
            'title' => $title,
            'message' => $appointment->patient_name.' مع '.$appointment->doctor->name.' — '.$appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i'),
            'icon' => $definition['icon'],
            'tone' => $definition['tone'],
            'appointment_id' => $appointment->id,
            'doctor_facility_id' => $appointment->doctor_facility_id,
            'patient_name' => $appointment->patient_name,
            'doctor_name' => $appointment->doctor->name,
            'starts_at' => $appointment->starts_at->toISOString(),
        ]);
    }

    public function prescriptionApproved(DoctorPrescription $prescription): void
    {
        $prescription->loadMissing(['doctor:id,name', 'doctorVisit.doctorAppointment.doctorFacility.facility:id,name']);
        $appointment = $prescription->doctorVisit?->doctorAppointment;

        if (! $appointment?->doctorFacility?->facility) {
            return;
        }

        $this->send($appointment->doctorFacility->facility, [
            'category' => 'clinical',
            'kind' => 'prescription_approved',
            'title' => 'اعتمد الطبيب وصفة طبية',
            'message' => $appointment->patient_name.' — '.$prescription->doctor->name,
            'icon' => 'prescriptions',
            'tone' => 'green',
            'appointment_id' => $appointment->id,
            'doctor_facility_id' => $appointment->doctor_facility_id,
            'document_id' => $prescription->id,
            'document_type' => 'prescription',
            'patient_name' => $appointment->patient_name,
            'doctor_name' => $prescription->doctor->name,
        ]);
    }

    public function diagnosticOrderApproved(DoctorDiagnosticOrder $order): void
    {
        $order->loadMissing(['doctor:id,name', 'doctorVisit.doctorAppointment.doctorFacility.facility:id,name']);
        $appointment = $order->doctorVisit?->doctorAppointment;

        if (! $appointment?->doctorFacility?->facility) {
            return;
        }

        $isLab = $order->kind === 'lab';
        $this->send($appointment->doctorFacility->facility, [
            'category' => 'clinical',
            'kind' => $isLab ? 'lab_order_approved' : 'radiology_order_approved',
            'title' => $isLab ? 'اعتمد الطبيب طلب مختبر' : 'اعتمد الطبيب طلب أشعة',
            'message' => $appointment->patient_name.' — '.$order->doctor->name,
            'icon' => $isLab ? 'biotech' : 'radiology',
            'tone' => $isLab ? 'purple' : 'amber',
            'appointment_id' => $appointment->id,
            'doctor_facility_id' => $appointment->doctor_facility_id,
            'document_id' => $order->id,
            'document_type' => $isLab ? 'lab_order' : 'radiology_order',
            'patient_name' => $appointment->patient_name,
            'doctor_name' => $order->doctor->name,
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function send(Facility $facility, array $payload): void
    {
        $recipients = $facility->users()
            ->where('status', FacilityUser::STATUS_ACTIVE)
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new FacilityOperationalNotification([
            'facility_id' => $facility->id,
            ...$payload,
        ]));
    }
}
