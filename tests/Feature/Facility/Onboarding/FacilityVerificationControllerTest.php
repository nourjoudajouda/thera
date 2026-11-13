<?php

namespace Tests\Feature\Facility\Onboarding;

use App\Models\FacilityService;
use App\Models\FacilitySpecialty;
use App\Models\FacilityUser;
use App\Models\FacilityVerificationRequest;
use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FacilityVerificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_users_cannot_access_facility_verification_pages(): void
    {
        $this->get(route('facility.onboarding.verification.edit'))
            ->assertRedirect(route('facility.login'));
        $this->get(route('facility.onboarding.verification.status'))
            ->assertRedirect(route('facility.login'));
    }

    public function test_facility_must_complete_profile_specialty_and_active_service_before_documents(): void
    {
        $facilityUser = FacilityUser::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.onboarding.verification.edit'))
            ->assertRedirect(route('facility.onboarding.services.edit'))
            ->assertSessionHasErrors('verification');
    }

    public function test_facility_can_view_all_verification_document_requirements(): void
    {
        $facilityUser = $this->completeFacilityUser();

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.onboarding.verification.edit'))
            ->assertOk()
            ->assertSeeText('وثائق اعتماد المركز الطبي')
            ->assertSeeText('نسخة ترخيص المركز الطبي')
            ->assertSeeText('إثبات تسجيل أو نشاط المنشأة')
            ->assertSeeText('هوية ممثل المركز')
            ->assertSeeText('تفويض إدارة حساب المركز')
            ->assertSeeText('أكمل الطلب بهذا الترتيب')
            ->assertSeeText('الوثائق الأساسية')
            ->assertSeeText('وثائق داعمة')
            ->assertSeeText('ملفاتك خاصة وآمنة')
            ->assertSee('facility-verification-page')
            ->assertSee('data-thera-confirm="إرسال طلب الاعتماد؟"', false)
            ->assertSee('data-facility-ajax', false);
    }

    public function test_facility_can_save_license_details_and_upload_documents_with_ajax(): void
    {
        Storage::fake('local');
        $facilityUser = $this->completeFacilityUser();

        $this->actingAs($facilityUser, 'facility')
            ->putJson(route('facility.onboarding.verification.details.update'), [
                'license_number' => ' MC-2026-104 ',
                'license_issuer' => ' وزارة الصحة ',
            ])->assertOk()
            ->assertJson([
                'message' => 'تم حفظ بيانات الترخيص.',
                'refresh' => true,
            ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.onboarding.verification.documents.store'), [
                'document_type' => FacilityVerificationRequest::DOCUMENT_LICENSE,
                'document' => UploadedFile::fake()->create('license.pdf', 250, 'application/pdf'),
            ])->assertOk()
            ->assertJson(['message' => 'تم رفع المستند بنجاح.']);

        $verificationRequest = FacilityVerificationRequest::query()->firstOrFail();
        $this->assertSame('MC-2026-104', $verificationRequest->license_number);
        $this->assertSame('وزارة الصحة', $verificationRequest->license_issuer);
        Storage::disk('local')->assertExists($verificationRequest->documents['license']['path']);
    }

    public function test_invalid_verification_document_is_rejected(): void
    {
        Storage::fake('local');
        $facilityUser = $this->completeFacilityUser();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.onboarding.verification.documents.store'), [
                'document_type' => FacilityVerificationRequest::DOCUMENT_LICENSE,
                'document' => UploadedFile::fake()->create('malware.exe', 100, 'application/octet-stream'),
            ])->assertUnprocessable()
            ->assertJsonValidationErrors('document');

        $this->assertDatabaseCount('facility_verification_requests', 0);
    }

    public function test_facility_cannot_download_another_facility_private_document(): void
    {
        Storage::fake('local');
        $facilityUser = $this->completeFacilityUser();
        $otherFacilityUser = $this->completeFacilityUser();
        Storage::disk('local')->put('facility-verification-documents/private/license.pdf', 'private');
        $verificationRequest = FacilityVerificationRequest::factory()->create([
            'facility_id' => $otherFacilityUser->facility_id,
            'documents' => [
                'license' => [
                    'path' => 'facility-verification-documents/private/license.pdf',
                    'original_name' => 'license.pdf',
                ],
            ],
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.onboarding.verification.documents.download', [$verificationRequest, 'license']))
            ->assertNotFound();
    }

    public function test_complete_facility_can_submit_verification_request_with_ajax(): void
    {
        $facilityUser = $this->completeFacilityUser();
        $verificationRequest = FacilityVerificationRequest::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'license_number' => 'MC-2026-104',
            'license_issuer' => 'وزارة الصحة',
            'documents' => $this->requiredDocuments(),
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.onboarding.verification.submit'), ['consent' => true])
            ->assertOk()
            ->assertJson([
                'message' => 'تم إرسال طلب اعتماد المركز إلى الإدارة بنجاح.',
                'navigate' => true,
                'url' => route('facility.onboarding.verification.status'),
            ]);

        $verificationRequest->refresh();
        $this->assertSame(FacilityVerificationRequest::STATUS_SUBMITTED, $verificationRequest->status);
        $this->assertStringStartsWith('FVR-', $verificationRequest->reference);
        $this->assertNotNull($verificationRequest->submitted_at);
        $this->assertSame($facilityUser->facility->name, $verificationRequest->profile_snapshot['name']);
        $this->assertCount(1, $verificationRequest->profile_snapshot['specialties']);
        $this->assertCount(1, $verificationRequest->profile_snapshot['services']);
        $this->assertSame('pending', $facilityUser->facility->fresh()->verification_status);
    }

    public function test_submission_requires_license_details_documents_and_consent(): void
    {
        $facilityUser = $this->completeFacilityUser();
        FacilityVerificationRequest::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'license_number' => null,
            'license_issuer' => null,
            'documents' => [],
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.onboarding.verification.submit'), ['consent' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('consent');

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.onboarding.verification.submit'), ['consent' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('verification');
    }

    public function test_status_page_shows_actual_request_and_reviewer_note(): void
    {
        $facilityUser = $this->completeFacilityUser();
        FacilityVerificationRequest::factory()->submitted()->create([
            'facility_id' => $facilityUser->facility_id,
            'reference' => 'FVR-2026-000333',
            'status' => FacilityVerificationRequest::STATUS_CHANGES_REQUIRED,
            'rejection_reason' => 'يرجى إرفاق نسخة أوضح من الترخيص.',
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.onboarding.verification.status'))
            ->assertOk()
            ->assertSeeText('الطلب بحاجة إلى استكمال')
            ->assertSeeText('FVR-2026-000333')
            ->assertSeeText('يرجى إرفاق نسخة أوضح من الترخيص.')
            ->assertSee('class="facility-status-case" data-state="changes"', false)
            ->assertSeeText('مراحل طلب الاعتماد')
            ->assertSeeText('ملخص الطلب')
            ->assertSee('data-thera-confirm="بدء تعديل الطلب؟"', false);
    }

    public function test_facility_can_restart_a_changes_required_request_with_previous_data(): void
    {
        $facilityUser = $this->completeFacilityUser();
        FacilityVerificationRequest::factory()->submitted()->create([
            'facility_id' => $facilityUser->facility_id,
            'status' => FacilityVerificationRequest::STATUS_CHANGES_REQUIRED,
            'license_number' => 'MC-OLD-99',
            'license_issuer' => 'وزارة الصحة',
            'documents' => $this->requiredDocuments(),
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.onboarding.verification.restart'))
            ->assertOk()
            ->assertJson([
                'navigate' => true,
                'url' => route('facility.onboarding.verification.edit'),
            ]);

        $draft = FacilityVerificationRequest::query()
            ->where('facility_id', $facilityUser->facility_id)
            ->where('status', FacilityVerificationRequest::STATUS_DRAFT)
            ->firstOrFail();
        $this->assertSame('MC-OLD-99', $draft->license_number);
        $this->assertSame($this->requiredDocuments(), $draft->documents);
    }

    private function completeFacilityUser(): FacilityUser
    {
        $facilityUser = FacilityUser::factory()->create();
        $facilityUser->facility->update(['verification_status' => 'services_required']);
        $specialty = Specialty::factory()->create();
        FacilitySpecialty::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
        ]);
        FacilityService::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'is_active' => true,
        ]);

        return $facilityUser;
    }

    /** @return array<string, array<string, mixed>> */
    private function requiredDocuments(): array
    {
        return [
            FacilityVerificationRequest::DOCUMENT_LICENSE => [
                'path' => 'facility-verification-documents/license.pdf',
                'original_name' => 'license.pdf',
                'mime_type' => 'application/pdf',
                'size' => 100,
            ],
            FacilityVerificationRequest::DOCUMENT_REGISTRATION => [
                'path' => 'facility-verification-documents/registration.pdf',
                'original_name' => 'registration.pdf',
                'mime_type' => 'application/pdf',
                'size' => 100,
            ],
        ];
    }
}
