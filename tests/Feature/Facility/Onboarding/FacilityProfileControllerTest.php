<?php

namespace Tests\Feature\Facility\Onboarding;

use App\Models\Facility;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_facility_user_can_view_only_their_own_profile_form(): void
    {
        $facilityUser = FacilityUser::factory()
            ->for(Facility::factory()->profileIncomplete())
            ->create();
        $otherFacility = Facility::factory()->create(['name' => 'مركز منافس']);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.onboarding.profile.edit'))
            ->assertOk()
            ->assertSee($facilityUser->facility->name)
            ->assertSeeText('الخطوة 1 من 3')
            ->assertSee('موقع المركز')
            ->assertSee('حفظ مسودة')
            ->assertSee(asset('css/thera-select2.css'), false)
            ->assertSee(asset('js/thera-select2.js'), false)
            ->assertSee(asset('js/facility-ajax.js'), false)
            ->assertSee('data-facility-ajax', false)
            ->assertDontSee($otherFacility->name);
    }

    public function test_facility_user_can_complete_their_facility_profile_without_changing_another_facility(): void
    {
        $facilityUser = FacilityUser::factory()
            ->for(Facility::factory()->profileIncomplete())
            ->create();
        $otherFacility = Facility::factory()->create(['name' => 'مركز آخر']);

        $response = $this->actingAs($facilityUser, 'facility')
            ->put(route('facility.onboarding.profile.update'), [
                'intent' => 'continue',
                'name' => 'مركز الشفاء الطبي',
                'type' => 'medical_center',
                'phone' => '+962 79 000 0013',
                'email' => 'INFO@SHIFA.EXAMPLE',
                'city' => 'عمّان',
                'area' => 'الشميساني',
                'address' => 'شارع الملكة نور، مبنى 10',
            ]);

        $response->assertRedirect(route('facility.onboarding.services.edit'));
        $facilityUser->facility->refresh();
        $otherFacility->refresh();
        $this->assertSame('مركز الشفاء الطبي', $facilityUser->facility->name);
        $this->assertSame('+962790000013', $facilityUser->facility->phone);
        $this->assertSame('info@shifa.example', $facilityUser->facility->email);
        $this->assertSame('services_required', $facilityUser->facility->verification_status);
        $this->assertNotNull($facilityUser->facility->profile_completed_at);
        $this->assertSame('مركز آخر', $otherFacility->name);
    }

    public function test_facility_user_can_save_a_partial_draft_without_completing_the_profile(): void
    {
        $facilityUser = FacilityUser::factory()
            ->for(Facility::factory()->profileIncomplete())
            ->create();

        $response = $this->actingAs($facilityUser, 'facility')
            ->put(route('facility.onboarding.profile.update'), [
                'intent' => 'draft',
                'name' => 'مسودة مركز الشفاء',
            ]);

        $response->assertRedirect(route('facility.onboarding.profile.edit'))
            ->assertSessionHas('status', 'تم حفظ مسودة بيانات المركز.');

        $facilityUser->facility->refresh();
        $this->assertSame('مسودة مركز الشفاء', $facilityUser->facility->name);
        $this->assertSame('profile_incomplete', $facilityUser->facility->verification_status);
        $this->assertNull($facilityUser->facility->profile_completed_at);
    }

    public function test_profile_update_rejects_unsupported_facility_type_and_missing_location(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->from(route('facility.onboarding.profile.edit'))
            ->put(route('facility.onboarding.profile.update'), [
                'intent' => 'continue',
                'name' => 'مركز الشفاء',
                'type' => 'pharmacy',
                'phone' => '+962790000014',
            ])->assertRedirect(route('facility.onboarding.profile.edit'))
            ->assertSessionHasErrors(['type', 'city', 'address']);
    }

    public function test_ajax_profile_completion_returns_the_next_step_without_redirecting(): void
    {
        $facilityUser = FacilityUser::factory()
            ->for(Facility::factory()->profileIncomplete())
            ->create();

        $response = $this->actingAs($facilityUser, 'facility')
            ->putJson(route('facility.onboarding.profile.update'), [
                'intent' => 'continue',
                'name' => 'مركز الشفاء الطبي',
                'type' => 'medical_center',
                'phone' => '+962790000013',
                'email' => 'info@shifa.example',
                'city' => 'عمّان',
                'area' => 'الشميساني',
                'address' => 'شارع الملكة نور، مبنى 10',
            ]);

        $response->assertOk()
            ->assertJson([
                'navigate' => true,
                'url' => route('facility.onboarding.services.edit'),
            ]);
        $this->assertSame('services_required', $facilityUser->facility->fresh()->verification_status);
    }
}
