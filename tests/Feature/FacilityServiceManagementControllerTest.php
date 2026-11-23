<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityService;
use App\Models\FacilitySpecialty;
use App\Models\FacilityUser;
use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityServiceManagementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_services_page_requires_facility_authentication(): void
    {
        $this->get(route('facility.services.index'))->assertRedirect(route('facility.login'));
    }

    public function test_services_page_lists_only_the_authenticated_facility_catalog_and_doctor_prices(): void
    {
        [$facilityUser, $specialty, $membership] = $this->scenario();
        $catalogService = FacilityService::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'name' => 'استشارة طب الأسرة',
            'price_minor' => 20000,
        ]);
        DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_service_id' => $catalogService->id,
            'name' => $catalogService->name,
            'price_minor' => 18500,
        ]);
        $foreignService = FacilityService::factory()->create(['name' => 'خدمة مركز آخر']);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.services.index'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('الخدمات والأسعار')
            ->assertSee('استشارة طب الأسرة')
            ->assertDontSee($foreignService->name)
            ->assertSee('إضافة خدمة')
            ->assertSee('data-facility-services-filters', false);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.services.index', ['view' => 'doctors', 'doctor_facility_id' => $membership->id]))
            ->assertOk()
            ->assertSee($membership->doctor->name)
            ->assertSee('18.500 JOD')
            ->assertDontSee($foreignService->name);
    }

    public function test_receptionist_can_view_services_but_cannot_change_catalog_or_doctor_prices(): void
    {
        [$owner, $specialty, $membership] = $this->scenario();
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
        ]);
        $catalogService = FacilityService::factory()->create([
            'facility_id' => $owner->facility_id,
            'specialty_id' => $specialty->id,
        ]);
        $doctorService = DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_service_id' => $catalogService->id,
        ]);

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.services.index'))
            ->assertOk()
            ->assertSee($catalogService->name)
            ->assertDontSee('إضافة خدمة');

        $this->postJson(route('facility.onboarding.services.store'), [
            'specialty_id' => $specialty->id,
            'name' => 'خدمة غير مصرح بها',
            'price' => '20.000',
            'currency' => 'JOD',
            'duration_minutes' => 30,
            'is_active' => true,
        ])->assertForbidden();

        $this->putJson(route('facility.doctors.services.update', [$membership, $doctorService]), [
            'price' => '99.000',
            'duration_minutes' => 30,
            'is_active' => true,
        ])->assertForbidden();

        $this->assertDatabaseMissing('facility_services', ['name' => 'خدمة غير مصرح بها']);
        $this->assertSame($doctorService->price_minor, $doctorService->fresh()->price_minor);
    }

    public function test_manager_can_create_catalog_service_from_management_page_and_return_to_it(): void
    {
        [$owner, $specialty] = $this->scenario();
        $manager = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'manager',
        ]);

        $this->actingAs($manager, 'facility')
            ->postJson(route('facility.onboarding.services.store'), [
                'specialty_id' => $specialty->id,
                'name' => 'متابعة طب الأسرة',
                'price' => '15.500',
                'currency' => 'JOD',
                'duration_minutes' => 30,
                'notes' => 'إحضار الفحوصات السابقة',
                'is_active' => true,
                'return_to' => 'services',
            ])
            ->assertOk()
            ->assertJson([
                'refresh' => true,
                'url' => route('facility.services.index'),
            ]);

        $this->assertDatabaseHas('facility_services', [
            'facility_id' => $owner->facility_id,
            'specialty_id' => $specialty->id,
            'name' => 'متابعة طب الأسرة',
            'price_minor' => 15500,
            'duration_minutes' => 30,
            'is_active' => true,
        ]);
    }

    public function test_manager_can_link_catalog_service_to_doctor_with_membership_price(): void
    {
        [$owner, $specialty, $membership] = $this->scenario();
        $manager = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'manager',
        ]);
        $catalogService = FacilityService::factory()->create([
            'facility_id' => $owner->facility_id,
            'specialty_id' => $specialty->id,
            'name' => 'كشف طبي',
            'is_active' => true,
        ]);

        $this->actingAs($manager, 'facility')
            ->postJson(route('facility.doctors.services.store', $membership), [
                'facility_service_id' => $catalogService->id,
                'price' => '22.250',
                'duration_minutes' => 45,
                'instructions' => 'الحضور قبل الموعد بعشر دقائق',
                'is_active' => true,
                'return_to' => 'services',
            ])
            ->assertOk()
            ->assertJson([
                'refresh' => true,
                'url' => route('facility.services.index', ['view' => 'doctors']),
            ]);

        $this->assertDatabaseHas('doctor_services', [
            'doctor_facility_id' => $membership->id,
            'facility_service_id' => $catalogService->id,
            'price_minor' => 22250,
            'duration_minutes' => 45,
            'is_active' => true,
        ]);
    }

    /** @return array{FacilityUser, Specialty, DoctorFacility} */
    private function scenario(): array
    {
        $facility = Facility::factory()->create([
            'is_active' => true,
            'bookings_enabled' => true,
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $specialty = Specialty::factory()->create(['name_ar' => 'طب الأسرة']);
        FacilitySpecialty::factory()->create([
            'facility_id' => $facility->id,
            'specialty_id' => $specialty->id,
        ]);
        $doctor = Doctor::factory()->create([
            'name' => 'د. أحمد خليل',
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
