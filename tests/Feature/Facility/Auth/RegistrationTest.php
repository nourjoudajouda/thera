<?php

namespace Tests\Feature\Facility\Auth;

use App\Models\Facility;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_the_facility_registration_page(): void
    {
        $this->get(route('facility.register'))
            ->assertOk()
            ->assertSee('facility-register-form', escape: false);
    }

    public function test_guest_can_create_a_facility_and_owner_account_atomically(): void
    {
        $response = $this->post(route('facility.register.store'), [
            'facility_name' => 'مركز ثيرا الطبي',
            'email' => 'CENTER@EXAMPLE.COM',
            'phone' => '+962 79 000 0010',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'terms' => '1',
            'role' => 'admin',
        ]);

        $facility = Facility::query()->where('name', 'مركز ثيرا الطبي')->firstOrFail();
        $facilityUser = FacilityUser::query()->where('email', 'center@example.com')->firstOrFail();

        $response->assertRedirect(route('facility.onboarding.profile.edit'));
        $this->assertAuthenticatedAs($facilityUser, 'facility');
        $this->assertSame($facility->id, $facilityUser->facility_id);
        $this->assertSame('owner', $facilityUser->role);
        $this->assertSame('+962790000010', $facilityUser->phone);
        $this->assertSame('profile_incomplete', $facility->verification_status);
        $this->assertFalse($facility->bookings_enabled);
        $this->assertNotNull($facilityUser->terms_accepted_at);
        $this->assertTrue(Hash::check('SecurePassword123!', $facilityUser->password));
    }

    public function test_registration_requires_the_complete_account_payload(): void
    {
        $this->from(route('facility.register'))
            ->post(route('facility.register.store'))
            ->assertRedirect(route('facility.register'))
            ->assertSessionHasErrors(['facility_name', 'email', 'phone', 'password', 'terms']);

        $this->assertDatabaseCount('facilities', 0);
        $this->assertDatabaseCount('facility_users', 0);
        $this->assertGuest('facility');
    }

    public function test_registration_rejects_duplicate_facility_user_identity(): void
    {
        FacilityUser::factory()->create([
            'email' => 'center@example.com',
            'phone' => '+962790000011',
        ]);

        $this->from(route('facility.register'))->post(route('facility.register.store'), [
            'facility_name' => 'مركز آخر',
            'email' => 'center@example.com',
            'phone' => '+962790000011',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'terms' => '1',
        ])->assertRedirect(route('facility.register'))
            ->assertSessionHasErrors(['email', 'phone']);

        $this->assertDatabaseCount('facilities', 1);
        $this->assertDatabaseCount('facility_users', 1);
    }
}
