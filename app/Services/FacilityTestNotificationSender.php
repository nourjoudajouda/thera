<?php

namespace App\Services;

use App\Mail\FacilityTestDeliveryMail;
use App\Models\FacilityUser;
use App\Models\NotificationDelivery;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class FacilityTestNotificationSender
{
    public function __construct(
        private PatientSmsRecipientResolver $smsRecipientResolver,
        private PatientPushSender $pushSender,
    ) {}

    /** @param list<string> $channels
     * @return Collection<int, NotificationDelivery>
     */
    public function send(FacilityUser $facilityUser, array $channels): Collection
    {
        $eventKey = 'facility-test:'.Str::uuid();

        return collect($channels)->map(fn (string $channel): NotificationDelivery => $this->sendChannel($facilityUser, $channel, $eventKey));
    }

    private function sendChannel(FacilityUser $facilityUser, string $channel, string $eventKey): NotificationDelivery
    {
        $recipient = $this->recipient($facilityUser, $channel);
        $delivery = NotificationDelivery::create([
            'facility_id' => $facilityUser->facility_id,
            'event_key' => $eventKey,
            'channel' => $channel,
            'provider' => $this->provider($channel),
            'recipient_type' => 'development_test',
            'recipient_id' => $facilityUser->id,
            'recipient_label' => $recipient['label'],
            'status' => 'processing',
            'attempts' => 1,
            'attempted_at' => now(),
        ]);

        try {
            $providerMessageId = match ($channel) {
                'sms' => 'development-sms-'.Str::uuid(),
                'email' => $this->sendEmail($facilityUser, $recipient['address']),
                'push' => $this->sendPush($recipient['address']),
            };

            if ($providerMessageId === null) {
                $delivery->update([
                    'status' => 'skipped',
                    'last_error' => 'لم يتم ضبط جهاز Push تجريبي. أضف PATIENT_FCM_TEST_DEVICE_TOKEN لإرسال الاختبار.',
                ]);

                return $delivery->refresh();
            }

            $delivery->update([
                'status' => 'sent',
                'provider_message_id' => $providerMessageId,
                'sent_at' => now(),
            ]);
        } catch (Throwable $error) {
            $delivery->update([
                'status' => 'failed',
                'last_error' => mb_substr($error->getMessage(), 0, 1000),
                'failed_at' => now(),
            ]);
        }

        return $delivery->refresh();
    }

    /** @return array{address: string, label: string} */
    private function recipient(FacilityUser $facilityUser, string $channel): array
    {
        $address = match ($channel) {
            'sms' => $this->smsRecipientResolver->resolve($facilityUser->facility->administrative_phone ?: $facilityUser->facility->phone ?: '+15005550006'),
            'email' => (string) config('patient.email.test_recipient', 'development@thera.test'),
            'push' => (string) config('patient.fcm_test_device_token', ''),
        };

        return [
            'address' => $address,
            'label' => $channel === 'push' ? ($address === '' ? 'لا يوجد جهاز تجريبي' : 'جهاز Push تجريبي') : $address,
        ];
    }

    private function provider(string $channel): string
    {
        return match ($channel) {
            'sms' => 'development-log',
            'email' => (string) config('mail.default'),
            'push' => 'firebase',
        };
    }

    private function sendEmail(FacilityUser $facilityUser, string $recipient): string
    {
        Mail::to($recipient)->send(new FacilityTestDeliveryMail($facilityUser->facility->name, $facilityUser->name));

        return 'mailtrap-'.Str::uuid();
    }

    private function sendPush(string $deviceToken): ?string
    {
        if ($deviceToken === '') {
            return null;
        }

        return $this->pushSender->sendTestToken($deviceToken);
    }
}
