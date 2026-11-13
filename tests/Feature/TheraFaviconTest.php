<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TheraFaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctor_workspace_uses_the_shared_thera_symbol_as_its_favicon(): void
    {
        $this->assertTheraFavicon(
            $this->get(route('doctor.login'))->assertOk(),
        );
    }

    public function test_facility_workspace_uses_the_shared_thera_symbol_as_its_favicon(): void
    {
        $this->assertTheraFavicon(
            $this->get(route('facility.login'))->assertOk(),
        );
    }

    public function test_admin_workspace_uses_the_shared_thera_symbol_as_its_favicon(): void
    {
        $admin = Admin::factory()->create();

        $this->assertTheraFavicon(
            $this->actingAs($admin, 'admin')->get(route('admin.dashboard'))->assertOk(),
        );
    }

    private function assertTheraFavicon(TestResponse $response): void
    {
        $response
            ->assertSee('rel="icon"', escape: false)
            ->assertSee('images/admin/thera-symbol.png?v=2', escape: false)
            ->assertSee('rel="apple-touch-icon"', escape: false);
    }
}
