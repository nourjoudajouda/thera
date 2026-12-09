<?php

namespace Tests\Feature;

use App\Jobs\SendPatientPush;
use App\Models\Admin;
use App\Models\DoctorAppointment;
use App\Models\DoctorPatient;
use App\Models\DoctorPrescription;
use App\Models\DoctorService;
use App\Models\DoctorVisit;
use App\Models\FacilityUser;
use App\Models\NotificationDelivery;
use App\Models\Patient;
use App\Models\PatientDelegation;
use App\Models\PatientDevice;
use App\Models\PatientNotification;
use App\Models\PatientReview;
use App\Services\PatientNotificationPublisher;
use App\Services\PatientPushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PatientEngagementTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    public function test_notifications_are_deduplicated_and_hidden_after_access_is_revoked(): void
    {
        $patient = Patient::factory()->bookable()->create();
        $guardian = Patient::factory()->bookable()->create();
        $grant = PatientDelegation::factory()->create(['patient_id' => $patient->id, 'user_id' => $guardian->user_id, 'status' => 'approved', 'expires_at' => now()->addDays(30)]);
        $publisher = app(PatientNotificationPublisher::class);
        $publisher->publish($patient, 'appointment_updated', 'appointment', 99, 'event-99');
        $publisher->publish($patient, 'appointment_updated', 'appointment', 99, 'event-99');
        $this->assertDatabaseCount('patient_notifications', 2);
        $this->actingAs($guardian->user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
        $id = PatientNotification::where('user_id', $guardian->user_id)->sole()->id;
        $grant->update(['status' => 'revoked']);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/notifications/'.$id.'/read')->assertNotFound();
        $this->actingAs($patient->user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_development_sms_is_redirected_to_the_safe_number_and_logged_without_external_delivery(): void
    {
        config()->set('patient.sms.test_mode', true);
        config()->set('patient.sms.test_recipient', '+15005550006');
        config()->set('patient.fcm_project', null);
        config()->set('patient.fcm_service_account', null);
        $patient = Patient::factory()->bookable()->create(['phone' => '+970599123456']);

        app(PatientNotificationPublisher::class)->publish($patient, 'appointment_updated', 'appointment', 99, 'sms-test');

        $notification = PatientNotification::sole();
        $delivery = NotificationDelivery::query()->whereBelongsTo($notification)->where('channel', 'sms')->sole();
        $this->assertSame('development-log', $delivery->provider);
        $this->assertSame('skipped', $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertStringContainsString('+15005550006', $delivery->last_error);
        $this->assertStringNotContainsString('+970599123456', $delivery->last_error);
    }

    public function test_reminders_do_not_modify_prescriptions_and_cannot_cross_patient_files(): void
    {
        $patient = Patient::factory()->bookable()->create();
        $other = Patient::factory()->bookable()->create();
        $url = '/api/v1/patients/'.$patient->public_id.'/reminders';
        $this->actingAs($patient->user, 'sanctum');
        $this->postJson($url, ['title' => 'تذكير شخصي', 'time' => '09:00', 'timezone' => 'Asia/Hebron', 'enabled' => true])->assertOk()->assertJsonPath('data.0.source', 'patient_entry');
        $foreign = DoctorPrescription::factory()->create(['status' => 'approved', 'approved_at' => now()]);
        $this->postJson($url, ['title' => 'دواء', 'time' => '10:00', 'timezone' => 'Asia/Hebron', 'enabled' => true, 'prescription_id' => $foreign->id])->assertNotFound();
        $this->actingAs($other->user, 'sanctum')->getJson($url)->assertNotFound();
        $this->assertDatabaseCount('patient_reminders', 1);
    }

    public function test_favorites_and_review_moderation_require_completed_visit(): void
    {
        Storage::fake('public');
        $patient = Patient::factory()->bookable()->create();
        $service = DoctorService::factory()->create(['is_active' => true]);
        $doctor = $service->doctorFacility->doctor;
        $doctor->update(['verification_status' => 'verified']);
        $service->doctorFacility->facility->update(['is_active' => true, 'bookings_enabled' => true]);
        $facility = $service->doctorFacility->facility;
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner']);
        $this->actingAs($facilityUser, 'facility')->put(route('facility.onboarding.profile.update'), [
            'intent' => 'draft',
            'photo' => UploadedFile::fake()->image('building.png', 1000, 600),
        ])->assertRedirect(route('facility.onboarding.profile.edit'));
        $facility->refresh();
        Storage::disk('public')->assertExists($facility->photo_path);
        $file = DoctorPatient::factory()->create(['doctor_id' => $doctor->id, 'patient_id' => $patient->id]);
        $appointment = DoctorAppointment::factory()->create(['doctor_id' => $doctor->id, 'doctor_patient_id' => $file->id, 'doctor_facility_id' => $service->doctor_facility_id, 'arrived_at' => now()]);
        $this->actingAs($patient->user, 'sanctum');
        $this->putJson('/api/v1/favorites/'.$doctor->id)->assertOk()->assertJsonCount(1, 'data');
        $url = '/api/v1/patients/'.$patient->public_id.'/appointments/'.$appointment->id.'/review';
        $this->putJson($url, ['rating' => 5, 'comment' => 'خدمة جيدة'])->assertNotFound();
        $this->putJson($url, ['target' => 'facility', 'rating' => 5])->assertNotFound();
        DoctorVisit::factory()->create(['doctor_appointment_id' => $appointment->id, 'status' => 'completed', 'closed_at' => now(), 'content' => ['assessment' => 'تقييم موثق']]);
        $appointment->update(['status' => 'completed']);
        $this->putJson($url, ['rating' => 5, 'comment' => 'خدمة جيدة'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->getJson('/api/v1/doctors')->assertJsonPath('data.0.doctor.published_reviews_count', 0);
        $review = PatientReview::sole();
        $this->actingAs(Admin::factory()->create(), 'admin')->patch(route('admin.patient-reviews.update', $review), ['status' => 'approved', 'reason' => 'محتوى مناسب للنشر'])->assertRedirect();
        $this->actingAs($patient->user, 'sanctum')->getJson('/api/v1/doctors')->assertJsonPath('data.0.doctor.published_reviews_count', 1);
        $this->putJson($url, ['rating' => 4, 'comment' => 'تقييم معدّل'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseCount('patient_reviews', 1);
        $this->assertDatabaseHas('patient_reviews', ['id' => $review->id, 'rating' => 4, 'status' => 'pending', 'reviewed_by' => null, 'review_reason' => null]);
        $this->getJson('/api/v1/doctors')->assertOk()->assertJsonPath('data.0.doctor.published_reviews_count', 0);
        $this->actingAs(Admin::factory()->create(), 'admin')->patch(route('admin.patient-reviews.update', $review), ['status' => 'rejected', 'reason' => 'اختبار رفض المحتوى المعدّل'])->assertRedirect();
        $this->actingAs($patient->user, 'sanctum')->getJson('/api/v1/doctors')->assertOk()->assertJsonPath('data.0.doctor.published_reviews_count', 0);

        $facilityReviewId = $this->putJson($url, ['target' => 'facility', 'rating' => 3, 'comment' => 'تقييم الاستقبال'])
            ->assertOk()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->getJson('/api/v1/doctors')->assertOk()
            ->assertJsonPath('data.0.facility.photo_url', $facility->photoUrl())
            ->assertJsonPath('data.0.facility.patient_rating', null)
            ->assertJsonPath('data.0.facility.published_reviews_count', 0);
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get(route('admin.patient-reviews.index', ['target' => 'facility']))->assertOk()->assertSee('تقييم الاستقبال');
        $this->patch(route('admin.facility-reviews.update', $facilityReviewId), ['status' => 'approved', 'reason' => 'مناسب للنشر'])->assertRedirect();
        $publishedFacility = $this->actingAs($patient->user, 'sanctum')->getJson('/api/v1/doctors')
            ->assertOk()
            ->assertJsonPath('data.0.facility.photo_url', $facility->photoUrl())
            ->assertJsonPath('data.0.facility.published_reviews_count', 1)
            ->assertJsonPath('data.0.doctor.published_reviews_count', 0);
        $this->assertSame(3.0, (float) $publishedFacility->json('data.0.facility.patient_rating'));
    }

    public function test_inactive_admin_cannot_read_or_moderate_patient_reviews(): void
    {
        $review = PatientReview::factory()->create();
        $admin = Admin::factory()->inactive()->create();

        $this->actingAs($admin, 'admin')->get(route('admin.patient-reviews.index'))->assertForbidden();
        $this->patch(route('admin.patient-reviews.update', $review), ['status' => 'approved', 'reason' => 'محاولة من حساب موقوف'])->assertForbidden();

        $this->assertDatabaseHas('patient_reviews', ['id' => $review->id, 'status' => 'pending', 'reviewed_by' => null, 'review_reason' => null]);
        $this->assertDatabaseCount('patient_access_events', 0);
    }

    public function test_push_sender_uses_generic_preview_and_does_not_send_after_revocation(): void
    {
        $patient = Patient::factory()->bookable()->create();
        $token = $patient->user->createToken('device');
        PatientDevice::create(['user_id' => $patient->user_id, 'personal_access_token_id' => $token->accessToken->id, 'token' => 'device-test-token', 'token_hash' => hash('sha256', 'device-test-token'), 'platform' => 'android', 'locale' => 'ar', 'enabled' => true]);
        $file = tempnam(sys_get_temp_dir(), 'thera-fcm-');
        try {
            config(['patient.fcm_project' => 'test-project', 'patient.fcm_service_account' => $file]);
            Cache::put('thera-fcm-token:'.hash('sha256', $file), 'mock-access-token', 3000);
            Http::preventStrayRequests();
            Http::fake(['https://fcm.googleapis.com/v1/projects/test-project/messages:send' => Http::response(['name' => 'sent'])]);
            $n = PatientNotification::create(['patient_id' => $patient->id, 'user_id' => $patient->user_id, 'kind' => 'medical_document', 'event_key' => 'test-message', 'target_type' => 'prescription', 'target_id' => 99]);
            app(PatientPushSender::class)->send($n);
            $this->assertSame('sent', $n->fresh()->push_state);
            $delivery = NotificationDelivery::whereBelongsTo($n)->sole();
            $this->assertSame('push', $delivery->channel);
            $this->assertSame('firebase', $delivery->provider);
            $this->assertSame('sent', $delivery->status);
            $this->assertSame(1, $delivery->attempts);
            $this->assertNotNull($delivery->sent_at);
            $this->assertSame('sent', $delivery->provider_message_id);
            Http::assertSent(fn ($request) => $request['message']['data'] === ['notification_id' => (string) $n->id] && ! str_contains(json_encode($request->data()), $patient->name));
            $patient->update(['is_active' => false]);
            app(PatientPushSender::class)->send($n);
            $this->assertSame('skipped', $n->fresh()->push_state);
            $this->assertSame('skipped', $delivery->fresh()->status);
            $this->assertSame(2, $delivery->fresh()->attempts);
            Http::assertSentCount(1);
        } finally {
            unlink($file);
        }
    }

    public function test_terminal_firebase_failure_is_recorded_without_exposing_credentials_or_device_tokens(): void
    {
        $patient = Patient::factory()->bookable()->create();
        $notification = PatientNotification::create([
            'patient_id' => $patient->id,
            'user_id' => $patient->user_id,
            'kind' => 'appointment_updated',
            'event_key' => 'failed-push',
            'target_type' => 'appointment',
            'target_id' => 77,
        ]);
        NotificationDelivery::create([
            'patient_notification_id' => $notification->id,
            'channel' => 'push',
            'provider' => 'firebase',
            'recipient_type' => 'patient_user',
            'recipient_id' => $patient->user_id,
            'status' => 'processing',
            'attempts' => 3,
        ]);

        (new SendPatientPush($notification->id))->failed(new RuntimeException('FCM delivery failed with HTTP 503'));

        $this->assertSame('failed', $notification->fresh()->push_state);
        $delivery = NotificationDelivery::whereBelongsTo($notification)->sole();
        $this->assertSame('failed', $delivery->status);
        $this->assertSame('FCM delivery failed with HTTP 503', $delivery->last_error);
        $this->assertNotNull($delivery->failed_at);
        $this->assertStringNotContainsString('private_key', $delivery->last_error);
    }
}
