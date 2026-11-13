<?php

namespace App\Notifications;

use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class FacilityAppointmentChanged extends Notification
{
    use Queueable;

    public function __construct(
        public readonly DoctorAppointment $appointment,
        public readonly FacilityUser $actor,
        public readonly string $action,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'appointment_id' => $this->appointment->id,
            'doctor_facility_id' => $this->appointment->doctor_facility_id,
            'facility_name' => $this->appointment->doctorFacility->facility->name,
            'patient_name' => $this->appointment->patient_name,
            'starts_at' => $this->appointment->starts_at->toISOString(),
            'action' => $this->action,
            'actor_name' => $this->actor->name,
        ];
    }
}
