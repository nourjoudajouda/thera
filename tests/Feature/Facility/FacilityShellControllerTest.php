<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use App\Notifications\FacilityDoctorInvitationResponded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityShellControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_require_facility_authentication(): void
    {
        $this->getJson(route('facility.shell.notifications'))->assertUnauthorized();
        $this->postJson(route('facility.shell.notifications.read'))->assertUnauthorized();
    }

    public function test_facility_receives_only_its_doctor_invitation_responses(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherFacilityUser = FacilityUser::factory()->create();
        $doctor = Doctor::factory()->create(['name' => 'د. سارة محمود']);
        $ownInvitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'doctor_id' => $doctor->id,
            'name' => $doctor->name,
            'status' => FacilityDoctorInvitation::STATUS_REJECTED,
            'responded_at' => now(),
        ]);
        $otherInvitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $otherFacilityUser->facility_id,
            'status' => FacilityDoctorInvitation::STATUS_ACCEPTED,
            'responded_at' => now(),
        ]);
        $facilityUser->notify(new FacilityDoctorInvitationResponded($ownInvitation));
        $otherFacilityUser->notify(new FacilityDoctorInvitationResponded($otherInvitation));

        $this->actingAs($facilityUser, 'facility')
            ->getJson(route('facility.shell.notifications'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('unread_total', 1)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.label', 'رفض د. سارة محمود دعوة الانضمام إلى المركز')
            ->assertJsonPath('items.0.tone', 'rejected')
            ->assertJsonPath('items.0.read', false)
            ->assertJsonPath('items.0.url', route('facility.doctors.index', ['status' => 'rejected']));
    }

    public function test_marking_notifications_read_affects_only_authenticated_facility_user(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherFacilityUser = FacilityUser::factory()->create();
        $ownInvitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'status' => FacilityDoctorInvitation::STATUS_ACCEPTED,
            'responded_at' => now(),
        ]);
        $otherInvitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $otherFacilityUser->facility_id,
            'status' => FacilityDoctorInvitation::STATUS_REJECTED,
            'responded_at' => now(),
        ]);
        $facilityUser->notify(new FacilityDoctorInvitationResponded($ownInvitation));
        $otherFacilityUser->notify(new FacilityDoctorInvitationResponded($otherInvitation));

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.shell.notifications.read'))
            ->assertOk()
            ->assertExactJson(['unread_total' => 0]);

        $this->assertSame(0, $facilityUser->fresh()->unreadNotifications()->count());
        $this->assertSame(1, $otherFacilityUser->fresh()->unreadNotifications()->count());
    }
}
