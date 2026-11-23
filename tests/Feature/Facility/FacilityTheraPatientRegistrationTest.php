<?php

namespace Tests\Feature\Facility;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorPatient;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityUser;
use App\Models\Patient;
use App\Models\User;
use App\Notifications\PatientAccountCreated;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class FacilityTheraPatientRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_walk_in_patient_gets_one_linked_thera_account_and_app_email_even_when_request_is_retried(): void
    {
        [$facilityUser, $membership, $service, $day] = $this->readyScenario();
        config(['patient.app_url' => 'https://app.thera.test/download']);
        Queue::fake();
        $payload = $this->payload($service, $day);
        $payload['patient_email'] = '  NOUR@EXAMPLE.TEST  ';

        $response = $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.appointments.store'), $payload)
            ->assertOk()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'أُنشئ حسابه'));
        $this->postJson(route('facility.appointments.store'), $payload)->assertOk();

        $user = User::query()->sole();
        $patient = Patient::query()->sole();
        $doctorPatient = DoctorPatient::query()->sole();
        $appointment = DoctorAppointment::query()->sole();

        $this->assertSame('nour@example.test', $user->email);
        $this->assertSame($user->id, $patient->user_id);
        $this->assertSame($patient->id, $doctorPatient->patient_id);
        $this->assertSame($membership->doctor_id, $doctorPatient->doctor_id);
        $this->assertSame($doctorPatient->id, $appointment->doctor_patient_id);
        $this->assertSame(DoctorAppointment::SOURCE_FACILITY, $appointment->source);
        $this->assertDatabaseHas('patient_directory_events', [
            'doctor_id' => $membership->doctor_id,
            'patient_id' => $patient->id,
            'doctor_appointment_id' => $appointment->id,
            'action' => 'appointment_booked',
        ]);
        Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($user, $patient, $response): bool {
            $notification = $job->notification;
            $this->assertInstanceOf(PatientAccountCreated::class, $notification);
            $this->assertTrue($job->shouldBeEncrypted);
            $this->assertTrue($job->afterCommit);
            $this->assertSame('patient-onboarding', $job->queue);
            $this->assertTrue(Hash::check($notification->initialPassword, $user->password));
            $response->assertDontSee($notification->initialPassword);
            $rendered = $notification->toMail($user)->render();
            $this->assertStringContainsString('https://app.thera.test/download', $rendered);
            $this->assertStringContainsString($patient->reference(), $rendered);
            $this->assertStringContainsString('مركز ثيرا الطبي', $rendered);

            return $job->notifiables->sole()->is($user);
        });
        Queue::assertPushed(SendQueuedNotifications::class, 1);
    }

    public function test_existing_thera_patient_selection_uses_canonical_identity_and_does_not_show_or_create_a_new_account(): void
    {
        [$facilityUser, $membership, $service, $day] = $this->readyScenario();
        $user = User::factory()->create(['email' => 'existing@example.test']);
        $theraPatient = Patient::factory()->for($user)->create([
            'name' => 'سلمى المسجلة',
            'phone' => '+962790009999',
            'is_active' => true,
        ]);
        Queue::fake();
        $payload = $this->payload($service, $day);
        $payload['patient_mode'] = 'thera';
        $payload['thera_patient_id'] = $theraPatient->public_id;
        $payload['patient_name'] = 'اسم مزور';
        $payload['patient_phone'] = '+962790000000';
        $payload['patient_email'] = 'spoofed@example.test';

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.appointments.store'), $payload)
            ->assertOk();

        $doctorPatient = DoctorPatient::query()->sole();
        $appointment = DoctorAppointment::query()->sole();
        $this->assertSame($theraPatient->id, $doctorPatient->patient_id);
        $this->assertSame($membership->doctor_id, $doctorPatient->doctor_id);
        $this->assertSame('سلمى المسجلة', $appointment->patient_name);
        $this->assertSame('+962790009999', $appointment->patient_phone);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('patients', 1);
        Queue::assertNothingPushed();
    }

    public function test_thera_patient_select_search_is_scoped_to_an_authorized_service_and_returns_no_medical_data(): void
    {
        [$facilityUser, $membership, $service] = $this->readyScenario();
        $user = User::factory()->create(['email' => 'salma@example.test']);
        $patient = Patient::factory()->for($user)->create([
            'name' => 'سلمى المسجلة',
            'phone' => '+962790009999',
            'health_information' => ['diagnosis' => 'بيانات سرية'],
        ]);

        $response = $this->actingAs($facilityUser, 'facility')
            ->getJson(route('facility.appointments.thera-patients', [
                'doctor_service_id' => $service->id,
                'q' => 'salma@example.test',
            ]))
            ->assertOk()
            ->assertJsonPath('results.0.id', $patient->public_id)
            ->assertJsonPath('results.0.text', 'سلمى المسجلة — +962790009999 — salma@example.test · '.$patient->reference())
            ->assertJsonMissingPath('results.0.health_information');

        $response->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('patient_directory_events', [
            'doctor_id' => $membership->doctor_id,
            'patient_id' => $patient->id,
            'action' => 'facility_booking_lookup',
        ]);
    }

    public function test_thera_patient_select_lists_existing_patients_before_searching(): void
    {
        [$facilityUser, $membership, $service] = $this->readyScenario();
        $firstUser = User::factory()->create(['email' => 'amal@example.test']);
        $secondUser = User::factory()->create(['email' => 'zain@example.test']);
        $firstPatient = Patient::factory()->for($firstUser)->create([
            'name' => 'أمل حسن',
            'phone' => '+962790001111',
        ]);
        $secondPatient = Patient::factory()->for($secondUser)->create([
            'name' => 'زين أحمد',
            'phone' => '+962790002222',
        ]);

        $response = $this->actingAs($facilityUser, 'facility')
            ->getJson(route('facility.appointments.thera-patients', [
                'doctor_service_id' => $service->id,
            ]))
            ->assertOk()
            ->assertJsonCount(2, 'results')
            ->assertJsonPath('results.0.id', $firstPatient->public_id)
            ->assertJsonPath('results.1.id', $secondPatient->public_id);

        $response->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('patient_directory_events', 2);
        $this->assertDatabaseHas('patient_directory_events', [
            'doctor_id' => $membership->doctor_id,
            'patient_id' => $firstPatient->id,
            'action' => 'facility_booking_lookup',
        ]);
    }

    public function test_new_patient_requires_a_valid_unique_email_and_failure_creates_nothing(): void
    {
        [$facilityUser, , $service, $day] = $this->readyScenario();
        $existingUser = User::factory()->create(['email' => 'nour@example.test']);
        $originalPassword = $existingUser->password;
        Queue::fake();

        $payload = $this->payload($service, $day);
        unset($payload['patient_email']);
        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.appointments.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('patient_email');

        $payload['patient_email'] = 'NOUR@EXAMPLE.TEST';
        $this->postJson(route('facility.appointments.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('patient_email');

        $this->assertSame($originalPassword, $existingUser->fresh()->password);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('patients', 0);
        $this->assertDatabaseCount('doctor_patients', 0);
        $this->assertDatabaseCount('doctor_appointments', 0);
        Queue::assertNothingPushed();
    }

    public function test_existing_doctor_patient_can_be_booked_without_creating_or_emailing_another_account(): void
    {
        [$facilityUser, $membership, $service, $day] = $this->readyScenario();
        $doctorPatient = DoctorPatient::factory()->create([
            'doctor_id' => $membership->doctor_id,
            'name' => 'نور أحمد',
            'phone' => '+962790001234',
        ]);
        Queue::fake();
        $payload = $this->payload($service, $day);
        unset($payload['patient_email']);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.appointments.store'), $payload)
            ->assertOk();

        $this->assertSame($doctorPatient->id, DoctorAppointment::query()->sole()->doctor_patient_id);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('patients', 0);
        $this->assertDatabaseCount('doctor_patients', 1);
        Queue::assertNothingPushed();
    }

    public function test_unavailable_time_rolls_back_account_patient_appointment_and_email(): void
    {
        [$facilityUser, , $service, $day] = $this->readyScenario();
        Queue::fake();
        $payload = $this->payload($service, $day);
        $payload['time'] = '03:00';

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.appointments.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('time');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('patients', 0);
        $this->assertDatabaseCount('doctor_patients', 0);
        $this->assertDatabaseCount('doctor_appointments', 0);
        Queue::assertNothingPushed();
    }

    /** @return array{FacilityUser, DoctorFacility, DoctorService, CarbonImmutable} */
    private function readyScenario(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $day = CarbonImmutable::tomorrow(config('thera.schedule_timezone'));
        $facility = Facility::factory()->create(['name' => 'مركز ثيرا الطبي', 'is_active' => true, 'bookings_enabled' => true]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner', 'status' => 'active']);
        $service = DoctorService::factory()->create([
            'name' => 'استشارة طب الأسرة',
            'duration_minutes' => 30,
            'is_active' => true,
        ]);
        $membership = $service->doctorFacility;
        $membership->update(['facility_id' => $facility->id, 'membership_status' => DoctorFacility::STATUS_ACTIVE]);
        $membership->doctor->update(['verification_status' => 'verified']);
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

        return [$facilityUser, $membership->fresh('doctor'), $service, $day];
    }

    /** @return array<string, mixed> */
    private function payload(DoctorService $service, CarbonImmutable $day): array
    {
        return [
            'doctor_service_id' => $service->id,
            'date' => $day->toDateString(),
            'time' => '09:00',
            'patient_mode' => 'new_thera',
            'patient_name' => 'نور أحمد',
            'patient_phone' => '+962790001234',
            'patient_email' => 'nour@example.test',
            'request_key' => (string) Str::uuid(),
        ];
    }
}
