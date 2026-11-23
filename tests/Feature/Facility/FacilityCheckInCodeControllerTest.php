<?php

namespace Tests\Feature\Facility;

use App\Models\Facility;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityCheckInCodeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_redirects_to_facility_login(): void
    {
        $this->get(route('facility.check-in-code.show'))
            ->assertRedirect(route('facility.login'));
    }

    public function test_active_facility_user_can_view_and_print_the_facility_qr_code(): void
    {
        $facility = Facility::factory()->create([
            'name' => 'مركز ثيرا الطبي',
            'city' => 'عمّان',
            'area' => 'الشميساني',
            'is_active' => true,
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.check-in-code.show'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewIs('facility.check-in-code')
            ->assertViewHas('facility', fn (Facility $viewFacility): bool => $viewFacility->is($facility))
            ->assertViewHas('svg', fn (string $svg): bool => str_contains($svg, '<svg'))
            ->assertSee('رمز QR الثابت للمركز')
            ->assertSee('مركز ثيرا الطبي')
            ->assertSee('عمّان، الشميساني')
            ->assertSee('طباعة الرمز')
            ->assertSee('class="fqr-brand"', escape: false)
            ->assertSee('images/admin/thera-wordmark.png', escape: false)
            ->assertSee('<svg', escape: false)
            ->assertSee(route('facility.reception.index'), escape: false)
            ->assertSee(route('facility.check-in-code.show'), escape: false)
            ->assertDontSee($facility->checkInCode());
    }

    public function test_each_facility_receives_its_own_static_qr_code_without_exposing_another_facility(): void
    {
        $firstFacility = Facility::factory()->create(['name' => 'مركز ثيرا الأول']);
        $secondFacility = Facility::factory()->create(['name' => 'مركز ثيرا الثاني']);
        $firstUser = FacilityUser::factory()->create(['facility_id' => $firstFacility->id]);
        $secondUser = FacilityUser::factory()->create(['facility_id' => $secondFacility->id]);

        $firstResponse = $this->actingAs($firstUser, 'facility')
            ->get(route('facility.check-in-code.show'))
            ->assertOk()
            ->assertSee('مركز ثيرا الأول')
            ->assertDontSee('مركز ثيرا الثاني');
        $secondResponse = $this->actingAs($secondUser, 'facility')
            ->get(route('facility.check-in-code.show'))
            ->assertOk()
            ->assertSee('مركز ثيرا الثاني')
            ->assertDontSee('مركز ثيرا الأول');
        $repeatedFirstResponse = $this->actingAs($firstUser, 'facility')
            ->get(route('facility.check-in-code.show'))
            ->assertOk();

        $this->assertSame($firstFacility->checkInCode(), $firstFacility->fresh()->checkInCode());
        $this->assertNotSame($firstFacility->checkInCode(), $secondFacility->checkInCode());
        $this->assertNotSame($firstResponse->viewData('svg'), $secondResponse->viewData('svg'));
        $this->assertSame($firstResponse->viewData('svg'), $repeatedFirstResponse->viewData('svg'));
    }

    public function test_facility_details_are_escaped_on_the_qr_code_page(): void
    {
        $facility = Facility::factory()->create([
            'name' => '<script>alert("facility")</script>',
            'area' => '<img src=x onerror=alert(1)>',
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.check-in-code.show'))
            ->assertOk()
            ->assertSee('&lt;script&gt;', escape: false)
            ->assertSee('&lt;img', escape: false)
            ->assertDontSee('<script>alert("facility")</script>', escape: false)
            ->assertDontSee('<img src=x onerror=alert(1)>', escape: false);
    }
}
