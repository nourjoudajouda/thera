<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\FacilityVerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityVerificationApprovalControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_view_or_process_a_facility_verification(): void
    {
        $verificationRequest = FacilityVerificationRequest::factory()->submitted()->create();

        $this->get(route('admin.approvals.facility-verifications.show', $verificationRequest))
            ->assertRedirect(route('admin.login'));
        $this->patch(route('admin.approvals.facility-verifications.update', $verificationRequest), [
            'decision' => 'approve',
        ])->assertRedirect(route('admin.login'));

        $this->assertSame(FacilityVerificationRequest::STATUS_SUBMITTED, $verificationRequest->fresh()->status);
    }

    public function test_approval_page_lists_only_submitted_facility_verifications(): void
    {
        $admin = Admin::factory()->create();
        $submitted = FacilityVerificationRequest::factory()->submitted()->create([
            'reference' => 'FVR-2026-000111',
        ]);
        FacilityVerificationRequest::factory()->create([
            'reference' => null,
            'license_number' => 'DRAFT-ONLY-999',
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.approvals.index'))
            ->assertOk()
            ->assertSeeText('اعتماد المراكز')
            ->assertSeeText($submitted->reference)
            ->assertDontSeeText('DRAFT-ONLY-999');
    }

    public function test_admin_can_review_the_facility_snapshot_license_and_documents(): void
    {
        $admin = Admin::factory()->create();
        $verificationRequest = FacilityVerificationRequest::factory()->submitted()->create([
            'reference' => 'FVR-2026-000222',
            'license_number' => 'MOH-RAM-2026-22',
            'license_issuer' => 'وزارة الصحة الفلسطينية',
            'documents' => [
                FacilityVerificationRequest::DOCUMENT_LICENSE => [
                    'path' => 'facility-verification/license.pdf',
                    'original_name' => 'license.pdf',
                    'mime_type' => 'application/pdf',
                    'size' => 1024,
                ],
            ],
            'profile_snapshot' => [
                'name' => 'مركز المراجعة الطبي',
                'type' => 'medical_center',
                'city' => 'رام الله',
                'services' => [],
                'specialties' => [],
            ],
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.approvals.facility-verifications.show', $verificationRequest))
            ->assertOk()
            ->assertSeeText('مركز المراجعة الطبي')
            ->assertSeeText('MOH-RAM-2026-22')
            ->assertSeeText('وزارة الصحة الفلسطينية')
            ->assertSeeText('نسخة ترخيص المركز الطبي')
            ->assertSeeText('اعتماد المركز')
            ->assertSee('data-thera-confirm="اعتماد المركز الطبي؟"', false);
    }

    public function test_admin_can_approve_a_submitted_facility_verification(): void
    {
        $admin = Admin::factory()->create();
        $verificationRequest = FacilityVerificationRequest::factory()->submitted()->create();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.approvals.facility-verifications.update', $verificationRequest), [
                'decision' => 'approve',
            ])->assertRedirect(route('admin.approvals.index'))
            ->assertSessionHas('status', 'تم اعتماد المركز الطبي بنجاح.');

        $verificationRequest->refresh();
        $this->assertSame(FacilityVerificationRequest::STATUS_APPROVED, $verificationRequest->status);
        $this->assertSame($admin->id, $verificationRequest->decided_by);
        $this->assertNotNull($verificationRequest->decided_at);
        $this->assertNull($verificationRequest->rejection_reason);
        $this->assertSame('verified', $verificationRequest->facility->verification_status);
        $this->assertTrue($verificationRequest->facility->is_active);
    }

    public function test_admin_can_request_changes_with_a_note_visible_to_the_facility(): void
    {
        $admin = Admin::factory()->create();
        $verificationRequest = FacilityVerificationRequest::factory()->submitted()->create();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.approvals.facility-verifications.update', $verificationRequest), [
                'decision' => 'changes_required',
                'review_note' => '  يرجى رفع نسخة أوضح من ترخيص المنشأة.  ',
            ])->assertRedirect(route('admin.approvals.index'))
            ->assertSessionHas('status', 'تم إرسال طلب استكمال إلى المركز مع ملاحظات المراجعة.');

        $verificationRequest->refresh();
        $this->assertSame(FacilityVerificationRequest::STATUS_CHANGES_REQUIRED, $verificationRequest->status);
        $this->assertSame('يرجى رفع نسخة أوضح من ترخيص المنشأة.', $verificationRequest->rejection_reason);
        $this->assertSame('changes_required', $verificationRequest->facility->verification_status);
    }

    public function test_rejection_requires_a_review_note_and_does_not_change_the_request(): void
    {
        $admin = Admin::factory()->create();
        $verificationRequest = FacilityVerificationRequest::factory()->submitted()->create();

        $this->actingAs($admin, 'admin')
            ->from(route('admin.approvals.facility-verifications.show', $verificationRequest))
            ->patch(route('admin.approvals.facility-verifications.update', $verificationRequest), [
                'decision' => 'reject',
            ])->assertRedirect(route('admin.approvals.facility-verifications.show', $verificationRequest))
            ->assertSessionHasErrors('review_note');

        $this->assertSame(FacilityVerificationRequest::STATUS_SUBMITTED, $verificationRequest->fresh()->status);
    }

    public function test_admin_can_reject_a_facility_verification_with_a_reason(): void
    {
        $admin = Admin::factory()->create();
        $verificationRequest = FacilityVerificationRequest::factory()->submitted()->create();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.approvals.facility-verifications.update', $verificationRequest), [
                'decision' => 'reject',
                'review_note' => 'بيانات الترخيص لا تطابق وثيقة التسجيل.',
            ])->assertRedirect(route('admin.approvals.index'));

        $verificationRequest->refresh();
        $this->assertSame(FacilityVerificationRequest::STATUS_REJECTED, $verificationRequest->status);
        $this->assertSame('بيانات الترخيص لا تطابق وثيقة التسجيل.', $verificationRequest->rejection_reason);
        $this->assertSame('rejected', $verificationRequest->facility->verification_status);
    }

    public function test_processed_facility_verification_cannot_be_processed_again(): void
    {
        $admin = Admin::factory()->create();
        $verificationRequest = FacilityVerificationRequest::factory()->submitted()->create([
            'status' => FacilityVerificationRequest::STATUS_APPROVED,
            'decided_at' => now(),
        ]);

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.approvals.facility-verifications.update', $verificationRequest), [
                'decision' => 'reject',
                'review_note' => 'محاولة قرار جديد.',
            ])->assertConflict();

        $this->assertSame(FacilityVerificationRequest::STATUS_APPROVED, $verificationRequest->fresh()->status);
    }

    public function test_draft_facility_verification_is_not_available_for_admin_review(): void
    {
        $admin = Admin::factory()->create();
        $verificationRequest = FacilityVerificationRequest::factory()->create();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.approvals.facility-verifications.show', $verificationRequest))
            ->assertNotFound();
    }
}
