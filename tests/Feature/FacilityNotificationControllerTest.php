<?php

namespace Tests\Feature\Facility;

use App\Mail\FacilityTestDeliveryMail;
use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorDiagnosticOrder;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorPrescription;
use App\Models\DoctorVisit;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use App\Models\NotificationDelivery;
use App\Models\PatientNotification;
use App\Notifications\FacilityDoctorInvitationResponded;
use App\Notifications\FacilityOperationalNotification;
use App\Observers\DoctorAppointmentEventObserver;
use App\Observers\DoctorDiagnosticOrderObserver;
use App\Observers\DoctorPrescriptionObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FacilityNotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_notification_feed_translates_stored_titles_and_categories(): void
    {
        $owner = FacilityUser::factory()->create();
        $owner->notify(new FacilityOperationalNotification([
            'facility_id' => $owner->facility_id,
            'category' => 'appointments',
            'kind' => 'appointment_created',
            'title' => 'تم إنشاء موعد جديد',
            'message' => 'Patient Jordan',
        ]));

        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => 'en'])
            ->getJson(route('facility.shell.notifications'))
            ->assertOk()->assertJsonPath('items.0.title', 'New appointment created')->assertJsonPath('items.0.category_label', 'Appointments');

        $this->get(route('facility.notifications.index'))
            ->assertOk()->assertSee('New appointment created')->assertSee('Notification delivery log')->assertDontSee('تم إنشاء موعد جديد');

        $this->assertSame('تم إنشاء موعد جديد', $owner->notifications()->sole()->data['title']);
    }

    public function test_notification_center_requires_facility_authentication(): void
    {
        $this->get(route('facility.notifications.index'))->assertRedirect(route('facility.login'));
        $this->postJson(route('facility.notifications.read', 'missing'))->assertUnauthorized();
    }

    public function test_notification_center_lists_only_the_authenticated_facility_notifications_and_escapes_content(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherFacilityUser = FacilityUser::factory()->create();
        $invitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'status' => FacilityDoctorInvitation::STATUS_ACCEPTED,
            'responded_at' => now(),
        ]);
        $facilityUser->notify(new FacilityDoctorInvitationResponded($invitation));
        $facilityUser->notify(new FacilityOperationalNotification([
            'facility_id' => $facilityUser->facility_id,
            'category' => 'clinical',
            'kind' => 'prescription_approved',
            'title' => 'اعتمد الطبيب وصفة طبية',
            'message' => '<script>alert("x")</script>',
            'icon' => 'prescriptions',
            'tone' => 'green',
            'appointment_id' => 88,
        ]));
        $otherFacilityUser->notify(new FacilityOperationalNotification([
            'facility_id' => $otherFacilityUser->facility_id,
            'category' => 'appointments',
            'kind' => 'appointment_created',
            'title' => 'إشعار مركز آخر',
            'message' => 'لا يجب عرضه',
            'icon' => 'event',
            'tone' => 'blue',
        ]));

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.notifications.index'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('مركز الإشعارات')
            ->assertSee('اعتمد الطبيب وصفة طبية')
            ->assertSee('قَبِل الطبيب دعوة المركز')
            ->assertSee('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', false)
            ->assertDontSee('إشعار مركز آخر')
            ->assertViewHas('counts', fn (array $counts): bool => $counts['all'] === 2 && $counts['unread'] === 2);
    }

    public function test_filters_apply_without_leaking_other_notification_categories(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $invitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'name' => 'د. ليلى',
            'status' => FacilityDoctorInvitation::STATUS_REJECTED,
            'responded_at' => now(),
        ]);
        $facilityUser->notify(new FacilityDoctorInvitationResponded($invitation));
        $facilityUser->notify(new FacilityOperationalNotification([
            'facility_id' => $facilityUser->facility_id,
            'category' => 'clinical',
            'kind' => 'lab_order_approved',
            'title' => 'اعتمد الطبيب طلب مختبر',
            'message' => 'المريض سامر',
            'icon' => 'biotech',
            'tone' => 'purple',
        ]));

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.notifications.index', ['category' => 'clinical', 'state' => 'unread', 'search' => 'سامر']))
            ->assertOk()
            ->assertSee('اعتمد الطبيب طلب مختبر')
            ->assertDontSee('د. ليلى');
    }

    public function test_single_notification_read_is_scoped_to_the_authenticated_facility_user(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherFacilityUser = FacilityUser::factory()->create();
        $facilityUser->notify(new FacilityOperationalNotification($this->payload($facilityUser, 'موعد المركز')));
        $otherFacilityUser->notify(new FacilityOperationalNotification($this->payload($otherFacilityUser, 'موعد مركز آخر')));
        $ownNotification = $facilityUser->notifications()->firstOrFail();
        $otherNotification = $otherFacilityUser->notifications()->firstOrFail();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.notifications.read', $ownNotification->id))
            ->assertOk()
            ->assertJsonPath('unread_total', 0)
            ->assertJsonPath('refresh', true);
        $this->assertNotNull($ownNotification->fresh()->read_at);

        $this->postJson(route('facility.notifications.read', $otherNotification->id))->assertNotFound();
        $this->assertNull($otherNotification->fresh()->read_at);
    }

    public function test_notification_center_and_read_action_are_scoped_to_authorized_doctors(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $receptionist = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist']);
        $authorizedMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $unauthorizedMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $authorizedMembership->id,
            'facility_user_id' => $receptionist->id,
        ]);
        $receptionist->notify(new FacilityOperationalNotification([
            ...$this->payload($receptionist, 'إشعار طبيب مخول'),
            'doctor_facility_id' => $authorizedMembership->id,
        ]));
        $receptionist->notify(new FacilityOperationalNotification([
            ...$this->payload($receptionist, 'إشعار طبيب غير مخول'),
            'doctor_facility_id' => $unauthorizedMembership->id,
        ]));
        $unauthorizedNotification = $receptionist->notifications()
            ->where('data->doctor_facility_id', $unauthorizedMembership->id)
            ->sole();

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.notifications.index'))
            ->assertOk()
            ->assertSee('إشعار طبيب مخول')
            ->assertDontSee('إشعار طبيب غير مخول')
            ->assertViewHas('counts', fn (array $counts): bool => $counts['all'] === 1);

        $this->postJson(route('facility.notifications.read', $unauthorizedNotification->id))
            ->assertNotFound();
        $this->assertNull($unauthorizedNotification->fresh()->read_at);
    }

    public function test_delivery_log_is_scoped_to_the_facility_and_filters_channel_and_status(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherFacilityUser = FacilityUser::factory()->create();
        $notification = PatientNotification::factory()->create();
        $otherNotification = PatientNotification::factory()->create();

        NotificationDelivery::create([
            'facility_id' => $facilityUser->facility_id,
            'patient_notification_id' => $notification->id,
            'channel' => 'push',
            'provider' => 'firebase',
            'recipient_type' => 'patient_user',
            'recipient_id' => $notification->user_id,
            'status' => 'failed',
            'attempts' => 3,
            'last_error' => 'FCM delivery failed with HTTP 503',
            'attempted_at' => now(),
            'failed_at' => now(),
        ]);
        NotificationDelivery::create([
            'facility_id' => $otherFacilityUser->facility_id,
            'patient_notification_id' => $otherNotification->id,
            'channel' => 'sms',
            'provider' => 'other-provider',
            'recipient_type' => 'patient_user',
            'recipient_id' => $otherNotification->user_id,
            'status' => 'sent',
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.notifications.index', ['delivery_channel' => 'push', 'delivery_status' => 'failed']))
            ->assertOk()
            ->assertSee('سجل توصيل الإشعارات')
            ->assertSee('firebase')
            ->assertSee('FCM delivery failed with HTTP 503')
            ->assertDontSee('other-provider')
            ->assertViewHas('deliveryCounts', fn (array $counts): bool => $counts === ['all' => 1, 'sent' => 0, 'failed' => 1]);
    }

    public function test_owner_can_send_development_sms_and_mailtrap_tests_and_missing_push_device_is_logged(): void
    {
        Mail::fake();
        config()->set('patient.sms.test_mode', true);
        config()->set('patient.sms.test_recipient', '+15005550006');
        config()->set('patient.email.test_recipient', 'mailtrap-test@thera.test');
        config()->set('patient.fcm_test_device_token', null);
        $owner = FacilityUser::factory()->create(['role' => 'owner']);

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.notifications.test-deliveries.store'), ['channels' => ['sms', 'email', 'push']])
            ->assertOk()
            ->assertJsonPath('refresh', true)
            ->assertJsonPath('message', 'اكتمل اختبار القنوات: 2 ناجح، 0 فاشل، 1 متخطى.');

        Mail::assertSent(FacilityTestDeliveryMail::class, fn (FacilityTestDeliveryMail $mail): bool => $mail->hasTo('mailtrap-test@thera.test'));
        $this->assertDatabaseHas('notification_deliveries', [
            'facility_id' => $owner->facility_id,
            'channel' => 'sms',
            'provider' => 'development-log',
            'recipient_label' => '+15005550006',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('notification_deliveries', [
            'facility_id' => $owner->facility_id,
            'channel' => 'email',
            'recipient_label' => 'mailtrap-test@thera.test',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('notification_deliveries', [
            'facility_id' => $owner->facility_id,
            'channel' => 'push',
            'status' => 'skipped',
        ]);
        $this->assertSame(3, NotificationDelivery::query()->where('facility_id', $owner->facility_id)->count());
    }

    public function test_test_delivery_requires_an_administrative_role_and_at_least_one_valid_channel(): void
    {
        $receptionist = FacilityUser::factory()->create(['role' => 'receptionist']);
        $owner = FacilityUser::factory()->create(['role' => 'owner']);

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.notifications.test-deliveries.store'), ['channels' => ['sms']])
            ->assertForbidden();
        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.notifications.test-deliveries.store'), ['channels' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('channels');
        $this->assertDatabaseCount('notification_deliveries', 0);
    }

    public function test_appointment_and_clinical_observers_publish_notifications_to_active_center_users(): void
    {
        Notification::fake();
        $facilityUser = FacilityUser::factory()->create();
        $inactiveUser = FacilityUser::factory()->create(['facility_id' => $facilityUser->facility_id, 'status' => FacilityUser::STATUS_INACTIVE]);
        $doctor = Doctor::factory()->create(['name' => 'د. أحمد خليل']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facilityUser->facility_id, 'doctor_id' => $doctor->id]);
        $appointment = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'doctor_id' => $doctor->id, 'patient_name' => 'سارة محمود']);
        $event = $appointment->events()->create(['doctor_id' => $doctor->id, 'action' => 'arrived', 'after' => $appointment->auditSnapshot()]);
        app(DoctorAppointmentEventObserver::class)->created($event);

        Notification::assertSentTo($facilityUser, FacilityOperationalNotification::class, fn (FacilityOperationalNotification $notification): bool => $notification->payload['kind'] === 'appointment_arrived' && $notification->payload['patient_name'] === 'سارة محمود');
        Notification::assertNotSentTo($inactiveUser, FacilityOperationalNotification::class);

        Notification::fake();
        $visit = DoctorVisit::factory()->create(['doctor_appointment_id' => $appointment->id, 'doctor_id' => $doctor->id, 'doctor_facility_id' => $membership->id]);
        $prescription = DoctorPrescription::factory()->create(['doctor_visit_id' => $visit->id, 'doctor_id' => $doctor->id]);
        $prescription->update(['status' => 'approved', 'approved_at' => now()]);
        app(DoctorPrescriptionObserver::class)->updated($prescription);
        $order = DoctorDiagnosticOrder::factory()->create(['doctor_visit_id' => $visit->id, 'doctor_id' => $doctor->id, 'kind' => 'radiology']);
        $order->update(['status' => 'approved', 'approved_at' => now()]);
        app(DoctorDiagnosticOrderObserver::class)->updated($order);

        Notification::assertSentTo($facilityUser, FacilityOperationalNotification::class, fn (FacilityOperationalNotification $notification): bool => $notification->payload['kind'] === 'prescription_approved');
        Notification::assertSentTo($facilityUser, FacilityOperationalNotification::class, fn (FacilityOperationalNotification $notification): bool => $notification->payload['kind'] === 'radiology_order_approved');
    }

    /** @return array<string, mixed> */
    private function payload(FacilityUser $facilityUser, string $title): array
    {
        return [
            'facility_id' => $facilityUser->facility_id,
            'category' => 'appointments',
            'kind' => 'appointment_created',
            'title' => $title,
            'message' => 'تفاصيل الموعد',
            'icon' => 'event_available',
            'tone' => 'blue',
        ];
    }
}
