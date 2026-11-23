<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use App\Notifications\FacilityDoctorInvitationResponded;
use App\Notifications\FacilityOperationalNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FacilityShellControllerTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['owner', ['appointment', 'doctor', 'staff', 'service']])]
    #[TestWith(['admin', ['appointment', 'doctor', 'staff', 'service']])]
    #[TestWith(['manager', ['appointment', 'doctor', 'service']])]
    #[TestWith(['receptionist', []])]
    #[TestWith(['finance', []])]
    public function test_quick_add_exposes_only_actions_allowed_for_the_role(string $role, array $expectedActions): void
    {
        $user = FacilityUser::factory()->create(['role' => $role]);

        $response = $this->actingAs($user, 'facility')->get(route('facility.dashboard'))->assertOk();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $actions = [];
        foreach ($xpath->query('//nav[@id="facility-quick-add-menu"]/a') as $link) {
            $actions[] = $link->getAttribute('data-facility-quick-action');
        }
        $this->assertSame($expectedActions, $actions);
        $this->assertSame($expectedActions === [], $dom->getElementById('facility-quick-add-toggle')->hasAttribute('disabled'));
        $this->assertFalse($dom->getElementById('facility-theme-toggle')->hasAttribute('disabled'));
    }

    public function test_receptionist_quick_add_requires_create_authorization_and_ignores_view_only_authorization(): void
    {
        $user = FacilityUser::factory()->create(['role' => 'receptionist']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $user->facility_id]);
        $authorization = DoctorFacilityStaffAuthorization::factory()->create(['doctor_facility_id' => $membership->id, 'facility_user_id' => $user->id, 'permissions' => ['view_appointments']]);

        $this->actingAs($user, 'facility')->get(route('facility.dashboard'))->assertOk()->assertDontSee('data-facility-quick-action="appointment"', false);
        $authorization->update(['permissions' => ['view_appointments', 'create_appointments']]);
        $this->get(route('facility.dashboard'))->assertOk()->assertSee('data-facility-quick-action="appointment"', false)->assertDontSee('data-facility-quick-action="staff"', false);
        $authorization->update(['is_active' => false]);
        $this->get(route('facility.dashboard'))->assertOk()->assertDontSee('data-facility-quick-action="appointment"', false);
    }

    public function test_facility_shell_exposes_an_enabled_bilingual_language_control(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.dashboard'))
            ->assertOk()
            ->assertSee('id="facility-language-toggle"', false)
            ->assertSee('id="facility-language-label"', false)
            ->assertSee('data-language-url="'.route('facility.language.update').'"', false)
            ->assertDontSee('js/facility-translations.js', false)
            ->assertDontSee('class="facility-language-button" type="button" disabled', false);
    }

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
            ->assertJsonPath('items.0.tone', 'red')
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
            ->assertExactJson([
                'message' => 'تم تعليم جميع الإشعارات كمقروءة.',
                'refresh' => true,
                'unread_total' => 0,
            ]);

        $this->assertSame(0, $facilityUser->fresh()->unreadNotifications()->count());
        $this->assertSame(1, $otherFacilityUser->fresh()->unreadNotifications()->count());
    }

    public function test_employee_shell_lists_and_marks_only_notifications_for_authorized_doctors(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $receptionist = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist']);
        $authorizedMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $unauthorizedMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $authorizedMembership->id,
            'facility_user_id' => $receptionist->id,
        ]);

        foreach ([[$authorizedMembership, 'مخول'], [$unauthorizedMembership, 'غير مخول']] as [$membership, $title]) {
            $receptionist->notify(new FacilityOperationalNotification([
                'facility_id' => $owner->facility_id,
                'doctor_facility_id' => $membership->id,
                'category' => 'appointments',
                'kind' => 'appointment_created',
                'title' => $title,
                'message' => $title,
            ]));
        }

        $this->actingAs($receptionist, 'facility')
            ->getJson(route('facility.shell.notifications'))
            ->assertOk()
            ->assertJsonPath('unread_total', 1)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'مخول');

        $this->postJson(route('facility.shell.notifications.read'))->assertOk();
        $this->assertSame(1, $receptionist->fresh()->unreadNotifications()->count());
    }
}
