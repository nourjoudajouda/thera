<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilitySpecialty;
use App\Models\FacilityUser;
use App\Models\Specialty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityScheduleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedules_page_requires_facility_authentication(): void
    {
        $this->get(route('facility.schedules.index'))
            ->assertRedirect(route('facility.login'));
    }

    public function test_schedules_page_summarizes_the_selected_day_for_the_authenticated_facility(): void
    {
        $date = CarbonImmutable::parse('2026-11-15', config('thera.schedule_timezone'));
        [$facilityUser, $specialty, $membership] = $this->scenario('د. أحمد خليل');
        $service = DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
            'name' => 'استشارة طب الأسرة',
            'duration_minutes' => 30,
            'is_active' => true,
        ]);
        DoctorSchedule::factory()->for($membership)->create([
            'daily_capacity' => 8,
            'periods' => [[
                'weekday' => $date->dayOfWeek,
                'start' => '09:00',
                'end' => '13:00',
                'breaks' => [],
                'service_ids' => [$service->id],
            ]],
        ]);
        DoctorAppointment::factory()->create([
            'doctor_id' => $membership->doctor_id,
            'doctor_facility_id' => $membership->id,
            'doctor_service_id' => $service->id,
            'starts_at' => $date->setTime(9, 0)->utc(),
            'ends_at' => $date->setTime(9, 30)->utc(),
            'status' => 'confirmed',
        ]);
        $this->scenario('د. سارة محمود', $facilityUser->facility, $specialty);
        [, , $foreignMembership] = $this->scenario('د. خارج المركز');

        $response = $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.schedules.index', ['date' => $date->toDateString()]));

        $response
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('الجداول وسعة الحجز')
            ->assertSee('د. أحمد خليل')
            ->assertSee('د. سارة محمود')
            ->assertDontSee($foreignMembership->doctor->name)
            ->assertSee('09:00 – 13:00')
            ->assertSee('استشارة طب الأسرة')
            ->assertSee('data-state="available"', false)
            ->assertSee('data-capacity="8"', false)
            ->assertSee('data-booked="1"', false)
            ->assertSee('data-remaining="7"', false);
    }

    public function test_missing_schedule_filter_returns_only_doctors_without_a_schedule(): void
    {
        [$facilityUser, $specialty, $scheduledMembership] = $this->scenario('د. بجدول');
        DoctorSchedule::factory()->for($scheduledMembership)->create();
        [, , $missingMembership] = $this->scenario('د. بدون جدول', $facilityUser->facility, $specialty);

        $response = $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.schedules.index', ['state' => 'missing']));

        $response
            ->assertOk()
            ->assertSee($missingMembership->doctor->name)
            ->assertDontSee('data-membership="'.$scheduledMembership->id.'"', false)
            ->assertSee('data-membership="'.$missingMembership->id.'"', false)
            ->assertSee('data-state="missing"', false);
    }

    public function test_specialty_filter_rejects_a_specialty_from_another_facility(): void
    {
        [$facilityUser] = $this->scenario('د. المركز');
        $foreignFacility = Facility::factory()->create();
        $foreignSpecialty = Specialty::factory()->create();
        FacilitySpecialty::factory()->create([
            'facility_id' => $foreignFacility->id,
            'specialty_id' => $foreignSpecialty->id,
        ]);

        $response = $this->actingAs($facilityUser, 'facility')
            ->from(route('facility.schedules.index'))
            ->get(route('facility.schedules.index', ['specialty_id' => $foreignSpecialty->id]));

        $response
            ->assertRedirect(route('facility.schedules.index'))
            ->assertSessionHasErrors('specialty_id');
    }

    public function test_receptionist_can_view_schedules_but_cannot_change_them(): void
    {
        [$owner, , $membership] = $this->scenario('د. للعرض');
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
        ]);

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.schedules.index'))
            ->assertOk()
            ->assertSee('عرض الجدول');

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.doctors.schedule.store', $membership), [
                'revision' => 0,
                'daily_capacity' => 5,
                'is_active' => false,
                'periods' => [],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('doctor_schedules', [
            'doctor_facility_id' => $membership->id,
        ]);
    }

    /** @return array{FacilityUser, Specialty, DoctorFacility} */
    private function scenario(
        string $doctorName,
        ?Facility $facility = null,
        ?Specialty $specialty = null,
    ): array {
        $facility ??= Facility::factory()->create([
            'is_active' => true,
            'bookings_enabled' => true,
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $specialty ??= Specialty::factory()->create(['name_ar' => 'تخصص '.$doctorName]);
        FacilitySpecialty::query()->firstOrCreate([
            'facility_id' => $facility->id,
            'specialty_id' => $specialty->id,
        ]);
        $doctor = Doctor::factory()->create([
            'name' => $doctorName,
            'verification_status' => 'verified',
        ]);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facility->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);

        return [$facilityUser, $specialty, $membership];
    }
}
