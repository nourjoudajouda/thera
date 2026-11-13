<?php

namespace Tests\Feature\Doctor\Account;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\Facility;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctorFacilityInvitationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_doctor_is_redirected_to_login(): void
    {
        $this->get(route('doctor.account.facility-invitations.index'))
            ->assertRedirect(route('doctor.login'));
    }

    public function test_doctor_sees_only_their_facility_invitations(): void
    {
        $doctor = Doctor::factory()->create();
        $ownFacility = Facility::factory()->create(['name' => 'مركز ثيرا العائلي']);
        $otherFacility = Facility::factory()->create(['name' => 'مركز لا يجب أن يظهر']);
        $specialty = Specialty::factory()->create(['name_ar' => 'طب الأسرة']);
        FacilityDoctorInvitation::factory()->create([
            'doctor_id' => $doctor->id,
            'facility_id' => $ownFacility->id,
            'specialty_id' => $specialty->id,
        ]);
        FacilityDoctorInvitation::factory()->create([
            'facility_id' => $otherFacility->id,
            'specialty_id' => $specialty->id,
        ]);

        $this->actingAs($doctor, 'doctor')
            ->get(route('doctor.account.facility-invitations.index'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('مركز ثيرا العائلي')
            ->assertSee('طب الأسرة')
            ->assertSee('template-table doctor-invitations-table', false)
            ->assertSee('data-invitation-row', false)
            ->assertSee('قبول')
            ->assertDontSee('data-invitation-card', false)
            ->assertDontSee('مركز لا يجب أن يظهر');
    }

    public function test_verified_doctor_can_accept_invitation_and_create_active_public_membership(): void
    {
        $this->freezeTime();
        $doctor = Doctor::factory()->create(['verification_status' => 'verified']);
        $invitation = FacilityDoctorInvitation::factory()->create([
            'doctor_id' => $doctor->id,
            'role' => 'طبيب زائر',
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $invitation->facility_id]);

        $this->actingAs($doctor, 'doctor')
            ->patchJson(route('doctor.account.facility-invitations.accept', $invitation))
            ->assertOk()
            ->assertJson([
                'message' => 'تم قبول الدعوة وربط عضويتك بالمركز.',
                'invitation_id' => $invitation->id,
                'status' => FacilityDoctorInvitation::STATUS_ACCEPTED,
            ]);

        $this->assertDatabaseHas('facility_doctor_invitations', [
            'id' => $invitation->id,
            'status' => FacilityDoctorInvitation::STATUS_ACCEPTED,
            'responded_at' => now(),
        ]);
        $this->assertDatabaseHas('doctor_facilities', [
            'doctor_id' => $doctor->id,
            'facility_id' => $invitation->facility_id,
            'specialty_id' => $invitation->specialty_id,
            'role' => 'طبيب زائر',
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
            'is_public' => true,
        ]);
        $this->assertSame(1, $facilityUser->notifications()->count());
        $this->assertSame(FacilityDoctorInvitation::STATUS_ACCEPTED, $facilityUser->notifications()->first()?->data['status']);
    }

    public function test_acceptance_keeps_unverified_doctor_membership_private(): void
    {
        $doctor = Doctor::factory()->create(['verification_status' => 'pending']);
        $invitation = FacilityDoctorInvitation::factory()->create(['doctor_id' => $doctor->id]);

        $this->actingAs($doctor, 'doctor')
            ->patchJson(route('doctor.account.facility-invitations.accept', $invitation))
            ->assertOk();

        $this->assertDatabaseHas('doctor_facilities', [
            'doctor_id' => $doctor->id,
            'facility_id' => $invitation->facility_id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
            'is_public' => false,
        ]);
    }

    public function test_doctor_can_reject_invitation_without_creating_membership(): void
    {
        $doctor = Doctor::factory()->create();
        $invitation = FacilityDoctorInvitation::factory()->create(['doctor_id' => $doctor->id]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $invitation->facility_id]);

        $this->actingAs($doctor, 'doctor')
            ->patchJson(route('doctor.account.facility-invitations.reject', $invitation))
            ->assertOk()
            ->assertJsonPath('status', FacilityDoctorInvitation::STATUS_REJECTED);

        $this->assertDatabaseHas('facility_doctor_invitations', [
            'id' => $invitation->id,
            'status' => FacilityDoctorInvitation::STATUS_REJECTED,
        ]);
        $this->assertDatabaseMissing('doctor_facilities', [
            'doctor_id' => $doctor->id,
            'facility_id' => $invitation->facility_id,
        ]);
        $this->assertSame(1, $facilityUser->notifications()->count());
        $this->assertSame(FacilityDoctorInvitation::STATUS_REJECTED, $facilityUser->notifications()->first()?->data['status']);
    }

    public function test_doctor_cannot_respond_to_another_doctor_invitation(): void
    {
        $doctor = Doctor::factory()->create();
        $invitation = FacilityDoctorInvitation::factory()->create([
            'doctor_id' => Doctor::factory(),
        ]);

        $this->actingAs($doctor, 'doctor')
            ->patchJson(route('doctor.account.facility-invitations.accept', $invitation))
            ->assertNotFound();

        $this->assertDatabaseHas('facility_doctor_invitations', [
            'id' => $invitation->id,
            'status' => FacilityDoctorInvitation::STATUS_PENDING,
        ]);
        $this->assertDatabaseCount('doctor_facilities', 0);
    }

    public function test_doctor_cannot_change_a_processed_invitation_response(): void
    {
        $doctor = Doctor::factory()->create();
        $invitation = FacilityDoctorInvitation::factory()->create([
            'doctor_id' => $doctor->id,
            'status' => FacilityDoctorInvitation::STATUS_REJECTED,
            'responded_at' => now(),
        ]);

        $this->actingAs($doctor, 'doctor')
            ->patchJson(route('doctor.account.facility-invitations.accept', $invitation))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invitation');

        $this->assertDatabaseMissing('doctor_facilities', [
            'doctor_id' => $doctor->id,
            'facility_id' => $invitation->facility_id,
        ]);
    }
}
