<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityService;
use App\Models\FacilityUser;
use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityDoctorMembershipServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_service_validation_and_link_confirmation_are_localized(): void
    {
        [$owner, $membership, $catalogService] = $this->membershipScenario();
        $payload = ['facility_service_id' => $catalogService->id, 'price' => '25', 'duration_minutes' => 30, 'is_active' => false];

        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => 'en'])
            ->postJson(route('facility.doctors.services.store', $membership), [...$payload, 'price' => ''])
            ->assertUnprocessable()->assertJsonPath('errors.price.0', 'Enter the doctor’s service price.');

        $this->postJson(route('facility.doctors.services.store', $membership), $payload)
            ->assertOk()->assertJsonPath('message', 'The service was linked to the doctor and its price saved.');

        $this->assertDatabaseHas('doctor_services', ['doctor_facility_id' => $membership->id, 'facility_service_id' => $catalogService->id, 'is_active' => false]);
    }

    public function test_facility_can_view_its_doctor_membership_with_matching_catalog_services(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = Specialty::factory()->create(['name_ar' => 'طب الأسرة']);
        $otherSpecialty = Specialty::factory()->create(['name_ar' => 'طب الأطفال']);
        $doctor = Doctor::factory()->create(['name' => 'د. أحمد الخليل']);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
        ]);
        FacilityService::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'name' => 'استشارة طب الأسرة',
        ]);
        FacilityService::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $otherSpecialty->id,
            'name' => 'خدمة أطفال غير مطابقة',
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('تفاصيل عضوية الطبيب')
            ->assertSee('الخدمات والأسعار داخل المركز')
            ->assertSee('استشارة طب الأسرة')
            ->assertDontSee('خدمة أطفال غير مطابقة')
            ->assertSee('data-facility-ajax', escape: false)
            ->assertSee('doctor-service-catalog', escape: false);
    }

    public function test_facility_cannot_view_another_facility_membership(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherMembership = DoctorFacility::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.doctors.show', $otherMembership))
            ->assertNotFound();
    }

    public function test_facility_can_link_a_matching_catalog_service_with_custom_price_via_ajax(): void
    {
        [$facilityUser, $membership, $catalogService] = $this->membershipScenario();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.services.store', $membership), [
                'facility_service_id' => $catalogService->id,
                'price' => '18.500',
                'duration_minutes' => 45,
                'instructions' => 'إحضار التقارير السابقة',
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'تم ربط الخدمة بالطبيب وحفظ سعرها.',
                'refresh' => true,
                'url' => route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']),
            ]);

        $this->assertDatabaseHas('doctor_services', [
            'doctor_facility_id' => $membership->id,
            'facility_service_id' => $catalogService->id,
            'name' => $catalogService->name,
            'price_minor' => 18500,
            'currency' => 'JOD',
            'duration_minutes' => 45,
            'instructions' => 'إحضار التقارير السابقة',
            'is_active' => true,
        ]);
    }

    public function test_facility_cannot_link_a_service_from_another_specialty_or_facility(): void
    {
        [$facilityUser, $membership] = $this->membershipScenario();
        $otherSpecialtyService = FacilityService::factory()->create([
            'facility_id' => $facilityUser->facility_id,
        ]);
        $otherFacilityService = FacilityService::factory()->create();

        $payload = [
            'price' => '10.000',
            'duration_minutes' => 30,
            'is_active' => false,
        ];

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.services.store', $membership), [
                ...$payload,
                'facility_service_id' => $otherSpecialtyService->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('facility_service_id');

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.services.store', $membership), [
                ...$payload,
                'facility_service_id' => $otherFacilityService->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('facility_service_id');

        $this->assertDatabaseCount('doctor_services', 0);
    }

    public function test_unverified_doctor_service_can_be_saved_paused_but_not_activated(): void
    {
        [$facilityUser, $membership, $catalogService] = $this->membershipScenario(doctorVerified: false);

        $payload = [
            'facility_service_id' => $catalogService->id,
            'price' => '12.000',
            'duration_minutes' => 30,
            'is_active' => true,
        ];

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.services.store', $membership), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctors.services.store', $membership), [
                ...$payload,
                'is_active' => false,
            ])
            ->assertOk();

        $this->assertDatabaseHas('doctor_services', [
            'doctor_facility_id' => $membership->id,
            'facility_service_id' => $catalogService->id,
            'is_active' => false,
        ]);
    }

    public function test_facility_can_update_its_linked_service_but_not_another_membership_service(): void
    {
        [$facilityUser, $membership, $catalogService] = $this->membershipScenario();
        $service = DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_service_id' => $catalogService->id,
            'currency' => 'JOD',
        ]);
        $otherService = DoctorService::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->putJson(route('facility.doctors.services.update', [$membership, $service]), [
                'price' => '25.250',
                'duration_minutes' => 60,
                'instructions' => 'تعليمات محدثة',
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertDatabaseHas('doctor_services', [
            'id' => $service->id,
            'price_minor' => 25250,
            'duration_minutes' => 60,
            'instructions' => 'تعليمات محدثة',
            'is_active' => true,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->putJson(route('facility.doctors.services.update', [$membership, $otherService]), [
                'price' => '1.000',
                'duration_minutes' => 10,
                'is_active' => false,
            ])
            ->assertForbidden();
    }

    public function test_facility_can_remove_unused_service_but_appointment_history_blocks_removal(): void
    {
        [$facilityUser, $membership, $catalogService] = $this->membershipScenario();
        $unusedService = DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_service_id' => $catalogService->id,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.doctors.services.destroy', [$membership, $unusedService]))
            ->assertOk();

        $this->assertModelMissing($unusedService);

        $usedService = DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
        ]);
        DoctorAppointment::factory()->create([
            'doctor_id' => $membership->doctor_id,
            'doctor_facility_id' => $membership->id,
            'doctor_service_id' => $usedService->id,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.doctors.services.destroy', [$membership, $usedService]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('service');

        $this->assertModelExists($usedService);
    }

    /** @return array{FacilityUser, DoctorFacility, FacilityService} */
    private function membershipScenario(bool $doctorVerified = true): array
    {
        $facility = Facility::factory()->create([
            'is_active' => true,
            'bookings_enabled' => true,
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $specialty = Specialty::factory()->create(['name_ar' => 'طب الأسرة']);
        $doctor = Doctor::factory()->create([
            'verification_status' => $doctorVerified ? 'verified' : 'pending',
        ]);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facility->id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);
        $catalogService = FacilityService::factory()->create([
            'facility_id' => $facility->id,
            'specialty_id' => $specialty->id,
            'currency' => 'JOD',
            'is_active' => true,
        ]);

        return [$facilityUser, $membership, $catalogService];
    }
}
