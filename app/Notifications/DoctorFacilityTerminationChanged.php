<?php

namespace App\Notifications;

use App\Models\DoctorFacility;
use App\Models\FacilityUser;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DoctorFacilityTerminationChanged extends Notification
{
    use Queueable;

    public function __construct(
        public readonly DoctorFacility $membership,
        public readonly string $action,
        public readonly ?FacilityUser $actor,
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

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'doctor_facility_id' => $this->membership->id,
            'facility_id' => $this->membership->facility_id,
            'facility_name' => $this->membership->facility->name,
            'action' => $this->action,
            'effective_on' => $this->membership->termination_effective_on?->toDateString(),
            'reason' => $this->membership->termination_reason,
            'actor_name' => $this->actor?->name ?? 'النظام',
        ];
    }
}
