<?php

namespace Tests\Feature\Doctor\Auth;

use App\Models\Doctor;
use App\Models\FacilityDoctorInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_the_doctor_registration_page(): void
    {
        $this->get(route('doctor.register'))
            ->assertOk()
            ->assertSee('doctor-register-form', escape: false);
    }

    public function test_guest_can_create_a_doctor_account(): void
    {
        $response = $this->post(route('doctor.register.store'), [
            'name' => 'Dr. Ahmad Ali',
            'email' => 'AHMAD@EXAMPLE.COM',
            'phone' => '+962 79 000 0002',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'terms' => '1',
        ]);

        $doctor = Doctor::query()->where('email', 'ahmad@example.com')->firstOrFail();

        $response->assertRedirect(route('doctor.account.professional-profile', ['onboarding' => 1]));
        $this->assertAuthenticatedAs($doctor, 'doctor');
        $this->assertSame('+962790000002', $doctor->phone);
        $this->assertSame('profile_incomplete', $doctor->verification_status);
        $this->assertNotNull($doctor->terms_accepted_at);
        $this->assertTrue(Hash::check('SecurePassword123!', $doctor->password));
    }

    public function test_registration_requires_all_required_fields(): void
    {
        $this->from(route('doctor.register'))
            ->post(route('doctor.register.store'))
            ->assertRedirect(route('doctor.register'))
            ->assertSessionHasErrors(['name', 'email', 'phone', 'password', 'terms']);

        $this->assertDatabaseCount('doctors', 0);
        $this->assertGuest('doctor');
    }

    public function test_registration_rejects_duplicate_email_and_phone(): void
    {
        Doctor::factory()->create([
            'email' => 'doctor@example.com',
            'phone' => '+962790000003',
        ]);

        $this->from(route('doctor.register'))->post(route('doctor.register.store'), [
            'name' => 'Another Doctor',
            'email' => 'doctor@example.com',
            'phone' => '+962790000003',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'terms' => '1',
        ])->assertRedirect(route('doctor.register'))
            ->assertSessionHasErrors(['email', 'phone']);

        $this->assertDatabaseCount('doctors', 1);
    }

    public function test_registration_rejects_unconfirmed_password_and_unaccepted_terms(): void
    {
        $this->from(route('doctor.register'))->post(route('doctor.register.store'), [
            'name' => 'Dr. Ahmad Ali',
            'email' => 'ahmad@example.com',
            'phone' => '+962790000004',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'DifferentPassword123!',
        ])->assertRedirect(route('doctor.register'))
            ->assertSessionHasErrors(['password', 'terms']);

        $this->assertDatabaseCount('doctors', 0);
    }

    public function test_authenticated_doctor_cannot_open_registration_page(): void
    {
        $doctor = Doctor::factory()->create();

        $this->actingAs($doctor, 'doctor')
            ->get(route('doctor.register'))
            ->assertRedirect(route('doctor.dashboard'));
    }

    public function test_signed_invitation_registration_prefills_email_and_links_all_pending_invitations(): void
    {
        $invitation = FacilityDoctorInvitation::factory()->create([
            'name' => 'د. نور الجديدة',
            'email' => 'new-doctor@example.test',
        ]);
        $otherInvitation = FacilityDoctorInvitation::factory()->create([
            'email' => 'new-doctor@example.test',
        ]);
        $url = URL::temporarySignedRoute(
            'doctor.invitation-register',
            now()->addHour(),
            ['facilityDoctorInvitation' => $invitation->id],
        );

        $page = $this->get($url)
            ->assertOk()
            ->assertSee('د. نور الجديدة')
            ->assertSee('new-doctor@example.test')
            ->assertSee($invitation->facility->name);
        $registrationAction = $page->viewData('registrationAction');
        $response = $this->post($registrationAction, [
            'name' => 'د. نور الجديدة',
            'email' => 'NEW-DOCTOR@EXAMPLE.TEST',
            'phone' => '+962790000008',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'terms' => '1',
        ]);

        $doctor = Doctor::query()->sole();
        $response->assertRedirect(route('doctor.account.professional-profile', ['onboarding' => 1]));
        $this->assertAuthenticatedAs($doctor, 'doctor');
        $this->assertSame($doctor->id, $invitation->fresh()->doctor_id);
        $this->assertSame($doctor->id, $otherInvitation->fresh()->doctor_id);
        $this->assertSame(FacilityDoctorInvitation::STATUS_PENDING, $invitation->fresh()->status);
        $this->get(route('doctor.account.facility-invitations.index'))
            ->assertOk()
            ->assertSee($invitation->facility->name);
    }

    public function test_invitation_registration_rejects_an_unsigned_link_and_a_different_email(): void
    {
        $invitation = FacilityDoctorInvitation::factory()->create([
            'email' => 'invited@example.test',
        ]);

        $this->get(route('doctor.invitation-register', $invitation))->assertForbidden();

        $url = URL::temporarySignedRoute(
            'doctor.invitation-register',
            now()->addHour(),
            ['facilityDoctorInvitation' => $invitation->id],
        );
        $registrationAction = $this->get($url)->viewData('registrationAction');
        $this->from($url)->post($registrationAction, [
            'name' => 'د. شخص آخر',
            'email' => 'different@example.test',
            'phone' => '+962790000009',
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
            'terms' => '1',
        ])->assertRedirect($url)
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('doctors', 0);
        $this->assertNull($invitation->fresh()->doctor_id);
    }

    public function test_cancelled_invitation_registration_link_cannot_be_used(): void
    {
        $invitation = FacilityDoctorInvitation::factory()->create([
            'status' => FacilityDoctorInvitation::STATUS_CANCELLED,
            'responded_at' => now(),
        ]);
        $url = URL::temporarySignedRoute(
            'doctor.invitation-register',
            now()->addHour(),
            ['facilityDoctorInvitation' => $invitation->id],
        );

        $this->get($url)->assertNotFound();
    }
}
