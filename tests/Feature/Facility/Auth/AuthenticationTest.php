<?php

namespace Tests\Feature\Facility\Auth;

use App\Models\Doctor;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_the_facility_login_page(): void
    {
        $this->get(route('facility.login'))
            ->assertOk()
            ->assertSee('facility-login-form', escape: false);
    }

    public function test_guest_is_redirected_from_facility_dashboard_to_facility_login(): void
    {
        $this->get(route('facility.dashboard'))
            ->assertRedirect(route('facility.login'));
    }

    public function test_active_facility_user_can_login_with_email(): void
    {
        $facilityUser = FacilityUser::factory()->create([
            'email' => 'center@example.com',
            'password' => Hash::make('SecurePassword123!'),
        ]);

        $response = $this->post(route('facility.login.store'), [
            'identity' => 'center@example.com',
            'password' => 'SecurePassword123!',
        ]);

        $response->assertRedirect(route('facility.dashboard', absolute: false));
        $this->assertAuthenticatedAs($facilityUser, 'facility');
        $this->assertGuest('doctor');
    }

    public function test_active_facility_user_can_login_with_phone(): void
    {
        $facilityUser = FacilityUser::factory()->create([
            'phone' => '+962790000012',
            'password' => Hash::make('SecurePassword123!'),
        ]);

        $this->post(route('facility.login.store'), [
            'identity' => '+962790000012',
            'password' => 'SecurePassword123!',
        ])->assertRedirect(route('facility.dashboard', absolute: false));

        $this->assertAuthenticatedAs($facilityUser, 'facility');
    }

    public function test_inactive_facility_user_cannot_login(): void
    {
        FacilityUser::factory()->create([
            'email' => 'inactive@example.com',
            'status' => 'suspended',
            'password' => Hash::make('SecurePassword123!'),
        ]);

        $this->from(route('facility.login'))->post(route('facility.login.store'), [
            'identity' => 'inactive@example.com',
            'password' => 'SecurePassword123!',
        ])->assertRedirect(route('facility.login'))
            ->assertSessionHasErrors('identity');

        $this->assertGuest('facility');
    }

    public function test_doctor_guard_cannot_open_facility_dashboard(): void
    {
        $doctor = Doctor::factory()->create();

        $this->actingAs($doctor, 'doctor')
            ->get(route('facility.dashboard'))
            ->assertRedirect(route('facility.login'));
    }

    public function test_facility_guard_cannot_open_doctor_dashboard(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->get(route('doctor.dashboard'))
            ->assertRedirect(route('doctor.login'));
    }

    public function test_facility_user_can_logout_from_facility_guard_only(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->post(route('facility.logout'))
            ->assertRedirect(route('facility.login'));

        $this->assertGuest('facility');
    }
}
