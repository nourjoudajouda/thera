<?php

namespace Tests\Feature;

use App\Models\FacilityUser;
use App\Models\OperationalDepartment;
use App\Models\OperationalDepartmentUser;
use App\Notifications\OperationalDepartmentInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FacilityOperationalDepartmentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_page_uses_the_standard_table_and_three_fixed_department_rows(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);

        $this->actingAs($owner, 'facility')->get(route('facility.operational-departments.index'))
            ->assertOk()
            ->assertSee('class="fod-table"', false)
            ->assertSee('الصيدلية')
            ->assertSee('المختبر')
            ->assertSee('الأشعة')
            ->assertSee('مدير الحساب')
            ->assertSee('استقبال الطلبات')
            ->assertSee('facility-operational-departments.css', false)
            ->assertSee('data-facility-modal-open="department-pharmacy"', false);
    }

    public function test_owner_creates_one_department_and_queues_an_encrypted_manager_invitation(): void
    {
        Queue::fake();
        $owner = FacilityUser::factory()->create(['role' => 'owner']);

        $this->actingAs($owner, 'facility')->post(route('facility.operational-departments.store'), $this->payload())->assertRedirect()->assertSessionHas('status');

        $department = OperationalDepartment::query()->sole();
        $this->assertSame($owner->facility_id, $department->facility_id);
        $this->assertSame('+962790001122', $department->phone);
        $this->assertDatabaseHas('operational_department_invitations', ['operational_department_id' => $department->id, 'email' => 'manager@example.test', 'status' => 'pending']);
        Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof OperationalDepartmentInvitationNotification && $job->shouldBeEncrypted && $job->queue === 'department-invitations');
    }

    public function test_validation_prevents_a_second_department_of_the_same_type(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        OperationalDepartment::factory()->create(['facility_id' => $owner->facility_id, 'created_by_id' => $owner->id, 'type' => 'pharmacy']);
        $this->actingAs($owner, 'facility')->post(route('facility.operational-departments.store'), $this->payload())->assertSessionHasErrors('type');
        $this->assertSame(1, OperationalDepartment::where('facility_id', $owner->facility_id)->where('type', 'pharmacy')->count());
    }

    public function test_invited_manager_sets_a_private_password_using_the_one_time_token(): void
    {
        Queue::fake();
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $this->actingAs($owner, 'facility')->post(route('facility.operational-departments.store'), $this->payload());
        $notification = Queue::pushed(SendQueuedNotifications::class)->first()->notification;
        $invitation = $notification->invitation;
        $this->post(route('operational-department-invitations.accept', $invitation), ['token' => $notification->token, 'password' => 'StrongPass123', 'password_confirmation' => 'StrongPass123'])->assertRedirect(route('facility.login'));
        $manager = OperationalDepartmentUser::query()->sole();
        $this->assertTrue(password_verify('StrongPass123', $manager->password));
        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->post(route('operational-department-invitations.accept', $invitation), ['token' => $notification->token])->assertSessionHasErrors('invitation');
    }

    public function test_owner_can_manage_department_properties_and_button_opens_the_management_modal(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $department = OperationalDepartment::factory()->create(['facility_id' => $owner->facility_id, 'created_by_id' => $owner->id, 'type' => 'radiology', 'is_active' => true, 'accepts_internal_orders' => true]);

        $this->actingAs($owner, 'facility')->get(route('facility.operational-departments.index'))
            ->assertOk()->assertSee('data-facility-modal-open="manage-department-'.$department->id.'"', false)
            ->assertSee('id="manage-department-'.$department->id.'"', false)
            ->assertDontSee('ستتوفر إدارة الخصائص في الخطوة التالية');

        $this->put(route('facility.operational-departments.update', $department), [
            'name' => 'أشعة ثيرا المتقدمة', 'phone' => '+962 79 555 1122', 'email' => 'RADIOLOGY@THERA.TEST',
            'address' => 'الطابق الثالث', 'is_active' => 0, 'accepts_internal_orders' => 0,
        ])->assertRedirect(route('facility.operational-departments.index'))->assertSessionHas('status', 'تم تحديث خصائص القسم بنجاح.');

        $department->refresh();
        $this->assertSame('أشعة ثيرا المتقدمة', $department->name);
        $this->assertSame('+962795551122', $department->phone);
        $this->assertSame('radiology@thera.test', $department->email);
        $this->assertFalse($department->is_active);
        $this->assertFalse($department->accepts_internal_orders);
    }

    public function test_ajax_creation_and_update_return_refresh_contract_and_forms_are_ajax_enabled(): void
    {
        Queue::fake();
        $owner = FacilityUser::factory()->create(['role' => 'owner']);

        $this->actingAs($owner, 'facility')->postJson(route('facility.operational-departments.store'), $this->payload())
            ->assertOk()->assertJson(['message' => 'تم إنشاء القسم وإرسال دعوة التفعيل إلى مديره.', 'refresh' => true, 'url' => route('facility.operational-departments.index')]);
        $department = OperationalDepartment::query()->sole();

        $this->putJson(route('facility.operational-departments.update', $department), [
            'name' => 'صيدلية ثيرا المطورة', 'phone' => '+962790009999', 'email' => 'updated@example.test',
            'address' => null, 'is_active' => true, 'accepts_internal_orders' => false,
        ])->assertOk()->assertJson(['message' => 'تم تحديث خصائص القسم بنجاح.', 'refresh' => true, 'url' => route('facility.operational-departments.index')]);

        $this->get(route('facility.operational-departments.index'))->assertOk()
            ->assertSee('action="'.route('facility.operational-departments.update', $department).'" data-facility-ajax', false);
    }

    public function test_owner_cannot_manage_a_department_owned_by_another_facility(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $otherOwner = FacilityUser::factory()->create(['role' => 'owner']);
        $foreignDepartment = OperationalDepartment::factory()->create(['facility_id' => $otherOwner->facility_id, 'created_by_id' => $otherOwner->id]);

        $this->actingAs($owner, 'facility')->put(route('facility.operational-departments.update', $foreignDepartment), [
            'name' => 'محاولة تعديل', 'phone' => '+962790001111', 'email' => 'wrong@example.test', 'is_active' => 0, 'accepts_internal_orders' => 0,
        ])->assertForbidden();

        $this->assertNotSame('محاولة تعديل', $foreignDepartment->fresh()->name);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return ['type' => 'pharmacy', 'name' => 'صيدلية المركز', 'phone' => '+962 79 000 1122', 'email' => 'pharmacy@example.test', 'address' => 'الطابق الأول', 'accepts_internal_orders' => 1, 'manager_name' => 'مدير الصيدلية', 'manager_email' => 'manager@example.test'];
    }
}
