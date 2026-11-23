<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorPatient;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityUser;
use App\Notifications\FacilityAppointmentChanged;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class FacilityAppointmentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_appointments_page_requires_facility_authentication(): void
    {
        $this->get(route('facility.appointments.index'))->assertRedirect(route('facility.login'));
    }

    public function test_owner_sees_only_appointments_for_their_facility(): void
    {
        [$facilityUser, $membership, $service, $day] = $this->appointmentScenario();
        $appointment = $this->createAppointment($membership, $service, $day, 'مريض المركز');
        $otherMembership = DoctorFacility::factory()->create();
        $otherService = DoctorService::factory()->create(['doctor_facility_id' => $otherMembership->id, 'is_active' => true]);
        $this->createAppointment($otherMembership, $otherService, $day, 'مريض مركز آخر');

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.appointments.index', ['date' => $day->toDateString()]))
            ->assertOk()
            ->assertSee('إعادة جدولة المواعيد')
            ->assertSee('مريض المركز')
            ->assertDontSee('مريض مركز آخر')
            ->assertSee('data-facility-appointment-filters', escape: false)
            ->assertSee('data-thera-patient-picker-url', escape: false)
            ->assertSee('data-appointment-new-patient-fields', escape: false)
            ->assertSee('data-appointment-new-patient-fields hidden disabled', escape: false)
            ->assertSee('name="patient_mode" value="thera"', escape: false)
            ->assertSee('data-appointment-patient-mode-choice="thera"', escape: false)
            ->assertSee('data-appointment-patient-mode-choice="new_thera"', escape: false)
            ->assertSee('مريض موجود في ثيرا')
            ->assertSee('المريض غير موجود في ثيرا')
            ->assertDontSee('مريض جديد — إدخال البيانات أدناه')
            ->assertSee('data-appointment-filters-reset', escape: false)
            ->assertDontSee('>تطبيق<', escape: false)
            ->assertSee(route('facility.appointments.update', $appointment), escape: false)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_appointments_page_renders_english_content_and_ltr_direction(): void
    {
        [$facilityUser, $membership, $service, $day] = $this->appointmentScenario();
        $this->createAppointment($membership, $service, $day, 'English Patient');

        $this->actingAs($facilityUser, 'facility')
            ->withSession(['facility_locale' => 'en'])
            ->get(route('facility.appointments.index', ['date' => $day->toDateString()]))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', escape: false)
            ->assertSee('Reschedule appointments')
            ->assertSee('Patient / booking number')
            ->assertSee('Patient already in THERA')
            ->assertSee('window.facilityAppointmentTranslations', escape: false)
            ->assertDontSee('إعادة جدولة المواعيد')
            ->assertDontSee('مريض موجود في ثيرا');
    }

    public function test_appointments_validation_messages_follow_the_english_facility_locale(): void
    {
        [$facilityUser] = $this->appointmentScenario();

        $this->actingAs($facilityUser, 'facility')
            ->withSession(['facility_locale' => 'en'])
            ->postJson(route('facility.appointments.store'), [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.doctor_service_id.0', 'This field is required.')
            ->assertJsonPath('errors.patient_name.0', 'This field is required.');
    }

    public function test_availability_preview_follows_the_english_facility_locale(): void
    {
        [$facilityUser, , $service, $day] = $this->appointmentScenario();

        $this->actingAs($facilityUser, 'facility')
            ->withSession(['facility_locale' => 'en'])
            ->getJson(route('facility.appointments.availability', [
                'doctor_service_id' => $service->id,
                'date' => $day->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'Available')
            ->assertJsonPath('note', 'Existing appointments are deducted from times and daily capacity. Choosing a time does not reserve it; availability is checked again when saving.');
    }

    public function test_receptionist_sees_only_authorized_doctor_appointments(): void
    {
        [$owner, $membership, $service, $day] = $this->appointmentScenario();
        $receptionist = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist']);
        $visible = $this->createAppointment($membership, $service, $day, 'مريض مصرح');
        $otherMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $otherService = DoctorService::factory()->create(['doctor_facility_id' => $otherMembership->id, 'is_active' => true]);
        $this->createAppointment($otherMembership, $otherService, $day, 'مريض غير مصرح');
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $receptionist->id,
            'permissions' => ['view_appointments'],
            'is_active' => true,
        ]);

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.appointments.index', ['date' => $day->toDateString()]))
            ->assertOk()
            ->assertSee($visible->patient_name)
            ->assertDontSee('مريض غير مصرح')
            ->assertDontSee('موعد جديد');
    }

    public function test_authorized_staff_can_create_an_available_appointment_via_ajax(): void
    {
        Notification::fake();
        [$owner, $membership, $service, $day] = $this->appointmentScenario();
        $receptionist = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist']);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $receptionist->id,
            'permissions' => ['view_appointments', 'create_appointments'],
            'is_active' => true,
        ]);

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.appointments.store'), [
                'doctor_service_id' => $service->id,
                'date' => $day->toDateString(),
                'time' => '09:00',
                'patient_name' => 'سارة محمود',
                'patient_phone' => '+962790001234',
                'patient_email' => 'sara@example.test',
                'notes' => 'حجز من الاستقبال',
                'request_key' => (string) Str::uuid(),
            ])
            ->assertOk()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'أُنشئ حسابه'))
            ->assertJson(['refresh' => true]);

        $appointment = DoctorAppointment::query()->where('patient_phone', '+962790001234')->firstOrFail();
        $this->assertSame('facility', $appointment->source);
        $this->assertDatabaseHas('doctor_appointment_events', [
            'doctor_appointment_id' => $appointment->id,
            'actor_facility_user_id' => $receptionist->id,
            'action' => 'created',
        ]);
        Notification::assertSentTo($membership->doctor, FacilityAppointmentChanged::class);
    }

    public function test_availability_excludes_an_existing_appointment_slot(): void
    {
        [$facilityUser, $membership, $service, $day] = $this->appointmentScenario();
        $this->createAppointment($membership, $service, $day, 'مريض محجوز');

        $response = $this->actingAs($facilityUser, 'facility')
            ->getJson(route('facility.appointments.availability', [
                'doctor_service_id' => $service->id,
                'date' => $day->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonFragment(['status' => 'متاح']);

        $this->assertNotContains('09:00', $response->json('slots'));
    }

    public function test_patient_lookup_reuses_only_the_selected_doctor_patient_identity(): void
    {
        [$facilityUser, $membership, $service] = $this->appointmentScenario();
        DoctorPatient::factory()->create([
            'doctor_id' => $membership->doctor_id,
            'name' => 'ليان أحمد',
            'phone' => '+962790009999',
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->getJson(route('facility.appointments.patient-lookup', [
                'doctor_service_id' => $service->id,
                'phone' => '+962790009999',
            ]))
            ->assertOk()
            ->assertJson([
                'exists' => true,
                'name' => 'ليان أحمد',
                'requires_email' => false,
            ])
            ->assertJsonMissingPath('medical_history');
    }

    public function test_facility_cannot_change_another_facility_appointment(): void
    {
        [$facilityUser] = $this->appointmentScenario();
        $otherMembership = DoctorFacility::factory()->create();
        $otherService = DoctorService::factory()->create(['doctor_facility_id' => $otherMembership->id, 'is_active' => true]);
        $appointment = DoctorAppointment::factory()->create([
            'doctor_facility_id' => $otherMembership->id,
            'doctor_id' => $otherMembership->doctor_id,
            'doctor_service_id' => $otherService->id,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.appointments.status', $appointment), [
                'action' => 'cancelled',
                'revision' => $appointment->revision,
                'reason' => 'سبب غير مهم',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('doctor_appointments', ['id' => $appointment->id, 'status' => 'confirmed']);
    }

    public function test_cancellation_requires_a_reason_and_keeps_the_appointment_history(): void
    {
        Notification::fake();
        [$facilityUser, $membership, $service, $day] = $this->appointmentScenario();
        $appointment = $this->createAppointment($membership, $service, $day, 'مريض الإلغاء');

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.appointments.status', $appointment), [
                'action' => 'cancelled',
                'revision' => $appointment->revision,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.appointments.status', $appointment), [
                'action' => 'cancelled',
                'revision' => $appointment->revision,
                'reason' => 'طلب المريض تغيير الموعد',
            ])
            ->assertOk();

        $this->assertModelExists($appointment);
        $this->assertDatabaseHas('doctor_appointments', ['id' => $appointment->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('doctor_appointment_events', [
            'doctor_appointment_id' => $appointment->id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'cancelled',
            'reason' => 'طلب المريض تغيير الموعد',
        ]);
        Notification::assertSentTo($membership->doctor, FacilityAppointmentChanged::class);
    }

    public function test_arrival_is_recorded_only_once_on_the_appointment_day(): void
    {
        Notification::fake();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-12 08:00', config('thera.schedule_timezone')));
        $day = CarbonImmutable::today(config('thera.schedule_timezone'));
        [$facilityUser, $membership, $service] = $this->appointmentScenario($day);
        $appointment = $this->createAppointment($membership, $service, $day, 'مريض الوصول');

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.appointments.status', $appointment), [
                'action' => 'arrived',
                'revision' => $appointment->revision,
            ])
            ->assertOk();

        $appointment->refresh();
        $this->assertNotNull($appointment->arrived_at);

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.appointments.status', $appointment), [
                'action' => 'arrived',
                'revision' => $appointment->revision,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('action');
    }

    /** @return array{FacilityUser, DoctorFacility, DoctorService, CarbonImmutable} */
    private function appointmentScenario(?CarbonImmutable $day = null): array
    {
        $day ??= CarbonImmutable::tomorrow(config('thera.schedule_timezone'));
        $facility = Facility::factory()->create(['is_active' => true, 'bookings_enabled' => true]);
        $facilityUser = FacilityUser::factory()->create([
            'facility_id' => $facility->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $doctor = Doctor::factory()->create(['verification_status' => 'verified']);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facility->id,
            'doctor_id' => $doctor->id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);
        $service = DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
            'name' => 'استشارة طب الأسرة',
            'duration_minutes' => 30,
            'is_active' => true,
        ]);
        DoctorSchedule::factory()->create([
            'doctor_facility_id' => $membership->id,
            'periods' => [[
                'weekday' => $day->dayOfWeek,
                'start' => '09:00',
                'end' => '12:00',
                'breaks' => [],
                'service_ids' => [$service->id],
            ]],
            'daily_capacity' => 8,
            'is_active' => true,
        ]);

        return [$facilityUser, $membership->load('doctor'), $service, $day];
    }

    private function createAppointment(
        DoctorFacility $membership,
        DoctorService $service,
        CarbonImmutable $day,
        string $patientName,
    ): DoctorAppointment {
        $start = $day->setTime(9, 0)->utc();

        return DoctorAppointment::factory()->create([
            'doctor_facility_id' => $membership->id,
            'doctor_id' => $membership->doctor_id,
            'doctor_service_id' => $service->id,
            'patient_name' => $patientName,
            'service_name' => $service->name,
            'price_minor' => $service->price_minor,
            'currency' => $service->currency,
            'duration_minutes' => $service->duration_minutes,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes($service->duration_minutes),
        ]);
    }
}
