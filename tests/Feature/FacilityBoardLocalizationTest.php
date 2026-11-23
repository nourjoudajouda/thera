<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityService;
use App\Models\FacilitySpecialty;
use App\Models\FacilityUser;
use App\Models\FacilityVerificationRequest;
use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FacilityBoardLocalizationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('boardPages')]
    public function test_board_page_renders_english_text_and_ltr(string $route, array $query, string $heading): void
    {
        $facility = Facility::factory()->create(['name' => 'North Medical Center', 'type' => 'medical_center', 'city' => 'Amman', 'phone' => '+962790000001', 'email' => 'center@example.test']);
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'name' => 'Alex Owner', 'role' => 'owner']);
        $specialty = Specialty::factory()->create(['name_ar' => 'طب الأسرة', 'name_en' => 'Family medicine']);
        FacilitySpecialty::factory()->create(['facility_id' => $facility->id, 'specialty_id' => $specialty->id]);
        FacilityService::factory()->create(['facility_id' => $facility->id, 'specialty_id' => $specialty->id, 'name' => 'Consultation', 'notes' => 'Bring reports', 'is_active' => true]);
        $doctor = Doctor::factory()->create(['name' => 'Dr Morgan']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id, 'specialty_id' => $specialty->id, 'doctor_id' => $doctor->id]);
        DoctorService::factory()->create(['doctor_facility_id' => $membership->id, 'name' => 'Consultation']);
        $appointment = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'doctor_id' => $doctor->id, 'patient_name' => 'Jordan Patient', 'service_name' => 'Consultation', 'is_test' => false]);
        $appointment->events()->create(['doctor_id' => $doctor->id, 'actor_facility_user_id' => $owner->id, 'action' => 'created', 'reason' => 'Booked at reception', 'after' => ['status' => 'confirmed']]);
        if ($route === 'facility.onboarding.verification.status') {
            FacilityVerificationRequest::factory()->submitted()->create(['facility_id' => $facility->id, 'license_issuer' => 'Health Ministry', 'profile_snapshot' => ['name' => $facility->name]]);
        }

        $response = $this->actingAs($owner, 'facility')->withSession(['facility_locale' => 'en'])->get(route($route, $query));

        $response->assertOk()->assertSee('<html lang="en" dir="ltr"', false)->assertSee($heading);
        $this->assertNoArabicInterfaceText($response->getContent());
    }

    public static function boardPages(): array
    {
        return [
            'catalog' => ['facility.services.index', [], 'Services and prices'],
            'doctor prices' => ['facility.services.index', ['view' => 'doctors'], 'Doctor prices'],
            'schedules' => ['facility.schedules.index', [], 'Schedules and booking capacity'],
            'collections' => ['facility.collections.index', [], 'Collections and balances'],
            'documents' => ['facility.documents.index', [], 'Documents and printing'],
            'notifications' => ['facility.notifications.index', [], 'Notification center'],
            'staff' => ['facility.staff.index', [], 'Staff and permissions'],
            'departments' => ['facility.operational-departments.index', [], 'Operational departments'],
            'check-in' => ['facility.check-in-code.show', [], 'Permanent center QR code'],
            'profile' => ['facility.onboarding.profile.edit', [], 'Complete medical center profile'],
            'onboarding services' => ['facility.onboarding.services.edit', [], 'Specialties and services'],
            'verification documents' => ['facility.onboarding.verification.edit', [], 'Medical center verification documents'],
            'verification status' => ['facility.onboarding.verification.status', [], 'Verification status'],
            'audit' => ['facility.audit-log.index', [], 'Activity log'],
            'appointment report' => ['facility.reports.index', ['report' => 'appointments'], 'Reports'],
            'visit report' => ['facility.reports.index', ['report' => 'visits'], 'Visits'],
            'collection report' => ['facility.reports.index', ['report' => 'collections'], 'Collections'],
            'balance report' => ['facility.reports.index', ['report' => 'balances'], 'Balances'],
        ];
    }

    public function test_auth_pages_use_the_selected_english_locale(): void
    {
        foreach (['facility.login' => 'Sign in', 'facility.register' => 'Create medical center account'] as $route => $heading) {
            $response = $this->withSession(['facility_locale' => 'en'])->get(route($route));

            $response->assertOk()->assertSee($heading);
            $this->assertNoArabicInterfaceText($response->getContent());
        }
    }

    private function assertNoArabicInterfaceText(string $html): void
    {
        $withoutScripts = preg_replace('/<(script|style)\b[^>]*>[\s\S]*?<\/\1>/i', '', $html);
        $text = html_entity_decode(strip_tags($withoutScripts), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        preg_match_all('/[\x{0600}-\x{06ff}][\x{0600}-\x{06ff}\s]*/u', $text, $matches);

        $this->assertSame([], array_values(array_unique(array_map('trim', $matches[0]))), 'Untranslated interface text');
    }
}
