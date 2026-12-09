<?php

namespace Tests\Feature\Facility\Onboarding;

use App\Models\Facility;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FacilityProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_administrative_employee_cannot_update_facility_profile_by_direct_request(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $manager = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'manager',
        ]);
        $originalName = $owner->facility->name;

        $this->actingAs($manager, 'facility')
            ->putJson(route('facility.onboarding.profile.update'), [
                'intent' => 'draft',
                'name' => 'اسم غير مخول',
            ])
            ->assertForbidden();

        $this->assertSame($originalName, $owner->facility->fresh()?->name);
    }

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
                'latitude' => '31.9631580',
                'longitude' => '35.9303590',
                'location_url' => 'https://maps.google.com/?q=31.963158,35.930359',
                'responsible_name' => 'هشام العلي',
                'responsible_job_title' => 'المدير الإداري',
                'administrative_phone' => '+962 79 111 2233',
                'administrative_email' => 'ADMIN@SHIFA.EXAMPLE',
            ]);

        $response->assertRedirect(route('facility.onboarding.services.edit'));
        $facilityUser->facility->refresh();
        $otherFacility->refresh();
        $this->assertSame('مركز الشفاء الطبي', $facilityUser->facility->name);
        $this->assertSame('+962790000013', $facilityUser->facility->phone);
        $this->assertSame('info@shifa.example', $facilityUser->facility->email);
        $this->assertSame('31.9631580', $facilityUser->facility->latitude);
        $this->assertSame('+962791112233', $facilityUser->facility->administrative_phone);
        $this->assertSame('admin@shifa.example', $facilityUser->facility->administrative_email);
        $this->assertSame('services_required', $facilityUser->facility->verification_status);
        $this->assertNotNull($facilityUser->facility->profile_completed_at);
        $this->assertSame('مركز آخر', $otherFacility->name);
        $this->assertDatabaseHas('facility_administrative_events', [
            'facility_id' => $facilityUser->facility_id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'facility_profile_updated',
            'subject_type' => 'facility',
        ]);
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
                'latitude' => '31.9631580',
                'longitude' => '35.9303590',
                'responsible_name' => 'هشام العلي',
                'administrative_phone' => '+962791112233',
            ]);

        $response->assertOk()
            ->assertJson([
                'navigate' => true,
                'url' => route('facility.onboarding.services.edit'),
            ]);
        $this->assertSame('services_required', $facilityUser->facility->fresh()->verification_status);
    }

    public function test_facility_can_upload_a_safe_logo_and_replace_the_previous_file(): void
    {
        Storage::fake('public');
        $facilityUser = FacilityUser::factory()->create();
        $facilityUser->facility->update(['logo_path' => 'facility-logos/old-logo.png']);
        Storage::disk('public')->put('facility-logos/old-logo.png', 'old');

        $this->actingAs($facilityUser, 'facility')
            ->put(route('facility.onboarding.profile.update'), [
                'intent' => 'draft',
                'logo' => UploadedFile::fake()->image('center-logo.png', 500, 500),
                'photo' => UploadedFile::fake()->image('center-building.png', 1000, 600),
            ])->assertRedirect(route('facility.onboarding.profile.edit'));

        $logoPath = $facilityUser->facility->fresh()->logo_path;
        $this->assertNotNull($logoPath);
        Storage::disk('public')->assertExists($logoPath);
        $photoPath = $facilityUser->facility->fresh()->photo_path;
        $this->assertNotNull($photoPath);
        Storage::disk('public')->assertExists($photoPath);
        Storage::disk('public')->assertMissing('facility-logos/old-logo.png');
    }

    public function test_profile_rejects_executable_files_disguised_as_a_logo(): void
    {
        Storage::fake('public');
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->put(route('facility.onboarding.profile.update'), [
                'intent' => 'draft',
                'logo' => UploadedFile::fake()->createWithContent('logo.php', '<?php echo "unsafe";'),
            ])->assertSessionHasErrors('logo');

        $this->assertNull($facilityUser->facility->fresh()->logo_path);
        Storage::disk('public')->assertDirectoryEmpty('facility-logos');
    }
}
