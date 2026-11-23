<?php

namespace App\Observers;

use App\Models\DoctorAppointmentEvent;
use App\Services\FacilityNotificationService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class DoctorAppointmentEventObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly FacilityNotificationService $notifications) {}

    public function created(DoctorAppointmentEvent $doctorAppointmentEvent): void
    {
        $this->notifications->appointmentEvent($doctorAppointmentEvent);
    }
}
