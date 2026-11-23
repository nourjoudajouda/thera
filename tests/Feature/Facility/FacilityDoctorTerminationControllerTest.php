<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityUser;
use App\Notifications\DoctorFacilityTerminationChanged;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FacilityDoctorTerminationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_summary_shows_termination_impact_without_deleting_history(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', config('thera.schedule_timezone')));
        [$owner, $membership] = $this->scenario();
        DoctorAppointment::factory()->create([
            'doctor_id' => $membership->doctor_id,
            'doctor_facility_id' => $membership->id,
            'status' => 'confirmed',
            'starts_at' => CarbonImmutable::parse('2026-11-20 10:00', config('thera.schedule_timezone'))->utc(),
            'ends_at' => CarbonImmutable::parse('2026-11-20 10:30', config('thera.schedule_timezone'))->utc(),
        ]);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => FacilityUser::factory()->create(['facility_id' => $owner->facility_id])->id,
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.doctors.show', $membership))
            ->assertOk()
            ->assertSee('إنهاء علاقة الطبيب بالمركز')
            ->assertSee('1</strong><small>مواعيد فعالة من اليوم', escape: false)
            ->assertSee(route('facility.appointments.index', ['doctor_facility_id' => $membership->id]), escape: false);
    }

    public function test_termination_is_rejected_until_effective_future_appointments_are_resolved(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', config('thera.schedule_timezone')));
        [$owner, $membership] = $this->scenario();
        DoctorAppointment::factory()->create([
            'doctor_id' => $membership->doctor_id,
            'doctor_facility_id' => $membership->id,
            'status' => 'confirmed',
            'starts_at' => CarbonImmutable::parse('2026-11-20 10:00', config('thera.schedule_timezone'))->utc(),
            'ends_at' => CarbonImmutable::parse('2026-11-20 10:30', config('thera.schedule_timezone'))->utc(),
        ]);

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.termination.store', $membership), $this->payload('2026-11-20'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('termination_effective_on');

        $this->assertDatabaseHas('doctor_facilities', [
            'id' => $membership->id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
            'termination_effective_on' => null,
            'terminated_at' => null,
        ]);
    }

    public function test_immediate_termination_revokes_staff_and_notifies_the_doctor(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', config('thera.schedule_timezone')));
        [$owner, $membership] = $this->scenario();
        $staffAuthorization = DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => FacilityUser::factory()->create(['facility_id' => $owner->facility_id])->id,
            'granted_by_id' => $owner->id,
            'is_active' => true,
        ]);
        Notification::fake([DoctorFacilityTerminationChanged::class]);

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.termination.store', $membership), $this->payload('2026-11-14'))
            ->assertOk()
            ->assertJsonPath('message', 'تم إنهاء علاقة الطبيب بالمركز وسحب الصلاحيات التشغيلية مع حفظ السجل.');

        $this->assertDatabaseHas('doctor_facilities', [
            'id' => $membership->id,
            'membership_status' => DoctorFacility::STATUS_ENDED,
            'termination_effective_on' => '2026-11-14 00:00:00',
            'termination_reason' => 'انتهاء الاتفاق التشغيلي بين الطبيب والمركز.',
            'terminated_by_id' => $owner->id,
            'is_public' => false,
        ]);
        $this->assertFalse($staffAuthorization->fresh()->is_active);
        $this->assertDatabaseHas('doctor_facility_staff_authorization_events', [
            'doctor_facility_staff_authorization_id' => $staffAuthorization->id,
            'actor_facility_user_id' => $owner->id,
            'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_REVOKED,
            'before_active' => true,
            'after_active' => false,
        ]);
        $this->assertDatabaseHas('facility_administrative_events', [
            'facility_id' => $owner->facility_id,
            'actor_facility_user_id' => $owner->id,
            'action' => 'doctor_termination_completed',
            'subject_id' => $membership->id,
            'reason' => 'انتهاء الاتفاق التشغيلي بين الطبيب والمركز.',
        ]);
        Notification::assertSentTo(
            $membership->doctor,
            DoctorFacilityTerminationChanged::class,
            fn (DoctorFacilityTerminationChanged $notification): bool => $notification->action === 'ended',
        );
    }

    public function test_future_termination_blocks_new_slots_then_the_command_finalizes_it(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', config('thera.schedule_timezone')));
        [$owner, $membership] = $this->scenario();
        $service = DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
            'is_active' => true,
            'duration_minutes' => 30,
        ]);
        DoctorSchedule::factory()->create([
            'doctor_facility_id' => $membership->id,
            'periods' => [[
                'weekday' => CarbonImmutable::parse('2026-11-20')->dayOfWeek,
                'start' => '09:00',
                'end' => '12:00',
                'breaks' => [],
                'service_ids' => [$service->id],
            ]],
            'daily_capacity' => 8,
            'is_active' => true,
        ]);
        $staffAuthorization = DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => FacilityUser::factory()->create(['facility_id' => $owner->facility_id])->id,
            'is_active' => true,
        ]);
        Notification::fake([DoctorFacilityTerminationChanged::class]);

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.termination.store', $membership), $this->payload('2026-11-20'))
            ->assertOk()
            ->assertJsonPath('message', 'تمت جدولة إنهاء علاقة الطبيب ومنع الحجوزات في تاريخ الإنهاء وما بعده.');

        $membership->refresh();
        $this->assertSame(DoctorFacility::STATUS_ACTIVE, $membership->membership_status);
        $this->assertTrue($staffAuthorization->fresh()->is_active);
        $preview = $membership->schedule->preview(CarbonImmutable::parse('2026-11-20', config('thera.schedule_timezone')), $service->fresh());
        $this->assertSame([], $preview['slots']);
        $this->assertStringContainsString('تنتهي علاقة الطبيب بالمركز', $preview['note']);

        $this->travelTo(CarbonImmutable::parse('2026-11-20 00:05', config('thera.schedule_timezone')));
        $this->artisan('thera:finalize-facility-memberships')->assertSuccessful();

        $this->assertSame(DoctorFacility::STATUS_ENDED, $membership->fresh()->membership_status);
        $this->assertFalse($staffAuthorization->fresh()->is_active);
        Notification::assertSentTo(
            $membership->doctor,
            DoctorFacilityTerminationChanged::class,
            fn (DoctorFacilityTerminationChanged $notification): bool => $notification->action === 'scheduled',
        );
        Notification::assertSentTo(
            $membership->doctor,
            DoctorFacilityTerminationChanged::class,
            fn (DoctorFacilityTerminationChanged $notification): bool => $notification->action === 'ended',
        );
    }

    public function test_other_facility_cannot_terminate_the_membership(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', config('thera.schedule_timezone')));
        $otherOwner = FacilityUser::factory()->create(['role' => 'owner']);
        [, $membership] = $this->scenario();

        $this->actingAs($otherOwner, 'facility')
            ->postJson(route('facility.doctors.termination.store', $membership), $this->payload('2026-11-14'))
            ->assertNotFound();

        $this->assertSame(DoctorFacility::STATUS_ACTIVE, $membership->fresh()->membership_status);
    }

    public function test_receptionist_cannot_terminate_a_membership(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 10:00', config('thera.schedule_timezone')));
        [$owner, $membership] = $this->scenario();
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
        ]);

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.doctors.termination.store', $membership), $this->payload('2026-11-14'))
            ->assertForbidden();

        $this->assertSame(DoctorFacility::STATUS_ACTIVE, $membership->fresh()->membership_status);
    }

    /** @return array{FacilityUser, DoctorFacility} */
    private function scenario(): array
    {
        $facility = Facility::factory()->create([
            'is_active' => true,
            'bookings_enabled' => true,
        ]);
        $owner = FacilityUser::factory()->create([
            'facility_id' => $facility->id,
            'role' => 'owner',
        ]);
        $doctor = Doctor::factory()->create(['verification_status' => 'verified']);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facility->id,
            'doctor_id' => $doctor->id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);

        return [$owner, $membership];
    }

    /** @return array<string, mixed> */
    private function payload(string $effectiveOn): array
    {
        return [
            'termination_effective_on' => $effectiveOn,
            'termination_reason' => 'انتهاء الاتفاق التشغيلي بين الطبيب والمركز.',
            'financial_reviewed' => '1',
        ];
    }
}
