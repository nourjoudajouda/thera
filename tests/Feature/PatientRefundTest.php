<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DoctorAppointment;
use App\Models\DoctorPatient;
use App\Models\DoctorPayment;
use App\Models\Patient;
use App\Models\PatientBankTransfer;
use App\Models\PatientRefund;
use Database\Seeders\PatientRefundDemoSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PatientRefundTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array{Patient, DoctorAppointment, PatientBankTransfer, Admin, string} */
    private function cancelledTransfer(): array
    {
        Storage::fake('local');
        $patient = Patient::factory()->bookable()->create();
        $appointment = DoctorAppointment::factory()->create(['status' => 'cancelled', 'price_minor' => 25000, 'currency' => 'JOD', 'is_test' => false]);
        $appointment->update(['doctor_patient_id' => DoctorPatient::factory()->create(['doctor_id' => $appointment->doctor_id, 'patient_id' => $patient->id])->id]);
        $payment = DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'doctor_id' => $appointment->doctor_id, 'amount_minor' => 5000, 'method' => 'bank_transfer', 'currency' => 'JOD']);
        $admin = Admin::factory()->create();
        $transfer = PatientBankTransfer::factory()->create(['doctor_appointment_id' => $appointment->id, 'user_id' => $patient->user_id, 'status' => 'approved', 'doctor_payment_id' => $payment->id, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
        $base = '/api/v1/patients/'.$patient->public_id.'/appointments/'.$appointment->id.'/refunds';
        $this->actingAs($patient->user, 'sanctum');

        return [$patient, $appointment, $transfer, $admin, $base];
    }

    /** @return array{transfer_id: int, request_key: string, reason: string} */
    private function requestData(PatientBankTransfer $transfer): array
    {
        return ['transfer_id' => $transfer->id, 'request_key' => (string) Str::uuid(), 'reason' => 'طلب إعادة دفعة الموعد الملغى'];
    }

    public function test_partial_refund_is_separate_from_approval_and_completion_retries_never_duplicate_money(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        $data = $this->requestData($transfer);
        $id = $this->postJson($base, $data)->assertOk()->assertJsonPath('data.0.status', 'pending')->json('data.0.id');
        $this->postJson($base, $data)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson($base, $this->requestData($transfer))->assertConflict();
        $refund = PatientRefund::findOrFail($id);
        $url = route('admin.patient-refunds.update', $refund);
        $this->actingAs($admin, 'admin')->patch($url, ['action' => 'approve', 'revision' => 1, 'amount' => '3.125', 'reason' => 'استرداد جزئي معتمد'])->assertRedirect();
        $this->assertDatabaseCount('doctor_payments', 1);
        $this->assertSame(5000, (int) $appointment->payments()->sum('amount_minor'));
        $this->get(route('admin.patient-refunds.index', ['status' => 'approved']))->assertOk()->assertSee('معتمد بانتظار التحويل')->assertSee('refund-complete-'.$id);
        $proof = UploadedFile::fake()->image('refund.png');
        $completion = ['action' => 'complete', 'revision' => 2, 'request_key' => (string) Str::uuid(), 'reference' => 'REFUND-TEST-001', 'transferred' => '1', 'proof' => $proof];
        $this->patch($url, $completion)->assertRedirect();
        $this->patch($url, $completion)->assertRedirect();
        $this->patch($url, [...$completion, 'reference' => 'DIFFERENT'])->assertConflict();
        $this->assertDatabaseCount('doctor_payments', 2);
        $this->assertDatabaseHas('doctor_payments', ['id' => $transfer->doctor_payment_id, 'kind' => 'payment', 'amount_minor' => 5000]);
        $this->assertDatabaseHas('doctor_payments', ['kind' => 'refund', 'amount_minor' => -3125, 'doctor_appointment_id' => $appointment->id]);
        $this->assertSame(1875, (int) $appointment->payments()->sum('amount_minor'));
        $this->assertSame(1875, (int) $appointment->platformPayments()->sum('amount_minor'));
        $this->assertSame(1, $appointment->events()->where('action', 'refund_completed')->count());
        $refund->refresh();
        Storage::disk('local')->assertExists($refund->proof['path']);
        $this->assertCount(1, Storage::disk('local')->allFiles('patient-refunds'));
        $this->actingAs($patient->user, 'sanctum')->getJson($base)->assertOk()->assertJsonPath('data.0.status', 'completed')->assertJsonPath('data.0.amount_minor', 3125)->assertJsonPath('transfers.0.available_minor', 1875)->assertJsonPath('transfers.0.can_request', true)->assertJsonMissingPath('data.0.proof')->assertJsonMissingPath('data.0.request_key');
        $this->get($base.'/'.$id.'/proof')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($base, $this->requestData($transfer))->assertOk()->assertJsonPath('data.0.amount_minor', 1875);
    }

    public function test_rejection_keeps_money_unchanged_and_allows_a_new_request_with_reason_history(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        $id = $this->postJson($base, $this->requestData($transfer))->assertOk()->json('data.0.id');
        $this->actingAs($admin, 'admin')->patch(route('admin.patient-refunds.update', $id), ['action' => 'reject', 'revision' => 1, 'reason' => 'يلزم تأكيد بيانات المستفيد'])->assertRedirect();
        $this->actingAs($patient->user, 'sanctum')->getJson($base)->assertOk()->assertJsonPath('data.0.review_reason', 'يلزم تأكيد بيانات المستفيد')->assertJsonPath('data.0.status', 'rejected');
        $this->postJson($base, $this->requestData($transfer))->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseCount('doctor_payments', 1);
    }

    public function test_amount_revision_and_proof_validation_prevent_early_or_excessive_refunds(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        $this->postJson($base, [])->assertUnprocessable()->assertJsonValidationErrors(['transfer_id', 'request_key', 'reason']);
        $id = $this->postJson($base, $this->requestData($transfer))->assertOk()->json('data.0.id');
        $url = route('admin.patient-refunds.update', $id);
        $this->actingAs($admin, 'admin')->patchJson($url, ['action' => 'approve', 'revision' => 1, 'amount' => '5.001', 'reason' => 'اختبار حد المبلغ'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->patchJson($url, ['action' => 'approve', 'revision' => 1, 'amount' => '0.000', 'reason' => 'اختبار الصفر'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $completion = ['action' => 'complete', 'revision' => 1, 'request_key' => (string) Str::uuid(), 'reference' => 'TEST', 'transferred' => '1', 'proof' => UploadedFile::fake()->image('refund.png')];
        $this->patch($url, $completion)->assertConflict();
        $this->patchJson($url, ['action' => 'approve', 'revision' => 99, 'amount' => '5.000', 'reason' => 'طلب قديم'])->assertConflict();
        $this->patch($url, ['action' => 'approve', 'revision' => 1, 'amount' => '5.000', 'reason' => 'استرداد كامل'])->assertRedirect();
        $this->patchJson($url, ['action' => 'complete', 'revision' => 2])->assertUnprocessable()->assertJsonValidationErrors(['reference', 'request_key', 'proof', 'transferred']);
        $this->patchJson($url, [...$completion, 'revision' => 2, 'proof' => UploadedFile::fake()->create('bad.html', 1, 'text/html')])->assertUnprocessable()->assertJsonValidationErrors('proof');
        $this->assertDatabaseCount('doctor_payments', 1);
        $this->assertSame([], Storage::disk('local')->allFiles('patient-refunds'));
        $this->assertDatabaseHas('patient_refunds', ['id' => $id, 'status' => 'approved', 'revision' => 2]);
    }

    public function test_patient_and_inactive_admin_cannot_access_or_change_another_patients_refund(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        $id = $this->postJson($base, $this->requestData($transfer))->assertOk()->json('data.0.id');
        $other = Patient::factory()->bookable()->create();
        $this->actingAs($other->user, 'sanctum')->getJson($base)->assertNotFound();
        $this->postJson($base, $this->requestData($transfer))->assertNotFound();
        $this->getJson($base.'/'.$id.'/proof')->assertNotFound();
        $inactive = Admin::factory()->inactive()->create();
        $this->actingAs($inactive, 'admin')->get(route('admin.patient-refunds.index'))->assertForbidden();
        $this->patch(route('admin.patient-refunds.update', $id), ['action' => 'approve', 'revision' => 1, 'amount' => '5.000', 'reason' => 'غير مصرح'])->assertForbidden();
        $this->get(route('admin.patient-refunds.proof', $id))->assertForbidden();
        $this->assertDatabaseHas('patient_refunds', ['id' => $id, 'status' => 'pending', 'revision' => 1]);
    }

    public function test_confirmed_appointment_and_reversed_payment_have_no_refundable_balance(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        $appointment->update(['status' => 'confirmed']);
        $this->postJson($base, $this->requestData($transfer))->assertConflict();
        $appointment->update(['status' => 'cancelled']);
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'doctor_id' => $appointment->doctor_id, 'kind' => 'reversal', 'amount_minor' => -5000, 'reversal_of_id' => $transfer->doctor_payment_id]);
        $this->postJson($base, $this->requestData($transfer))->assertConflict();
        $this->assertDatabaseCount('patient_refunds', 0);
    }

    public function test_open_refund_blocks_reversing_the_original_collection(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        $this->postJson($base, $this->requestData($transfer))->assertOk();
        $this->actingAs($appointment->doctor, 'doctor')->postJson(route('doctor.finance.reverse', $transfer->doctor_payment_id), ['revision' => $appointment->revision, 'request_key' => (string) Str::uuid(), 'reason' => 'محاولة عكس دفعة لها استرداد'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertDatabaseCount('doctor_payments', 1);
    }

    public function test_full_refund_exhausts_only_the_central_transfer_and_preserves_facility_collection(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'doctor_id' => $appointment->doctor_id, 'amount_minor' => 20000, 'method' => 'cash']);
        $id = $this->postJson($base, $this->requestData($transfer))->assertOk()->json('data.0.id');
        $url = route('admin.patient-refunds.update', $id);
        $this->actingAs($admin, 'admin')->patch($url, ['action' => 'approve', 'revision' => 1, 'amount' => '5.000', 'reason' => 'استرداد كامل للحوالة المركزية'])->assertRedirect();
        $this->patch($url, ['action' => 'complete', 'revision' => 2, 'request_key' => (string) Str::uuid(), 'reference' => 'FULL-REFUND', 'transferred' => '1', 'proof' => UploadedFile::fake()->image('refund.png')])->assertRedirect();
        $this->actingAs($patient->user, 'sanctum')->getJson($base)->assertOk()->assertJsonPath('transfers.0.available_minor', 0)->assertJsonPath('transfers.0.can_request', false);
        $this->postJson($base, $this->requestData($transfer))->assertConflict();
        $this->getJson(str_replace('/refunds', '', $base))->assertOk()->assertJsonPath('data.paid_minor', 20000)->assertJsonPath('data.refunded_minor', 5000)->assertJsonPath('data.remaining_minor', 0);
        $this->assertSame(0, (int) $appointment->platformPayments()->sum('amount_minor'));
        $this->assertSame(20000, (int) $appointment->payments()->where('method', 'cash')->sum('amount_minor'));
        $refundPayment = $appointment->payments()->where('kind', 'refund')->sole();
        $this->assertNull($refundPayment->transfer_proof);
        $this->actingAs($appointment->doctor, 'doctor')->get(route('doctor.finance.receipt', $refundPayment))->assertOk()->assertSee('استرداد موثق')->assertSee('إدارة ثيرا');
        $other = Patient::factory()->bookable()->create();
        $this->actingAs($other->user, 'sanctum')->getJson($base.'/'.$id.'/proof')->assertNotFound();
    }

    public function test_admin_can_open_request_but_request_keys_cannot_be_reused_for_other_reasons(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        $data = $this->requestData($transfer);
        $this->actingAs($admin, 'admin')->post(route('admin.patient-refunds.store'), $data)->assertRedirect(route('admin.patient-refunds.index'));
        $this->post(route('admin.patient-refunds.store'), [...$data, 'reason' => 'سبب مختلف'])->assertConflict();
        $this->assertDatabaseCount('patient_refunds', 1);
        $this->get(route('admin.patient-refunds.index'))->assertOk()->assertSee('refund-decision-')->assertSee('استردادات المرضى');
        $this->assertDatabaseHas('patient_refunds', ['requested_by_admin' => $admin->id, 'requested_by' => null]);
    }

    public function test_test_transfer_refund_never_creates_a_real_payment(): void
    {
        [$patient, $appointment, $transfer, $admin, $base] = $this->cancelledTransfer();
        $appointment->forceFill(['is_test' => true, 'test_paid_minor' => 5000])->save();
        $transfer->update(['doctor_payment_id' => null]);
        $patient->user->update(['email' => 'patient.demo@thera.test']);
        $this->seed(PatientRefundDemoSeeder::class);
        $this->seed(PatientRefundDemoSeeder::class);
        $this->assertDatabaseCount('patient_refunds', 1);
        $id = $this->getJson($base)->assertOk()->json('data.0.id');
        $url = route('admin.patient-refunds.update', $id);
        $this->actingAs($admin, 'admin')->patch($url, ['action' => 'approve', 'revision' => 1, 'amount' => '5.000', 'reason' => 'استرداد تجريبي'])->assertRedirect();
        $this->patch($url, ['action' => 'complete', 'revision' => 2, 'request_key' => (string) Str::uuid(), 'reference' => 'TEST-REFUND', 'transferred' => '1', 'proof' => UploadedFile::fake()->image('refund.png')])->assertRedirect();
        $this->assertDatabaseCount('doctor_payments', 1);
        $this->assertSame(0, $appointment->fresh()->test_paid_minor);
        $this->assertDatabaseHas('patient_refunds', ['id' => $id, 'status' => 'completed', 'doctor_payment_id' => null]);
    }
}
