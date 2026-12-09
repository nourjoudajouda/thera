<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DoctorAppointment;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\Patient;
use App\Models\PatientBankTransfer;
use App\Services\Finance\PatientBankTransferService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PatientBankTransferTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array{Patient, DoctorAppointment, string} */
    private function booking(bool $test = false): array
    {
        $this->travelTo(now('Asia/Hebron')->setDate(2026, 12, 2)->setTime(8, 0));
        config(['patient.development_payments' => $test, 'patient.bank_transfer.enabled' => true]);
        $patient = Patient::factory()->bookable()->create();
        $service = DoctorService::factory()->create(['is_active' => true, 'price_minor' => 25000, 'currency' => 'JOD']);
        $service->doctorFacility->facility->update(['is_active' => true, 'bookings_enabled' => true]);
        $service->doctorFacility->doctor->forceFill(['verification_status' => 'verified', 'account_preferences' => ['payment_policy' => ['type' => 'percentage', 'deposit_percent' => 20, 'remaining_timing' => 'before_visit', 'allow_early_payment' => true]]])->save();
        DoctorSchedule::factory()->create(['doctor_facility_id' => $service->doctor_facility_id, 'periods' => [['weekday' => 4, 'start' => '09:00', 'end' => '12:00', 'breaks' => [], 'service_ids' => [$service->id]]]]);
        $url = '/api/v1/patients/'.$patient->public_id.'/appointments';
        $id = $this->actingAs($patient->user, 'sanctum')->postJson($url, ['doctor_service_id' => $service->id, 'date' => '2026-12-03', 'time' => '09:00', 'request_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.bank_account.is_demo', true)->json('data.id');

        return [$patient, DoctorAppointment::findOrFail($id), $url.'/'.$id];
    }

    public function test_upload_is_private_idempotent_and_only_admin_approval_credits_the_amount(): void
    {
        Storage::fake('local');
        [$patient, $appointment, $base] = $this->booking();
        $proof = UploadedFile::fake()->image('transfer.png');
        $data = ['proof' => $proof, 'request_key' => (string) Str::uuid(), 'reference' => 'BANK-123'];
        $response = $this->postJson($base.'/bank-transfers', $data)->assertOk()->assertJsonPath('data.status', 'pending_payment')->assertJsonPath('data.payment_pending', true)->assertJsonPath('data.paid_minor', 0)->assertJsonPath('data.bank_transfer.amount_minor', 5000);
        $id = $response->json('data.bank_transfer.id');
        $response->assertJsonMissingPath('data.bank_transfer.proof')->assertJsonMissingPath('data.bank_transfer.request_fingerprint');
        $this->postJson($base.'/bank-transfers', $data)->assertOk()->assertJsonPath('data.bank_transfer.id', $id);
        $this->assertDatabaseCount('patient_bank_transfers', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('patient-bank-transfers'));
        $transfer = PatientBankTransfer::findOrFail($id);
        Storage::disk('local')->assertExists($transfer->proof['path']);
        $this->getJson('/api/v1/'.$response->json('data.bank_transfer.proof_path'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($base.'/bank-transfers', ['proof' => $proof, 'request_key' => (string) Str::uuid()])->assertConflict();
        $this->postJson($base.'/bank-transfers', [...$data, 'reference' => 'DIFFERENT'])->assertConflict();
        $this->assertDatabaseCount('doctor_payments', 0);
        $admin = Admin::factory()->create();
        $adminPage = $this->actingAs($admin, 'admin')->get(route('admin.patient-bank-transfers.index'))->assertOk()->assertSee('BANK-123');
        $document = new \DOMDocument;
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8">'.$adminPage->getContent());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
        $xpath = new \DOMXPath($document);
        $table = $xpath->query('//table[contains(@class, "admin-transfers-table")]')->item(0);
        $this->assertNotNull($table);
        $this->assertSame(0, $xpath->query('.//form | .//textarea', $table)->length);
        $this->assertSame(1, $xpath->query('//button[@data-bs-target="#transfer-review-'.$id.'"]')->length);
        $modal = $document->getElementById('transfer-review-'.$id);
        $this->assertNotNull($modal);
        $this->assertSame(1, $xpath->query('.//textarea[@name="reason"]', $modal)->length);
        $this->assertSame(1, $xpath->query('.//button[@form="transfer-decision-'.$id.'" and @value="approve"]', $modal)->length);
        $this->assertSame(1, $xpath->query('//button[@aria-label="تحديث الحوالات"]')->length);
        $this->get(route('admin.patient-bank-transfers.proof', $transfer))->assertOk();
        $this->patch(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'approve', 'reason' => 'تمت مطابقة الحوالة مع كشف حساب ثيرا'])->assertRedirect();
        $this->assertDatabaseHas('patient_bank_transfers', ['id' => $id, 'status' => 'approved', 'reviewed_by' => $admin->id]);
        $this->assertDatabaseHas('doctor_payments', ['doctor_appointment_id' => $appointment->id, 'method' => 'bank_transfer', 'amount_minor' => 5000]);
        $this->patch(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'approve', 'reason' => 'تكرار'])->assertConflict();
        $this->assertDatabaseCount('doctor_payments', 1);
        $this->actingAs($patient->user, 'sanctum')->getJson($base)->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.paid_minor', 5000)->assertJsonPath('data.remaining_minor', 20000)->assertJsonPath('data.amount_due_minor', 0)->assertJsonPath('data.payment_pending', false)->assertJsonPath('data.bank_transfer.status', 'approved');
        $finance = $this->actingAs($appointment->doctor, 'doctor')->get(route('doctor.finance.collections', ['date' => '2026-12-03']))->assertOk();
        $this->assertSame(5000, (int) $finance->viewData('appointments')->first()->thera_paid_minor);
    }

    public function test_patient_cancellation_preserves_approved_transfer_and_exposes_it_for_financial_follow_up(): void
    {
        Storage::fake('local');
        [$patient, $appointment, $base] = $this->booking();
        $this->postJson($base.'/bank-transfers', ['proof' => UploadedFile::fake()->image('transfer.png'), 'request_key' => (string) Str::uuid(), 'reference' => 'CANCEL-APPROVED'])->assertOk();
        $transfer = PatientBankTransfer::query()->sole();
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->patch(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'approve', 'reason' => 'مطابقة الحوالة'])->assertRedirect();
        $paymentId = $transfer->fresh()->doctor_payment_id;
        $this->get(route('admin.patient-bank-transfers.index', ['status' => 'cancelled']))->assertOk()->assertViewHas('records', fn ($records) => $records->total() === 0);
        $revision = $appointment->fresh()->revision;
        $payload = ['action' => 'cancel', 'revision' => $revision, 'reason' => 'تعذر حضور المريض'];
        $otherPatient = Patient::factory()->bookable()->create();
        $this->actingAs($otherPatient->user, 'sanctum')->patchJson($base, $payload)->assertNotFound();
        $this->assertSame('confirmed', $appointment->fresh()->status);

        $this->actingAs($patient->user, 'sanctum')->patchJson($base, $payload)->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.paid_minor', 5000)
            ->assertJsonPath('data.remaining_minor', 0)
            ->assertJsonPath('data.amount_due_minor', 0)
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.bank_transfer.status', 'approved')
            ->assertJsonPath('data.change.reason', 'تعذر حضور المريض');

        $this->patchJson($base, $payload)->assertConflict();
        $this->postJson($base.'/bank-transfers', ['proof' => UploadedFile::fake()->image('extra.png'), 'request_key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('doctor_payments', 1);
        $this->assertDatabaseHas('doctor_payments', ['id' => $paymentId, 'kind' => 'payment', 'amount_minor' => 5000]);
        $this->assertDatabaseHas('patient_bank_transfers', ['id' => $transfer->id, 'status' => 'approved', 'doctor_payment_id' => $paymentId]);
        $this->assertSame(1, $appointment->events()->where('action', 'cancelled')->count());
        Storage::disk('local')->assertExists($transfer->proof['path']);
        $this->getJson('/api/v1/patients/'.$patient->public_id.'/appointments/'.$appointment->id.'/bank-transfers/'.$transfer->id.'/proof')->assertOk();

        $this->actingAs($admin, 'admin')->get(route('admin.patient-bank-transfers.index', ['status' => 'cancelled']))->assertOk()
            ->assertViewHas('records', fn ($records) => $records->modelKeys() === [$transfer->id])
            ->assertSee('موعد ملغى')->assertSee('تعذر حضور المريض')
            ->assertSee('إلغاء الموعد لا ينفذ استردادًا ماليًا. تابع الدفعة يدويًا وفق السياسة المعتمدة.');
    }

    public function test_rejection_preserves_proof_and_allows_a_corrected_submission_without_credit(): void
    {
        Storage::fake('local');
        [$patient, $appointment, $base] = $this->booking(true);
        $this->postJson($base.'/bank-transfers', ['proof' => UploadedFile::fake()->image('proof.jpg'), 'request_key' => (string) Str::uuid()])->assertOk();
        $transfer = PatientBankTransfer::query()->sole();
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->patch(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'reject', 'reason' => 'المرجع غير واضح'])->assertRedirect();
        $this->actingAs($patient->user, 'sanctum')->getJson($base)->assertOk()
            ->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('data.bank_transfer.status', 'rejected')
            ->assertJsonPath('data.bank_transfer.review_reason', 'المرجع غير واضح')
            ->assertJsonPath('data.hold_expires_at', '2026-12-02T07:00:00.000000Z')
            ->assertJsonPath('data.payment_pending', false)
            ->assertJsonPath('data.paid_minor', 0)
            ->assertJsonPath('data.remaining_minor', 25000);
        $this->postJson($base.'/bank-transfers', ['proof' => UploadedFile::fake()->image('corrected.jpg'), 'request_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.bank_transfer.status', 'pending');
        $latest = PatientBankTransfer::latest('id')->firstOrFail();
        $this->actingAs($admin, 'admin')->patch(route('admin.patient-bank-transfers.update', $latest), ['action' => 'approve', 'reason' => 'مطابقة تجريبية'])->assertRedirect();
        $this->patch(route('admin.patient-bank-transfers.update', $latest), ['action' => 'approve', 'reason' => 'محاولة اعتماد مكررة'])->assertConflict();
        $this->actingAs($patient->user, 'sanctum')->getJson($base)->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.bank_transfer.id', $latest->id)
            ->assertJsonPath('data.bank_transfer.status', 'approved')
            ->assertJsonPath('data.payment_pending', false)
            ->assertJsonPath('data.paid_minor', 5000)
            ->assertJsonPath('data.remaining_minor', 20000)
            ->assertJsonPath('data.amount_due_minor', 0);
        $this->assertSame('rejected', $transfer->fresh()->status);
        $this->assertSame(1, $appointment->events()->where('action', 'bank_transfer_approved')->count());
        $this->assertSame(5000, $appointment->fresh()->test_paid_minor);
        $this->assertDatabaseCount('doctor_payments', 0);
        $this->assertCount(2, Storage::disk('local')->allFiles('patient-bank-transfers'));
    }

    public function test_other_patient_and_doctor_cannot_read_or_review_the_transfer(): void
    {
        Storage::fake('local');
        [$patient, $appointment, $base] = $this->booking();
        $proof = UploadedFile::fake()->image('proof.png');
        $this->postJson($base.'/bank-transfers', ['proof' => $proof, 'request_key' => (string) Str::uuid()])->assertOk();
        $transfer = PatientBankTransfer::query()->sole();
        $this->actingAs(Patient::factory()->create()->user, 'sanctum')->getJson($base.'/bank-transfers/'.$transfer->id.'/proof')->assertNotFound();
        $this->postJson($base.'/bank-transfers', ['proof' => $proof, 'request_key' => (string) Str::uuid()])->assertNotFound();
        $this->getJson(route('admin.patient-bank-transfers.proof', $transfer))->assertUnauthorized();
        $this->patchJson(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'approve', 'reason' => 'غير مصرح'])->assertUnauthorized();
        $this->actingAs(Admin::factory()->inactive()->create(), 'admin')->get(route('admin.patient-bank-transfers.index'))->assertForbidden();
    }

    public function test_upload_validates_file_and_never_approves_a_cancelled_or_expired_appointment(): void
    {
        Storage::fake('local');
        [$patient, $appointment, $base] = $this->booking();
        $this->postJson($base.'/bank-transfers', [])->assertUnprocessable()->assertJsonValidationErrors(['proof', 'request_key']);
        $this->postJson($base.'/bank-transfers', ['proof' => UploadedFile::fake()->create('proof.html', 1, 'text/html'), 'request_key' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('proof');
        $this->postJson($base.'/bank-transfers', ['proof' => UploadedFile::fake()->image('proof.png')->size(5121), 'request_key' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('proof');
        $this->postJson($base.'/bank-transfers', ['proof' => UploadedFile::fake()->image('proof.png'), 'request_key' => (string) Str::uuid()])->assertOk();
        $transfer = PatientBankTransfer::query()->sole();
        $appointment->update(['status' => 'cancelled']);
        $this->actingAs(Admin::factory()->create(), 'admin')->patch(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'approve', 'reason' => 'غير صالح'])->assertConflict();
        $this->assertDatabaseCount('doctor_payments', 0);
        $this->assertSame('pending', $transfer->fresh()->status);
        $this->assertSame(0, $appointment->fresh()->test_paid_minor);
    }

    public function test_bank_details_are_never_fabricated_in_production(): void
    {
        app()->detectEnvironment(fn (): string => 'production');
        config(['patient.bank_transfer.bank_name' => null, 'patient.bank_transfer.account_holder' => null, 'patient.bank_transfer.account_number' => null, 'patient.bank_transfer.iban' => null]);
        $details = PatientBankTransferService::bankDetails();
        $this->assertFalse($details['available']);
        $this->assertFalse($details['is_demo']);
        $this->assertNull($details['account_number']);
    }

    public function test_expired_proof_cannot_confirm_or_reopen_a_released_booking(): void
    {
        Storage::fake('local');
        [$patient, $appointment, $base] = $this->booking();
        config(['patient.bank_transfer.review_hours' => 1]);
        $pdf = UploadedFile::fake()->createWithContent('transfer.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        $this->postJson($base.'/bank-transfers', ['proof' => $pdf, 'request_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.bank_transfer.mime_type', 'application/pdf');
        $transfer = PatientBankTransfer::query()->sole();
        $deadline = $appointment->fresh()->hold_expires_at;
        $this->travel(61)->minutes();
        $this->actingAs(Admin::factory()->create(), 'admin')->patch(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'approve', 'reason' => 'انتهت المهلة'])->assertConflict();
        $this->patch(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'reject', 'reason' => 'تحتاج مراجعة مالية مستقلة'])->assertRedirect();
        $this->assertTrue($appointment->fresh()->hold_expires_at->equalTo($deadline));
        $this->actingAs($patient->user, 'sanctum')->getJson($base)->assertOk()->assertJsonPath('data.status', 'expired');
        $this->assertDatabaseCount('doctor_payments', 0);
    }
}
