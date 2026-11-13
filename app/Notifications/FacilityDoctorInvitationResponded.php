<?php

namespace App\Notifications;

use App\Models\FacilityDoctorInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class FacilityDoctorInvitationResponded extends Notification
{
    use Queueable;

    public function __construct(public readonly FacilityDoctorInvitation $invitation) {}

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
            'facility_id' => $this->invitation->facility_id,
            'invitation_id' => $this->invitation->id,
            'doctor_name' => $this->invitation->name,
            'status' => $this->invitation->status,
            'responded_at' => $this->invitation->responded_at?->toISOString(),
        ];
    }
}
