<?php

namespace Tests\Feature\Facility;

use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityLanguageControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_language_update_requires_facility_authentication(): void
    {
        $this->postJson(route('facility.language.update'), ['locale' => 'en'])
            ->assertUnauthorized();
    }

    public function test_facility_user_can_switch_the_interface_to_english(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.language.update'), ['locale' => 'en'])
            ->assertOk()
            ->assertSessionHas('facility_locale', 'en')
            ->assertExactJson([
                'message' => 'The interface language has been changed.',
                'locale' => 'en',
                'direction' => 'ltr',
                'refresh' => true,
            ]);

        $this->get(route('facility.dashboard'))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Medical Center Management')
            ->assertSee('Daily work')
            ->assertSee('Appointments')
            ->assertSee('data-target-locale="ar"', false)
            ->assertDontSee('js/facility-translations.js', false);
    }

    public function test_facility_user_can_switch_the_interface_back_to_arabic(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->withSession(['facility_locale' => 'en'])
            ->postJson(route('facility.language.update'), ['locale' => 'ar'])
            ->assertOk()
            ->assertSessionHas('facility_locale', 'ar')
            ->assertJsonPath('direction', 'rtl')
            ->assertJsonPath('message', 'تم تغيير لغة الواجهة.');

        $this->get(route('facility.dashboard'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('إدارة المركز الطبي')
            ->assertSee('العمل اليومي')
            ->assertSee('data-target-locale="en"', false);
    }

    public function test_language_update_rejects_an_unsupported_locale(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.language.update'), ['locale' => 'fr'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('locale')
            ->assertSessionMissing('facility_locale');
    }

    public function test_invalid_session_locale_falls_back_to_arabic(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->withSession(['facility_locale' => 'invalid'])
            ->get(route('facility.dashboard'))
            ->assertOk()
            ->assertSessionHas('facility_locale', 'ar')
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('العمل اليومي');
    }
}
