<?php

namespace Tests\Feature\Facility\Onboarding;

use App\Models\Facility;
use App\Models\FacilityService;
use App\Models\FacilitySpecialty;
use App\Models\FacilityUser;
use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityServicesStepControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_facility_user_can_view_the_services_step_with_only_their_facility_data(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = Specialty::factory()->create(['name_ar' => 'طب القلب']);
        $otherSpecialty = Specialty::factory()->create(['name_ar' => 'طب الأطفال']);
        FacilitySpecialty::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
        ]);
        FacilityService::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'name' => 'تخطيط القلب',
        ]);
        FacilityService::factory()->create([
            'facility_id' => Facility::factory(),
            'specialty_id' => $otherSpecialty->id,
            'name' => 'خدمة مركز آخر',
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.onboarding.services.edit'))
            ->assertOk()
            ->assertSeeText('الخطوة 2 من 3')
            ->assertSee('طب القلب')
            ->assertSee('تخطيط القلب')
            ->assertSee('data-facility-ajax', false)
            ->assertSee('data-facility-confirm', false)
            ->assertDontSee('خدمة مركز آخر');
    }

    public function test_facility_user_can_add_a_specialty_and_service_to_their_facility(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = Specialty::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->post(route('facility.onboarding.specialties.store'), [
                'specialty_id' => $specialty->id,
            ])->assertRedirect();

        $this->actingAs($facilityUser, 'facility')
            ->post(route('facility.onboarding.services.store'), [
                'specialty_id' => $specialty->id,
                'name' => 'استشارة طبية متخصصة',
                'price' => '12.500',
                'currency' => 'JOD',
                'duration_minutes' => 30,
                'notes' => 'زيارة أولى',
                'is_active' => '1',
            ])->assertRedirect();

        $this->assertDatabaseHas('facility_specialties', [
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
        ]);
        $this->assertDatabaseHas('facility_services', [
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'name' => 'استشارة طبية متخصصة',
            'price_minor' => 12500,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('facility_administrative_events', [
            'facility_id' => $facilityUser->facility_id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'facility_specialty_added',
        ]);
        $this->assertDatabaseHas('facility_administrative_events', [
            'facility_id' => $facilityUser->facility_id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'facility_service_created',
        ]);
    }

    public function test_facility_user_cannot_add_a_service_for_an_unassigned_specialty(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = Specialty::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->from(route('facility.onboarding.services.edit'))
            ->post(route('facility.onboarding.services.store'), [
                'specialty_id' => $specialty->id,
                'name' => 'خدمة غير مسموحة',
                'price' => '10',
                'currency' => 'JOD',
                'duration_minutes' => 30,
                'is_active' => '1',
            ])->assertRedirect(route('facility.onboarding.services.edit'))
            ->assertSessionHasErrors('specialty_id');
    }

    public function test_facility_user_cannot_update_another_facility_service(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherService = FacilityService::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->put(route('facility.onboarding.services.update', $otherService), [
                'specialty_id' => $otherService->specialty_id,
                'name' => 'محاولة تعديل',
                'price' => '10',
                'currency' => 'JOD',
                'duration_minutes' => 30,
                'is_active' => '1',
            ])->assertForbidden();

        $this->assertNotSame('محاولة تعديل', $otherService->fresh()->name);
    }

    public function test_ajax_requests_manage_the_services_step_without_redirecting(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = Specialty::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.onboarding.specialties.store'), [
                'specialty_id' => $specialty->id,
            ])->assertOk()
            ->assertJson([
                'message' => 'تمت إضافة التخصص إلى المركز.',
                'refresh' => true,
            ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.onboarding.services.store'), [
                'specialty_id' => $specialty->id,
                'name' => 'استشارة قلب',
                'price' => '12.500',
                'currency' => 'JOD',
                'duration_minutes' => 30,
                'notes' => 'زيارة أولى',
                'is_active' => true,
            ])->assertOk()
            ->assertJson([
                'message' => 'تمت إضافة الخدمة الطبية.',
                'refresh' => true,
            ]);

        $service = FacilityService::query()
            ->where('facility_id', $facilityUser->facility_id)
            ->where('name', 'استشارة قلب')
            ->firstOrFail();

        $this->actingAs($facilityUser, 'facility')
            ->putJson(route('facility.onboarding.services.update', $service), [
                'specialty_id' => $specialty->id,
                'name' => 'استشارة قلب محدثة',
                'price' => '15.250',
                'currency' => 'JOD',
                'duration_minutes' => 45,
                'notes' => 'متابعة',
                'is_active' => true,
            ])->assertOk()
            ->assertJson(['message' => 'تم تحديث بيانات الخدمة.']);

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.onboarding.services.status', $service))
            ->assertOk()
            ->assertJson(['message' => 'تم إيقاف الخدمة مؤقتًا.']);

        $this->assertDatabaseHas('facility_services', [
            'id' => $service->id,
            'name' => 'استشارة قلب محدثة',
            'price_minor' => 15250,
            'duration_minutes' => 45,
            'is_active' => false,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.onboarding.services.destroy', $service))
            ->assertOk()
            ->assertJson(['message' => 'تم حذف الخدمة من مسودة المركز.']);

        $assignment = FacilitySpecialty::query()
            ->where('facility_id', $facilityUser->facility_id)
            ->where('specialty_id', $specialty->id)
            ->firstOrFail();

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.onboarding.specialties.destroy', $assignment))
            ->assertOk()
            ->assertJson(['message' => 'تم حذف التخصص من مسودة المركز.']);

        $this->assertModelMissing($service);
        $this->assertModelMissing($assignment);
    }

    public function test_ajax_specialty_deletion_returns_422_when_services_are_still_attached(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $assignment = FacilitySpecialty::factory()->create([
            'facility_id' => $facilityUser->facility_id,
        ]);
        FacilityService::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $assignment->specialty_id,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.onboarding.specialties.destroy', $assignment))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('specialty_id');

        $this->assertModelExists($assignment);
    }
}
