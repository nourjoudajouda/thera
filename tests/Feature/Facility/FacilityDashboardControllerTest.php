<?php

namespace Tests\Feature\Facility;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\Facility;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityDashboardControllerTest extends TestCase
{
    use RefreshDatabase;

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
