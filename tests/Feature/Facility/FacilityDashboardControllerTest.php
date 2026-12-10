<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorSchedule;
use App\Models\DoctorScheduleException;
use App\Models\DoctorService;
use App\Models\DoctorVisit;
use App\Models\Facility;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FacilityDashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([false, 18])]
    #[TestWith([true, 0])]
    public function test_dashboard_daily_capacity_counts_active_holds_and_respects_leave(bool $leave, int $expected): void
    {
        $day = CarbonImmutable::parse('2026-11-22 08:00', config('thera.schedule_timezone'));
        $this->travelTo($day);
        $owner = FacilityUser::factory()->create();
        $owner->facility->update(['is_active' => true, 'bookings_enabled' => true]);
        $doctor = Doctor::factory()->create(['verification_status' => 'verified']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id, 'doctor_id' => $doctor->id]);
        $service = DoctorService::factory()->create(['doctor_facility_id' => $membership->id, 'is_active' => true]);
        $schedule = DoctorSchedule::factory()->create(['doctor_facility_id' => $membership->id, 'daily_capacity' => 20, 'is_active' => true, 'periods' => [['weekday' => 0, 'start' => '09:00', 'end' => '18:00', 'breaks' => [], 'service_ids' => [$service->id]]]]);
        foreach (['confirmed', 'cancelled', 'pending_payment', 'expired'] as $status) {
            DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'starts_at' => $day->addHour()->utc(), 'ends_at' => $day->addMinutes(90)->utc(), 'status' => $status])->forceFill(['hold_expires_at' => $day->addMinutes(10)->utc()])->save();
        }
        DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'starts_at' => $day->addHours(2)->utc(), 'ends_at' => $day->addMinutes(150)->utc(), 'status' => 'pending_payment'])->forceFill(['hold_expires_at' => $day->subMinute()->utc()])->save();
        if ($leave) {
            DoctorScheduleException::factory()->create(['doctor_schedule_id' => $schedule->id, 'date' => $day, 'type' => 'leave', 'periods' => []]);
        }

        $this->actingAs($owner, 'facility')->get(route('facility.dashboard'))->assertOk()
            ->assertViewHas('counts', fn (array $counts): bool => $counts['capacity'] === $expected)
            ->assertSee('class="facility-metric is-blue"', escape: false)
            ->assertSee(route('facility.appointments.index', ['date' => $day->toDateString()]), false);
        $this->travelBack();
    }

    #[TestWith(['ar', ['غادر', 'داخل الزيارة', 'متأخر', 'لم يحضر', 'ملغى']])]
    #[TestWith(['en', ['Departed', 'In visit', 'Late', 'No-show', 'Cancelled']])]
    public function test_dashboard_rows_show_operational_states_instead_of_generic_arrival_labels(string $locale, array $labels): void
    {
        $day = CarbonImmutable::parse('2026-11-22 10:00', config('thera.schedule_timezone'));
        $this->travelTo($day);
        $owner = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $expectedText = [];
        foreach (['departed', 'in_visit', 'late', 'no_show', 'cancelled'] as $index => $state) {
            $appointment = DoctorAppointment::factory()->create([
                'doctor_facility_id' => $membership->id,
                'patient_name' => 'Patient '.$state,
                'starts_at' => $day->addMinutes($index * 30)->utc(),
                'ends_at' => $day->addMinutes(($index + 1) * 30)->utc(),
                'status' => in_array($state, ['no_show', 'cancelled'], true) ? $state : 'confirmed',
                'queue_status' => in_array($state, ['departed', 'late'], true) ? $state : null,
                'arrived_at' => in_array($state, ['departed', 'in_visit'], true) ? $day->utc() : null,
            ]);
            if ($state === 'in_visit') {
                DoctorVisit::factory()->create(['doctor_appointment_id' => $appointment->id]);
            }
            array_push($expectedText, $appointment->patient_name, $labels[$index]);
        }

        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => $locale])
            ->get(route('facility.dashboard'))->assertOk()->assertSeeInOrder($expectedText);
        $this->travelBack();
    }

    #[TestWith(['ar'])]
    #[TestWith(['en'])]
    public function test_dashboard_and_reception_share_counts_and_operational_states(string $locale): void
    {
        $day = CarbonImmutable::parse('2026-11-08 10:00:00', config('thera.schedule_timezone'));
        $this->travelTo($day);
        $owner = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $membership->doctor->update(['account_preferences' => ['require_collection_before_visit' => true]]);
        $states = [];

        foreach (['waiting_payment', 'ready', 'called', 'late', 'departed', 'in_visit', 'completed', 'no_show', 'not_arrived', 'pending_payment', 'expired', 'cancelled'] as $state) {
            $appointment = DoctorAppointment::factory()->create([
                'doctor_facility_id' => $membership->id,
                'starts_at' => $day->utc(),
                'ends_at' => $day->addMinutes(30)->utc(),
                'arrived_at' => in_array($state, ['no_show', 'not_arrived', 'late'], true) ? null : $day->utc(),
                'status' => in_array($state, ['no_show', 'pending_payment', 'expired', 'cancelled'], true) ? $state : 'confirmed',
                'queue_status' => in_array($state, ['late', 'departed'], true) ? $state : null,
                'price_minor' => $state === 'waiting_payment' ? 10000 : 0,
            ]);
            if (in_array($state, ['called', 'departed'], true)) {
                $appointment->queueEntry()->create(['doctor_id' => $membership->doctor_id, 'called_at' => $day->utc()]);
            }
            if (in_array($state, ['in_visit', 'completed'], true)) {
                DoctorVisit::factory()->create([
                    'doctor_appointment_id' => $appointment->id,
                    'status' => $state === 'completed' ? 'completed' : 'draft',
                    'content' => $state === 'completed' ? ['assessment' => 'تقييم موثق'] : [],
                    'closed_at' => $state === 'completed' ? $day->utc() : null,
                ]);
                if ($state === 'completed') {
                    $appointment->update(['status' => 'completed']);
                }
            }
            if (! in_array($state, ['pending_payment', 'expired', 'cancelled'], true)) {
                $states[$appointment->id] = $state;
            }
        }
        DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'starts_at' => $day->startOfDay()->subMinute()->utc(), 'arrived_at' => $day->utc()]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'starts_at' => $day->addDay()->startOfDay()->utc(), 'arrived_at' => $day->utc()]);
        DoctorAppointment::factory()->create(['starts_at' => $day->utc(), 'arrived_at' => $day->utc()]);
        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => $locale]);

        $dashboard = $this->get(route('facility.dashboard'))->assertOk();
        $reception = $this->get(route('facility.reception.index'))->assertOk();

        $expected = ['expected' => 9, 'arrived' => 6, 'waiting' => 4, 'in_visit' => 1, 'completed' => 1];
        $this->assertSame($expected, $reception->viewData('summary'));
        foreach ($expected as $key => $count) {
            $this->assertSame($count, $dashboard->viewData('counts')[$key], $key);
        }
        $this->assertSame(12, $dashboard->viewData('counts')['appointments']);
        $this->assertEquals($states, $reception->viewData('appointments')->pluck('reception_state', 'id')->all());
        $this->travelBack();
    }

    public function test_dashboard_renders_the_authenticated_facility_context(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.dashboard'))
            ->assertOk()
            ->assertSee($facilityUser->facility->name)
            ->assertSee('ملخص اليوم')
            ->assertSee('حركة المرضى اليوم')
            ->assertSee('تنبيهات تحتاج متابعة')
            ->assertSee(route('facility.check-in-code.show'), escape: false)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_dashboard_counts_only_doctors_belonging_to_the_authenticated_facility(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherFacility = Facility::factory()->create();
        DoctorFacility::factory()->count(2)->create(['facility_id' => $facilityUser->facility_id]);
        DoctorFacility::factory()->count(3)->create(['facility_id' => $otherFacility->id]);

        $response = $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.dashboard'))
            ->assertOk();

        $response->assertViewHas('counts', function (array $counts): bool {
            return $counts['doctors'] === 2;
        });
    }

    public function test_dashboard_summary_uses_only_today_appointments_for_the_authenticated_facility(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 08:00:00', config('thera.schedule_timezone')));
        $facilityUser = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create(['facility_id' => $facilityUser->facility_id]);
        $otherMembership = DoctorFacility::factory()->create();
        $startsAt = CarbonImmutable::parse('2026-11-08 10:00:00', config('thera.schedule_timezone'))->utc();
        DoctorAppointment::factory()->create([
            'doctor_facility_id' => $membership->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(30),
            'status' => 'confirmed',
        ]);
        DoctorAppointment::factory()->create([
            'doctor_facility_id' => $membership->id,
            'starts_at' => $startsAt->addHour(),
            'ends_at' => $startsAt->addMinutes(90),
            'status' => 'cancelled',
        ]);
        DoctorAppointment::factory()->create([
            'doctor_facility_id' => $otherMembership->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes(30),
            'status' => 'confirmed',
        ]);

        $response = $this->actingAs($facilityUser, 'facility')->get(route('facility.dashboard'));

        $response->assertOk()->assertViewHas('counts', function (array $counts): bool {
            return $counts['appointments'] === 2
                && $counts['expected'] === 1
                && $counts['completed'] === 0
                && $counts['doctors'] === 1
                && $counts['doctors_total'] === 1;
        });
    }

    public function test_employee_dashboard_is_scoped_to_doctors_with_view_appointment_authorization(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-08 08:00:00', config('thera.schedule_timezone')));
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
        ]);
        $authorizedMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $unauthorizedMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $authorizedMembership->id,
            'facility_user_id' => $receptionist->id,
            'permissions' => ['view_appointments'],
        ]);
        $startsAt = CarbonImmutable::parse('2026-11-08 10:00:00', config('thera.schedule_timezone'))->utc();
        DoctorAppointment::factory()->create(['doctor_facility_id' => $authorizedMembership->id, 'starts_at' => $startsAt, 'ends_at' => $startsAt->addMinutes(30), 'arrived_at' => $startsAt]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $unauthorizedMembership->id, 'starts_at' => $startsAt, 'ends_at' => $startsAt->addMinutes(30), 'arrived_at' => $startsAt]);

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.dashboard'))
            ->assertOk()
            ->assertViewHas('counts', fn (array $counts): bool => $counts['appointments'] === 1
                && $counts['doctors_total'] === 1
                && $counts['waiting'] === 1);
    }

    public function test_dashboard_escapes_facility_name(): void
    {
        $facilityUser = FacilityUser::factory()
            ->for(Facility::factory()->state(['name' => '<script>alert("xss")</script>']))
            ->create();

        $response = $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.dashboard'))
            ->assertOk();

        $response->assertSee('&lt;script&gt;', escape: false)
            ->assertDontSee('<script>alert("xss")</script>', escape: false);
    }

    public function test_facility_workspace_links_do_not_point_to_doctor_or_admin_panels(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $response = $this->actingAs($facilityUser, 'facility')->get(route('facility.dashboard'))->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());

        foreach ($dom->getElementsByTagName('a') as $link) {
            $this->assertIsNotDoctorOrAdminWorkspaceUrl($link->getAttribute('href'));
        }

        foreach ($dom->getElementsByTagName('form') as $form) {
            $this->assertIsNotDoctorOrAdminWorkspaceUrl($form->getAttribute('action'));
        }
    }

    private function assertIsNotDoctorOrAdminWorkspaceUrl(string $url): void
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '';

        $this->assertFalse($path === '/doctor' || str_starts_with($path, '/doctor/'));
        $this->assertFalse($path === '/admin' || str_starts_with($path, '/admin/'));
    }
}
