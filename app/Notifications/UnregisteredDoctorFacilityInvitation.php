<?php

namespace App\Notifications;

use App\Models\FacilityDoctorInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class UnregisteredDoctorFacilityInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public FacilityDoctorInvitation $invitation)
    {
        $this->afterCommit();
        $this->onQueue('doctor-invitations');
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

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $this->invitation->refresh();

        return $this->invitation->status === FacilityDoctorInvitation::STATUS_PENDING
            && $this->invitation->doctor_id === null;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->invitation->loadMissing(['facility:id,name', 'specialty:id,name_ar']);
        $registrationUrl = URL::temporarySignedRoute(
            'doctor.invitation-register',
            now()->addDays(14),
            ['facilityDoctorInvitation' => $this->invitation->id],
        );

        return (new MailMessage)
            ->mailer('smtp')
            ->subject('دعوة للانضمام إلى '.$this->invitation->facility->name.' عبر THERA')
            ->greeting('مرحبًا '.$this->invitation->name)
            ->line('دعاك '.$this->invitation->facility->name.' للانضمام إلى فريقه الطبي على منصة THERA.')
            ->line('التخصص: '.$this->invitation->specialty->name_ar)
            ->line('الدور داخل المركز: '.$this->invitation->role)
            ->line('أنشئ حساب الطبيب بالبريد الذي استلم الدعوة، وبعد التسجيل ستظهر الدعوة في لوحة الطبيب لتراجعها وتقبلها أو ترفضها.')
            ->action('إنشاء حساب الطبيب ومراجعة الدعوة', $registrationUrl)
            ->line('الرابط صالح لمدة 14 يومًا، ولا تُفعّل عضويتك في المركز إلا بعد قبولك للدعوة من لوحة الطبيب.')
            ->salutation('فريق THERA');
    }
}
