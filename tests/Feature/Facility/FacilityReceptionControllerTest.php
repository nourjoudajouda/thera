<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityUser;
use App\Notifications\FacilityAppointmentChanged;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FacilityReceptionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    public function test_reception_page_requires_facility_authentication(): void
    {
        $this->get(route('facility.reception.index'))->assertRedirect(route('facility.login'));
    }

    public function test_owner_sees_only_their_facility_operational_queue_data(): void
    {
        [$owner, $membership, $service, $day] = $this->receptionScenario();
        $visible = $this->createAppointment($membership, $service, $day, 'مريض الاستقبال', 'ملاحظة سريرية خاصة');
        $visible->update(['arrived_at' => $day->setTime(8, 55)->utc()]);
        $otherMembership = DoctorFacility::factory()->create();
        $otherService = DoctorService::factory()->create(['doctor_facility_id' => $otherMembership->id, 'is_active' => true]);
        $this->createAppointment($otherMembership, $otherService, $day, 'مريض مركز آخر');

        $this->actingAs($owner, 'facility')
            ->get(route('facility.reception.index', ['date' => $day->toDateString()]))
            ->assertOk()
            ->assertSee('الاستقبال وقائمة الانتظار')
            ->assertSee('مريض الاستقبال')
            ->assertDontSee('مريض مركز آخر')
            ->assertDontSee('ملاحظة سريرية خاصة')
            ->assertSee('data-facility-reception-filters', escape: false)
            ->assertSee('data-reception-confirm', escape: false)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_receptionist_sees_only_authorized_doctor_queue(): void
    {
        [$owner, $membership, $service, $day] = $this->receptionScenario();
        $receptionist = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist', 'status' => FacilityUser::STATUS_ACTIVE]);
        $this->createAppointment($membership, $service, $day, 'مريض مصرح');
        $hiddenMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $hiddenService = DoctorService::factory()->create(['doctor_facility_id' => $hiddenMembership->id, 'is_active' => true]);
        $this->createAppointment($hiddenMembership, $hiddenService, $day, 'مريض غير مصرح');
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $receptionist->id,
            'permissions' => ['view_appointments', 'check_in_patients'],
            'is_active' => true,
        ]);

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.reception.index', ['date' => $day->toDateString()]))
            ->assertOk()
            ->assertSee('مريض مصرح')
            ->assertDontSee('مريض غير مصرح');
    }

    public function test_filters_return_only_matching_queue_state(): void
    {
        [$owner, $membership, $service, $day] = $this->receptionScenario();
        $ready = $this->createAppointment($membership, $service, $day, 'ليان الجاهزة');
        $ready->update(['arrived_at' => $day->setTime(8, 55)->utc()]);
        $this->createAppointment($membership, $service, $day, 'سارة لم تصل', 2);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.reception.index', ['date' => $day->toDateString(), 'state' => 'ready', 'search' => 'ليان']))
            ->assertOk()
            ->assertSee('ليان الجاهزة')
            ->assertDontSee('سارة لم تصل');
    }

    public function test_authorized_receptionist_can_call_a_ready_patient_once_via_ajax(): void
    {
        Notification::fake();
        [$owner, $membership, $service, $day] = $this->receptionScenario();
        $receptionist = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist', 'status' => FacilityUser::STATUS_ACTIVE]);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $receptionist->id,
            'permissions' => ['view_appointments', 'manage_waiting_queue'],
            'is_active' => true,
        ]);
        $appointment = $this->createAppointment($membership, $service, $day, 'مريض جاهز');
        $appointment->update(['arrived_at' => $day->setTime(8, 55)->utc()]);

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.reception.queue.store', $appointment), ['revision' => $appointment->revision])
            ->assertOk()
            ->assertJson([
                'message' => 'تم تسجيل استدعاء المريض وإشعار الطبيب. لم تبدأ زيارة طبية.',
                'refresh' => true,
                'url' => route('facility.reception.index', ['date' => $day->toDateString()]),
            ]);

        $this->assertDatabaseHas('doctor_queue_entries', ['doctor_appointment_id' => $appointment->id, 'doctor_id' => $membership->doctor_id]);
        $this->assertDatabaseHas('doctor_appointment_events', ['doctor_appointment_id' => $appointment->id, 'actor_facility_user_id' => $receptionist->id, 'action' => 'patient_called']);
        $this->assertSame(2, $appointment->refresh()->revision);
        Notification::assertSentTo($membership->doctor, FacilityAppointmentChanged::class);

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.reception.queue.store', $appointment), ['revision' => $appointment->revision])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('revision');

        $this->assertDatabaseCount('doctor_queue_entries', 1);
    }

    public function test_patient_cannot_be_called_before_arrival_or_without_permission(): void
    {
        [$owner, $membership, $service, $day] = $this->receptionScenario();
        $receptionist = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist', 'status' => FacilityUser::STATUS_ACTIVE]);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $receptionist->id,
            'permissions' => ['view_appointments'],
            'is_active' => true,
        ]);
        $appointment = $this->createAppointment($membership, $service, $day, 'مريض لم يصل');

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.reception.queue.store', $appointment), ['revision' => $appointment->revision])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('revision');

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.reception.queue.store', $appointment), ['revision' => $appointment->revision])
            ->assertForbidden();

        $this->assertDatabaseCount('doctor_queue_entries', 0);
    }

    /** @return array{FacilityUser, DoctorFacility, DoctorService, CarbonImmutable} */
    private function receptionScenario(): array
    {
        $now = CarbonImmutable::parse('2026-11-12 08:30', config('thera.schedule_timezone'));
        $this->travelTo($now);
        $day = CarbonImmutable::today(config('thera.schedule_timezone'));
        $facility = Facility::factory()->create(['is_active' => true, 'bookings_enabled' => true]);
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner', 'status' => FacilityUser::STATUS_ACTIVE]);
        $doctor = Doctor::factory()->create(['verification_status' => 'verified']);
        $doctor->forceFill(['account_preferences' => ['require_collection_before_visit' => false]])->save();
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

        return [$owner, $membership->load('doctor'), $service, $day];
    }

    private function createAppointment(
        DoctorFacility $membership,
        DoctorService $service,
        CarbonImmutable $day,
        string $patientName,
        int|string $notesOrSlot = 1,
    ): DoctorAppointment {
        $slot = is_int($notesOrSlot) ? $notesOrSlot : 1;
        $notes = is_string($notesOrSlot) ? $notesOrSlot : null;
        $start = $day->setTime(9, 0)->addMinutes(($slot - 1) * 30)->utc();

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
            'notes' => $notes,
        ]);
    }
}
