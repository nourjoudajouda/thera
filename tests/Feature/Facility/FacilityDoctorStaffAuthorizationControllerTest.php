<?php

namespace Tests\Feature\Facility;

use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use App\Models\Facility;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityDoctorStaffAuthorizationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_staff_permission_validation_and_grant_confirmation_are_localized(): void
    {
        [$owner, $membership, $staffMember] = $this->authorizationScenario();
        $payload = ['facility_user_id' => $staffMember->id, 'permissions' => ['view_appointments'], 'is_active' => true];

        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => 'en'])
            ->postJson(route('facility.doctors.staff-authorizations.store', $membership), [...$payload, 'permissions' => []])
            ->assertUnprocessable()->assertJsonPath('errors.permissions.0', 'Choose at least one permission.');

        $this->postJson(route('facility.doctors.staff-authorizations.store', $membership), $payload)
            ->assertOk()->assertJsonPath('message', 'The employee was granted appointment permissions for this doctor.');

        $this->assertDatabaseHas('doctor_facility_staff_authorizations', ['doctor_facility_id' => $membership->id, 'facility_user_id' => $staffMember->id, 'is_active' => true]);
        $this->assertDatabaseHas('doctor_facility_staff_authorization_events', ['actor_facility_user_id' => $owner->id, 'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_GRANTED]);
    }

    public function test_staff_tab_lists_only_authorizations_for_the_selected_membership(): void
    {
        [$owner, $membership, $staffMember] = $this->authorizationScenario();
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $staffMember->id,
            'granted_by_id' => $owner->id,
            'permissions' => ['view_appointments', 'check_in_patients'],
        ]);
        $otherAuthorization = DoctorFacilityStaffAuthorization::factory()->create();

        $this->actingAs($owner, 'facility')
            ->get(route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'staff']))
            ->assertOk()
            ->assertSee('الموظفون المخوّلون بإدارة المواعيد')
            ->assertSee($staffMember->name)
            ->assertSee('عرض المواعيد')
            ->assertSee('تسجيل وصول المريض')
            ->assertDontSee($otherAuthorization->facilityUser->name)
            ->assertSee('لا وصول سريري');
    }

    public function test_owner_can_grant_appointment_permissions_and_an_audit_event_is_recorded(): void
    {
        [$owner, $membership, $staffMember] = $this->authorizationScenario();

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.staff-authorizations.store', $membership), [
                'facility_user_id' => $staffMember->id,
                'permissions' => ['create_appointments', 'view_appointments'],
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'تم منح الموظف صلاحيات المواعيد للطبيب.',
                'refresh' => true,
                'url' => route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'staff']),
            ]);

        $authorization = DoctorFacilityStaffAuthorization::query()->sole();

        $this->assertSame(['view_appointments', 'create_appointments'], $authorization->permissions);
        $this->assertTrue($authorization->is_active);
        $this->assertSame($owner->id, $authorization->granted_by_id);
        $this->assertDatabaseHas('doctor_facility_staff_authorization_events', [
            'doctor_facility_staff_authorization_id' => $authorization->id,
            'actor_facility_user_id' => $owner->id,
            'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_GRANTED,
            'before_active' => null,
            'after_active' => true,
        ]);
    }

    public function test_staff_member_must_be_active_and_belong_to_the_same_facility(): void
    {
        [$owner, $membership] = $this->authorizationScenario();
        $otherFacilityStaff = FacilityUser::factory()->create(['role' => 'receptionist']);
        $inactiveStaff = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
            'status' => 'inactive',
        ]);
        $payload = [
            'permissions' => ['view_appointments'],
            'is_active' => true,
        ];

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.staff-authorizations.store', $membership), [
                ...$payload,
                'facility_user_id' => $otherFacilityStaff->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('facility_user_id');

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.staff-authorizations.store', $membership), [
                ...$payload,
                'facility_user_id' => $inactiveStaff->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('facility_user_id');

        $this->assertDatabaseCount('doctor_facility_staff_authorizations', 0);
    }

    public function test_clinical_or_unknown_permissions_are_rejected(): void
    {
        [$owner, $membership, $staffMember] = $this->authorizationScenario();

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.staff-authorizations.store', $membership), [
                'facility_user_id' => $staffMember->id,
                'permissions' => ['view_appointments', 'edit_medical_record'],
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('permissions.1');

        $this->assertDatabaseCount('doctor_facility_staff_authorizations', 0);
    }

    public function test_manager_can_update_permissions_and_reactivate_an_authorization_with_audit_history(): void
    {
        [$owner, $membership, $staffMember] = $this->authorizationScenario();
        $manager = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'manager',
        ]);
        $authorization = DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $staffMember->id,
            'permissions' => ['view_appointments'],
            'is_active' => false,
        ]);

        $this->actingAs($manager, 'facility')
            ->putJson(route('facility.doctors.staff-authorizations.update', [$membership, $authorization]), [
                'permissions' => ['check_in_patients', 'update_appointments'],
                'is_active' => true,
                'facility_user_id' => FacilityUser::factory()->create()->id,
            ])
            ->assertOk();

        $authorization->refresh();

        $this->assertSame($staffMember->id, $authorization->facility_user_id);
        $this->assertSame(['update_appointments', 'check_in_patients'], $authorization->permissions);
        $this->assertTrue($authorization->is_active);
        $event = $authorization->events()->sole();
        $this->assertSame(DoctorFacilityStaffAuthorizationEvent::TYPE_UPDATED, $event->event_type);
        $this->assertSame(['view_appointments'], $event->before_permissions);
        $this->assertSame(['update_appointments', 'check_in_patients'], $event->after_permissions);
        $this->assertFalse($event->before_active);
        $this->assertTrue($event->after_active);
        $this->assertSame($manager->id, $event->actor_facility_user_id);
    }

    public function test_revoking_authorization_keeps_it_and_records_who_revoked_it(): void
    {
        [$owner, $membership, $staffMember] = $this->authorizationScenario();
        $authorization = DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $staffMember->id,
            'granted_by_id' => $owner->id,
            'permissions' => ['view_appointments'],
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'facility')
            ->deleteJson(route('facility.doctors.staff-authorizations.destroy', [$membership, $authorization]))
            ->assertOk()
            ->assertJsonPath('message', 'تم إلغاء تخويل الموظف مع الاحتفاظ بسجل العملية.');

        $this->assertModelExists($authorization);
        $this->assertFalse($authorization->refresh()->is_active);
        $this->assertDatabaseHas('doctor_facility_staff_authorization_events', [
            'doctor_facility_staff_authorization_id' => $authorization->id,
            'actor_facility_user_id' => $owner->id,
            'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_REVOKED,
            'before_active' => true,
            'after_active' => false,
        ]);
    }

    public function test_non_manager_cannot_manage_staff_authorizations(): void
    {
        [$owner, $membership, $staffMember] = $this->authorizationScenario();
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
        ]);

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.doctors.staff-authorizations.store', $membership), [
                'facility_user_id' => $staffMember->id,
                'permissions' => ['view_appointments'],
                'is_active' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('doctor_facility_staff_authorizations', 0);
    }

    public function test_other_facility_membership_and_pending_membership_cannot_be_configured(): void
    {
        [$owner, $membership, $staffMember] = $this->authorizationScenario();
        $otherMembership = DoctorFacility::factory()->create();

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.staff-authorizations.store', $otherMembership), [
                'facility_user_id' => $staffMember->id,
                'permissions' => ['view_appointments'],
                'is_active' => true,
            ])
            ->assertNotFound();

        $membership->update(['membership_status' => DoctorFacility::STATUS_PENDING]);

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.doctors.staff-authorizations.store', $membership), [
                'facility_user_id' => $staffMember->id,
                'permissions' => ['view_appointments'],
                'is_active' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('membership');

        $this->assertDatabaseCount('doctor_facility_staff_authorizations', 0);
    }

    /** @return array{FacilityUser, DoctorFacility, FacilityUser} */
    private function authorizationScenario(): array
    {
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create([
            'facility_id' => $facility->id,
            'role' => 'owner',
        ]);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facility->id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);
        $staffMember = FacilityUser::factory()->create([
            'facility_id' => $facility->id,
            'role' => 'receptionist',
        ]);

        return [$owner, $membership, $staffMember];
    }
}
