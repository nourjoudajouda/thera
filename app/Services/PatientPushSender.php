<?php

namespace App\Services;

use App\Models\DoctorAppointment;
use App\Models\NotificationDelivery;
use App\Models\Patient;
use App\Models\PatientDevice;
use App\Models\PatientNotification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PatientPushSender
{
    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function accessToken(): string
    {
        $path = config('patient.fcm_service_account');
        if (! is_string($path) || ! is_file($path)) {
            throw new \RuntimeException('FCM service account is not configured.');
        }

        return Cache::remember('thera-fcm-token:'.hash('sha256', $path), 3000, function () use ($path): string {
            $account = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            $header = $this->encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
            $claims = $this->encode(json_encode(['iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => time(), 'exp' => time() + 3600], JSON_THROW_ON_ERROR));
            if (! openssl_sign($header.'.'.$claims, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException('FCM credentials could not be signed.');
            }
            $result = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $header.'.'.$claims.'.'.$this->encode($signature)]);
            if (! $result->successful() || ! is_string($result->json('access_token'))) {
                throw new \RuntimeException('FCM authentication failed.');
            }

            return $result->json('access_token');
        });
    }

    public function send(PatientNotification $notification): void
    {
        $delivery = NotificationDelivery::firstOrCreate(
            ['patient_notification_id' => $notification->id, 'channel' => 'push'],
            ['facility_id' => $this->facilityId($notification), 'provider' => 'firebase', 'recipient_type' => 'patient_user', 'recipient_id' => $notification->user_id],
        );
        $delivery->increment('attempts');
        $delivery->update(['status' => 'processing', 'attempted_at' => now(), 'last_error' => null, 'failed_at' => null]);
        $user = User::find($notification->user_id);
        if (! $user || ! Patient::accessibleTo($user)->whereKey($notification->patient_id)->exists()) {
            $notification->update(['push_state' => 'skipped']);
            $delivery->update(['status' => 'skipped', 'last_error' => 'المستلم غير متاح أو لم يعد مخولًا.']);

            return;
        }
        $project = config('patient.fcm_project');
        if (! $project || ! config('patient.fcm_service_account')) {
            $notification->update(['push_state' => 'skipped']);
            $delivery->update(['status' => 'skipped', 'last_error' => 'إعداد Firebase غير مكتمل.']);

            return;
        }
        $devices = PatientDevice::where('user_id', $user->id)->where('enabled', true)->whereIn('personal_access_token_id', $user->tokens()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->select('id'))->get();
        if ($devices->isEmpty()) {
            $notification->update(['push_state' => 'skipped']);
            $delivery->update(['status' => 'skipped', 'last_error' => 'لا يوجد جهاز نشط مسجل للمستلم.']);

            return;
        }
        $token = $this->accessToken();
        $providerMessageIds = [];
        foreach ($devices as $device) {
            $result = Http::withToken($token)->timeout(20)->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($project).'/messages:send', ['message' => ['token' => $device->token, 'notification' => ['title' => 'THERA', 'body' => $device->locale === 'en' ? 'There is an update in your THERA account.' : 'يوجد تحديث في حسابك على THERA.'], 'data' => ['notification_id' => (string) $notification->id], 'android' => ['notification' => ['channel_id' => 'thera_updates']]]]);
            if (! $result->successful()) {
                if ($result->json('error.details.0.errorCode') === 'UNREGISTERED') {
                    $device->delete();

                    continue;
                }
                throw new \RuntimeException('FCM delivery failed with HTTP '.$result->status());
            }
            if (is_string($result->json('name'))) {
                $providerMessageIds[] = $result->json('name');
            }
        }
        $notification->update(['push_state' => 'sent']);
        $delivery->update([
            'status' => 'sent',
            'provider_message_id' => $providerMessageIds[0] ?? null,
            'sent_at' => now(),
            'last_error' => null,
        ]);
    }

    public function sendTestToken(string $deviceToken): string
    {
        $project = config('patient.fcm_project');
        if (! is_string($project) || $project === '' || ! config('patient.fcm_service_account')) {
            throw new \RuntimeException('إعداد Firebase غير مكتمل.');
        }

        $result = Http::withToken($this->accessToken())
            ->connectTimeout(5)
            ->timeout(20)
            ->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($project).'/messages:send', [
                'message' => [
                    'token' => $deviceToken,
                    'notification' => ['title' => 'THERA', 'body' => 'هذا إشعار تجريبي من لوحة المركز الطبي.'],
                    'data' => ['type' => 'facility_test'],
                    'android' => ['notification' => ['channel_id' => 'thera_updates']],
                ],
            ]);
        if (! $result->successful() || ! is_string($result->json('name'))) {
            throw new \RuntimeException('فشل اختبار Firebase برمز HTTP '.$result->status().'.');
        }

        return $result->json('name');
    }

    private function facilityId(PatientNotification $notification): ?int
    {
        if ($notification->target_type !== 'appointment') {
            return null;
        }

        return DoctorAppointment::query()
            ->with('doctorFacility:id,facility_id')
            ->find($notification->target_id)
            ?->doctorFacility
            ?->facility_id;
    }
}
