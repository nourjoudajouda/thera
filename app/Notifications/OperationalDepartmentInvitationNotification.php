<?php

namespace App\Notifications;

use App\Models\OperationalDepartmentInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OperationalDepartmentInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public OperationalDepartmentInvitation $invitation, public string $token)
    {
        $this->afterCommit();
        $this->onQueue('department-invitations');
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $this->invitation->refresh();

        return $this->invitation->status === 'pending' && $this->invitation->expires_at->isFuture();
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $this->invitation->loadMissing('department.facility');
        $url = route('operational-department-invitations.show', ['invitation' => $this->invitation, 'token' => $this->token]);

        return (new MailMessage)->mailer('smtp')
            ->subject('دعوة لإدارة '.$this->invitation->department->name)
            ->greeting('مرحبًا '.$this->invitation->name)
            ->line('دعاك '.$this->invitation->department->facility->name.' لإدارة '.$this->invitation->department->name.' عبر THERA.')
            ->action('قبول الدعوة وتعيين كلمة المرور', $url)
            ->line('تنتهي صلاحية الدعوة خلال 72 ساعة، ولا يعرف المركز كلمة المرور التي ستختارها.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
