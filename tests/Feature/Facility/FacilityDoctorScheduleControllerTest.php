<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorSchedule;
use App\Models\DoctorScheduleException;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityDoctorScheduleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_schedule_validation_conflicts_and_save_messages_are_localized(): void
    {
        [$owner, $membership, $service] = $this->scenario();
        $payload = ['revision' => 0, 'daily_capacity' => 8, 'is_active' => true, 'periods' => [$this->period($service)]];

        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => 'en'])
            ->postJson(route('facility.doctors.schedule.store', $membership), [...$payload, 'daily_capacity' => -1])
            ->assertUnprocessable()->assertJsonPath('errors.daily_capacity.0', 'Daily capacity must be at least zero.');

        $this->postJson(route('facility.doctors.schedule.store', $membership), [...$payload, 'periods' => [$this->period($service), $this->period($service)]])
            ->assertUnprocessable()->assertJsonPath('errors.periods.0', 'Two periods on the same day cannot overlap.');

        $this->assertDatabaseMissing('doctor_schedules', ['doctor_facility_id' => $membership->id]);

        $this->postJson(route('facility.doctors.schedule.store', $membership), $payload)
            ->assertOk()->assertJsonPath('message', 'The doctor schedule and booking capacity were saved.');

        $this->assertSame([$this->period($service)], $membership->schedule()->sole()->periods);
    }

    public function test_schedule_tab_shows_only_the_selected_membership_schedule(): void
    {
        [$facilityUser, $membership, $service] = $this->scenario();
        DoctorSchedule::factory()->for($membership)->create([
            'periods' => [$this->period($service)],
            'daily_capacity' => 8,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']))
            ->assertOk()
            ->assertSee('جدول العمل الأسبوعي')
            ->assertSee('سعة حجوزات THERA')
            ->assertSee('استثناءات الجدول')
            ->assertSee('facility-schedule-state', escape: false)
            ->assertSee($service->name);
    }

    public function test_facility_can_save_doctor_schedule_via_ajax(): void
    {
        [$facilityUser, $membership, $service] = $this->scenario();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $membership), [
                'revision' => 0,
                'daily_capacity' => 8,
                'is_active' => true,
                'periods' => [$this->period($service)],
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'تم حفظ جدول الطبيب وسعة الحجز.',
                'refresh' => true,
                'url' => route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']),
            ]);

        $schedule = $membership->schedule()->firstOrFail();
        $this->assertSame(1, $schedule->revision);
        $this->assertSame(8, $schedule->daily_capacity);
        $this->assertTrue($schedule->is_active);
        $this->assertSame([$this->period($service)], $schedule->periods);
    }

    public function test_facility_cannot_use_another_membership_service_in_schedule(): void
    {
        [$facilityUser, $membership] = $this->scenario();
        [, $otherMembership, $otherService] = $this->scenario();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $membership), [
                'revision' => 0,
                'daily_capacity' => 5,
                'is_active' => false,
                'periods' => [$this->period($otherService)],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('periods.0.service_ids');

        $this->assertDatabaseMissing('doctor_schedules', [
            'doctor_facility_id' => $membership->id,
        ]);
        $this->assertNotSame($membership->id, $otherMembership->id);
    }

    public function test_facility_cannot_manage_another_facility_doctor_schedule(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        [, $otherMembership, $otherService] = $this->scenario();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $otherMembership), [
                'revision' => 0,
                'daily_capacity' => 5,
                'is_active' => false,
                'periods' => [$this->period($otherService)],
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('doctor_schedules', [
            'doctor_facility_id' => $otherMembership->id,
        ]);
    }

    public function test_suspended_membership_schedule_can_be_prepared_but_not_activated(): void
    {
        [$facilityUser, $membership, $service] = $this->scenario();
        $membership->update(['membership_status' => DoctorFacility::STATUS_SUSPENDED]);
        $payload = [
            'revision' => 0,
            'daily_capacity' => 5,
            'periods' => [$this->period($service)],
        ];

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $membership), [
                ...$payload,
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $membership), [
                ...$payload,
                'is_active' => false,
            ])
            ->assertOk();

        $this->assertDatabaseHas('doctor_schedules', [
            'doctor_facility_id' => $membership->id,
            'is_active' => false,
        ]);
    }

    public function test_overlapping_periods_and_stale_revision_do_not_overwrite_schedule(): void
    {
        [$facilityUser, $membership, $service] = $this->scenario();
        $schedule = DoctorSchedule::factory()->for($membership)->create([
            'revision' => 2,
            'daily_capacity' => 7,
            'periods' => [$this->period($service)],
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $membership), [
                'revision' => 1,
                'daily_capacity' => 2,
                'is_active' => false,
                'periods' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('revision');

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $membership), [
                'revision' => 2,
                'daily_capacity' => 2,
                'is_active' => false,
                'periods' => [
                    $this->period($service),
                    $this->period($service, ['start' => '11:00', 'end' => '14:00', 'breaks' => []]),
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('periods');

        $this->assertSame(2, $schedule->fresh()->revision);
        $this->assertSame(7, $schedule->fresh()->daily_capacity);
    }

    public function test_schedule_conflict_with_another_center_is_rejected(): void
    {
        $doctor = Doctor::factory()->create(['verification_status' => 'verified']);
        [$facilityUser, $membership, $service] = $this->scenario($doctor);
        [, $otherMembership, $otherService] = $this->scenario($doctor);
        DoctorSchedule::factory()->for($otherMembership)->create([
            'periods' => [$this->period($otherService)],
            'is_active' => true,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $membership), [
                'revision' => 0,
                'daily_capacity' => 6,
                'is_active' => true,
                'periods' => [$this->period($service)],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('periods');

        $this->assertDatabaseMissing('doctor_schedules', [
            'doctor_facility_id' => $membership->id,
        ]);
    }

    public function test_facility_can_create_update_and_delete_schedule_exception_via_ajax(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-12 09:00:00', config('thera.schedule_timezone')));
        [$facilityUser, $membership, $service] = $this->scenario();
        $schedule = DoctorSchedule::factory()->for($membership)->create([
            'revision' => 1,
            'periods' => [$this->period($service)],
        ]);
        $specialPeriod = $this->period($service, [
            'start' => '13:00',
            'end' => '15:00',
            'breaks' => [],
        ]);
        $payload = [
            'revision' => 1,
            'date' => '2026-11-20',
            'type' => DoctorScheduleException::TYPE_SPECIAL,
            'note' => 'ساعات خاصة',
            'periods' => [$specialPeriod],
        ];

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.schedule.exceptions.store', $membership), $payload)
            ->assertOk()
            ->assertJsonPath('message', 'تمت إضافة استثناء الجدول.');

        $exception = $schedule->exceptions()->firstOrFail();
        $this->assertSame(2, $schedule->fresh()->revision);
        $this->assertSame('ساعات خاصة', $exception->note);

        $this->actingAs($facilityUser, 'facility')
            ->putJson(route('facility.doctors.schedule.exceptions.update', [$membership, $exception]), [
                'revision' => 2,
                'date' => '2026-11-20',
                'type' => 'leave',
                'note' => 'إجازة كاملة',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'تم تحديث استثناء الجدول.');

        $this->assertSame('leave', $exception->fresh()->type);
        $this->assertNull($exception->fresh()->periods);
        $this->assertSame(3, $schedule->fresh()->revision);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.doctors.schedule.exceptions.destroy', [$membership, $exception]), [
                'revision' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'تم حذف الاستثناء وإعادة تطبيق الجدول الأسبوعي.');

        $this->assertModelMissing($exception);
        $this->assertSame(4, $schedule->fresh()->revision);
    }

    /** @return array{FacilityUser, DoctorFacility, DoctorService} */
    private function scenario(?Doctor $doctor = null): array
    {
        $facility = Facility::factory()->create([
            'is_active' => true,
            'bookings_enabled' => true,
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $membership = DoctorFacility::factory()
            ->for($doctor ?? Doctor::factory()->create(['verification_status' => 'verified']))
            ->for($facility)
            ->create(['membership_status' => DoctorFacility::STATUS_ACTIVE]);
        $service = DoctorService::factory()->for($membership)->create([
            'name' => 'استشارة طب الأسرة '.fake()->unique()->numberBetween(1, 9999),
            'duration_minutes' => 30,
            'is_active' => true,
        ]);

        return [$facilityUser, $membership, $service];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function period(DoctorService $service, array $overrides = []): array
    {
        return array_replace([
            'weekday' => 4,
            'start' => '09:00',
            'end' => '12:00',
            'breaks' => [['start' => '10:00', 'end' => '10:30']],
            'service_ids' => [$service->id],
        ], $overrides);
    }
}
