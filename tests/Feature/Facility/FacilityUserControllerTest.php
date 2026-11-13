<?php

namespace Tests\Feature\Facility;

use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use App\Models\Facility;
use App\Models\FacilityUser;
use App\Models\FacilityUserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FacilityUserControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_from_staff_management(): void
    {
        $this->get(route('facility.staff.index'))
            ->assertRedirect(route('facility.login'));
    }

    #[DataProvider('unauthorizedRoles')]
    public function test_non_administrative_roles_cannot_open_staff_management(string $role): void
    {
        $facilityUser = FacilityUser::factory()->create(['role' => $role]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.staff.index'))
            ->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function unauthorizedRoles(): array
    {
        return [
            'manager' => ['manager'],
            'receptionist' => ['receptionist'],
            'finance' => ['finance'],
        ];
    }

    public function test_owner_can_view_staff_accounts_from_its_facility_only(): void
    {
        $owner = FacilityUser::factory()->create([
            'name' => 'مالك مركز ثيرا',
            'role' => 'owner',
        ]);
        $staffMember = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'name' => 'سارة محمود',
            'role' => 'receptionist',
        ]);
        $otherFacilityUser = FacilityUser::factory()->create(['name' => 'موظف مركز آخر']);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.staff.index'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('طاقم المركز وحسابات الدخول')
            ->assertSee($staffMember->name)
            ->assertDontSee($otherFacilityUser->name)
            ->assertSee('data-facility-ajax', escape: false)
            ->assertSee('facility-team-role-filter', escape: false);
    }

    public function test_owner_can_create_an_independent_staff_account_and_audit_event(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.staff.store'), [
                'name' => 'سارة محمود',
                'email' => 'SARA@THERA.TEST',
                'phone' => '+962 79 000 1122',
                'role' => 'receptionist',
                'status' => FacilityUser::STATUS_ACTIVE,
                'password' => 'SecurePassword123!',
                'password_confirmation' => 'SecurePassword123!',
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'تم إنشاء حساب سارة محمود.',
                'refresh' => true,
                'url' => route('facility.staff.index'),
            ]);

        $staffMember = FacilityUser::query()->where('email', 'sara@thera.test')->sole();
        $this->assertSame($owner->facility_id, $staffMember->facility_id);
        $this->assertSame('+962790001122', $staffMember->phone);
        $this->assertTrue(Hash::check('SecurePassword123!', $staffMember->password));
        $this->assertDatabaseHas('facility_user_events', [
            'facility_user_id' => $staffMember->id,
            'actor_facility_user_id' => $owner->id,
            'event_type' => FacilityUserEvent::TYPE_CREATED,
            'after_role' => 'receptionist',
            'after_status' => FacilityUser::STATUS_ACTIVE,
        ]);
    }

    public function test_admin_can_create_operational_staff_but_cannot_grant_admin_role(): void
    {
        $admin = FacilityUser::factory()->create(['role' => 'admin']);
        $payload = [
            'name' => 'موظف تشغيل',
            'email' => 'operations@thera.test',
            'phone' => '+962790001144',
            'status' => FacilityUser::STATUS_ACTIVE,
            'password' => 'SecurePassword123!',
            'password_confirmation' => 'SecurePassword123!',
        ];

        $this->actingAs($admin, 'facility')
            ->postJson(route('facility.staff.store'), [...$payload, 'role' => 'manager'])
            ->assertOk();

        $this->actingAs($admin, 'facility')
            ->postJson(route('facility.staff.store'), [
                ...$payload,
                'email' => 'admin2@thera.test',
                'phone' => '+962790001155',
                'role' => 'admin',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseCount('facility_users', 2);
    }

    public function test_duplicate_contact_data_is_rejected_with_user_facing_errors(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $otherUser = FacilityUser::factory()->create();

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.staff.store'), [
                'name' => 'موظف مكرر',
                'email' => $otherUser->email,
                'phone' => $otherUser->phone,
                'role' => 'receptionist',
                'status' => FacilityUser::STATUS_ACTIVE,
                'password' => 'SecurePassword123!',
                'password_confirmation' => 'SecurePassword123!',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone'])
            ->assertJsonPath('errors.email.0', 'البريد الإلكتروني مستخدم في حساب آخر.')
            ->assertJsonPath('errors.phone.0', 'رقم الهاتف مستخدم في حساب آخر.');

        $this->assertDatabaseCount('facility_users', 2);
    }

    public function test_owner_can_update_staff_and_change_password_without_changing_identity(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $staffMember = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
            'password' => 'OldPassword123!',
        ]);

        $this->actingAs($owner, 'facility')
            ->putJson(route('facility.staff.update', $staffMember), [
                'name' => 'سارة المحدثة',
                'email' => 'updated@thera.test',
                'phone' => '+962790001166',
                'role' => 'manager',
                'status' => FacilityUser::STATUS_ACTIVE,
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertOk();

        $staffMember->refresh();
        $this->assertSame('سارة المحدثة', $staffMember->name);
        $this->assertSame('manager', $staffMember->role);
        $this->assertTrue(Hash::check('NewPassword123!', $staffMember->password));
        $this->assertDatabaseHas('facility_user_events', [
            'facility_user_id' => $staffMember->id,
            'actor_facility_user_id' => $owner->id,
            'before_role' => 'receptionist',
            'after_role' => 'manager',
        ]);
    }

    public function test_cross_facility_update_is_hidden_and_protected_accounts_cannot_be_updated(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $otherFacilityUser = FacilityUser::factory()->create(['role' => 'receptionist']);
        $payload = [
            'name' => 'اسم جديد',
            'email' => 'new@thera.test',
            'phone' => '+962790001177',
            'role' => 'manager',
            'status' => FacilityUser::STATUS_ACTIVE,
            'password' => '',
            'password_confirmation' => '',
        ];

        $this->actingAs($owner, 'facility')
            ->putJson(route('facility.staff.update', $otherFacilityUser), $payload)
            ->assertNotFound();

        $this->actingAs($owner, 'facility')
            ->putJson(route('facility.staff.update', $owner), $payload)
            ->assertForbidden();
    }

    public function test_deactivating_staff_revokes_login_and_doctor_authorizations_but_preserves_history(): void
    {
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner']);
        $staffMember = FacilityUser::factory()->create([
            'facility_id' => $facility->id,
            'role' => 'receptionist',
            'status' => FacilityUser::STATUS_ACTIVE,
        ]);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $authorization = DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $staffMember->id,
            'permissions' => ['view_appointments'],
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'facility')
            ->putJson(route('facility.staff.update', $staffMember), [
                'name' => $staffMember->name,
                'email' => $staffMember->email,
                'phone' => $staffMember->phone,
                'role' => $staffMember->role,
                'status' => FacilityUser::STATUS_INACTIVE,
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertOk();

        $this->assertFalse($staffMember->refresh()->status === FacilityUser::STATUS_ACTIVE);
        $this->assertModelExists($authorization);
        $this->assertFalse($authorization->refresh()->is_active);
        $this->assertDatabaseHas('doctor_facility_staff_authorization_events', [
            'doctor_facility_staff_authorization_id' => $authorization->id,
            'actor_facility_user_id' => $owner->id,
            'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_REVOKED,
            'after_active' => false,
        ]);

        $this->actingAs($staffMember, 'facility')
            ->get(route('facility.dashboard'))
            ->assertRedirect(route('facility.login'))
            ->assertSessionHasErrors('identity');
        $this->assertGuest('facility');
    }

    public function test_staff_names_are_escaped_in_the_management_table(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'name' => '<script>alert("xss")</script>',
            'role' => 'receptionist',
        ]);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.staff.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;', escape: false)
            ->assertDontSee('<script>alert("xss")</script>', escape: false);
    }
}
