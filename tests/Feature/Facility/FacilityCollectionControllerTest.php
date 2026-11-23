<?php

namespace Tests\Feature\Facility;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorPayment;
use App\Models\Facility;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FacilityCollectionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_collection_dialog_receipt_and_validation_use_localized_labels(): void
    {
        [$owner, $appointment] = $this->scenario('Patient Jordan');

        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => 'en'])
            ->get(route('facility.collections.index', [...$this->period(), 'appointment' => $appointment->id]))
            ->assertOk()->assertSee('Record new payment')->assertSee('Cash')->assertSee('Amount collected now (JOD)');

        $this->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('0'))
            ->assertUnprocessable()->assertJsonPath('errors.amount.0', 'The collected amount must be greater than zero.');

        $this->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('5.000'))
            ->assertOk()->assertJsonPath('message', 'Collection recorded, receipt issued, and outstanding balance updated.');

        $payment = DoctorPayment::query()->sole();
        $this->get(route('facility.collections.receipt', $payment))
            ->assertOk()->assertSee('<html lang="en" dir="ltr">', false)->assertSee('Receipt')->assertSee('Cash')->assertSee('Print receipt')->assertSee('Patient Jordan');

        $this->assertSame(5000, $payment->amount_minor);
        $this->assertSame(15000, $appointment->fresh()->loadSum('payments as paid_minor', 'amount_minor')->remainingMinor());
    }

    public function test_collections_page_requires_facility_authentication(): void
    {
        $this->get(route('facility.collections.index'))
            ->assertRedirect(route('facility.login'));
    }

    public function test_index_lists_only_current_facility_appointments_and_calculates_ledger_totals(): void
    {
        [$facilityUser, $appointment] = $this->scenario('مريض المركز', 20000);
        DoctorPayment::factory()->create([
            'doctor_appointment_id' => $appointment->id,
            'facility_user_id' => $facilityUser->id,
            'amount_minor' => 5000,
        ]);
        [, $foreignAppointment] = $this->scenario('مريض مركز آخر', 30000);

        $response = $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.collections.index', $this->period()));

        $response
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('التحصيل والمستحقات')
            ->assertSee('مريض المركز')
            ->assertDontSee('مريض مركز آخر')
            ->assertViewHas('appointments', fn ($appointments): bool => $appointments->modelKeys() === [$appointment->id])
            ->assertViewHas('totals', function ($totals): bool {
                return $totals['JOD']['total'] === 20000
                    && $totals['JOD']['paid'] === 5000
                    && $totals['JOD']['remaining'] === 15000;
            })
            ->assertViewHas('openCount', 1);

        $this->assertNotSame($appointment->doctor_facility_id, $foreignAppointment->doctor_facility_id);
    }

    public function test_receptionist_records_collection_with_actor_and_appointment_event(): void
    {
        [$owner, $appointment] = $this->scenario('ليان الخطيب', 20125);
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
        ]);

        $response = $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('10.125'));

        $response
            ->assertOk()
            ->assertJsonPath('refresh', true)
            ->assertJsonStructure(['message', 'url', 'receipt_url']);
        $payment = DoctorPayment::query()->sole();
        $this->assertSame($receptionist->id, $payment->facility_user_id);
        $this->assertSame($appointment->doctor_id, $payment->doctor_id);
        $this->assertSame(10125, $payment->amount_minor);
        $this->assertSame(2, $appointment->fresh()->revision);
        $this->assertDatabaseHas('doctor_appointment_events', [
            'doctor_appointment_id' => $appointment->id,
            'actor_facility_user_id' => $receptionist->id,
            'action' => 'payment_recorded',
        ]);
        $this->actingAs($receptionist, 'facility')
            ->get($response->json('receipt_url'))
            ->assertOk()
            ->assertSee($receptionist->name)
            ->assertSee('10.125');
        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.collections.index', [
                ...$this->period(),
                'appointment' => $appointment->id,
            ]))
            ->assertOk()
            ->assertSee('التحصيل وسجل الدفعات')
            ->assertSee($payment->receiptReference())
            ->assertSee($receptionist->name);
    }

    public function test_bank_transfer_requires_a_private_image_and_only_its_facility_can_view_it(): void
    {
        Storage::fake('local');
        [$facilityUser, $appointment] = $this->scenario('ميساء خليل');

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('5.000', [
                'method' => 'bank_transfer',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('transfer_proof');

        $response = $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('5.000', [
                'method' => 'bank_transfer',
                'transfer_proof' => UploadedFile::fake()->image('bank-transfer.png', 900, 520),
            ]))
            ->assertOk();

        $payment = DoctorPayment::query()->sole();
        $this->assertSame('bank_transfer', $payment->method);
        $this->assertSame('image/png', $payment->transfer_proof['mime_type']);
        Storage::disk('local')->assertExists($payment->transfer_proof['path']);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.collections.transfer-proof', $payment))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        [$foreignFacilityUser] = $this->scenario('مريض مركز مختلف');
        $this->actingAs($foreignFacilityUser, 'facility')
            ->get(route('facility.collections.transfer-proof', $payment))
            ->assertNotFound();

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.collections.index', [
                ...$this->period(),
                'appointment' => $appointment->id,
            ]))
            ->assertOk()
            ->assertSee('صورة الحوالة')
            ->assertSee('fcl-modal-actions', false)
            ->assertSee($response->json('receipt_url'));
    }

    public function test_collections_use_the_branded_pagination_without_unstyled_framework_icons(): void
    {
        [$facilityUser, $appointment] = $this->scenario('المريض الأول');
        DoctorAppointment::factory()->count(20)->create([
            'doctor_id' => $appointment->doctor_id,
            'doctor_facility_id' => $appointment->doctor_facility_id,
            'starts_at' => $appointment->starts_at,
            'ends_at' => $appointment->ends_at,
            'status' => 'confirmed',
            'is_test' => false,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.collections.index', $this->period()))
            ->assertOk()
            ->assertSee('thera-pagination', false)
            ->assertSee('الصفحة التالية')
            ->assertDontSee('Showing 1 to 20');
    }

    public function test_other_facility_cannot_record_or_view_collection(): void
    {
        [$facilityUser, $appointment] = $this->scenario('مريض المركز الأول');
        [$otherFacilityUser] = $this->scenario('مريض المركز الثاني');

        $this->actingAs($otherFacilityUser, 'facility')
            ->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('1.000'))
            ->assertNotFound();

        $this->assertDatabaseEmpty('doctor_payments');

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('1.000'))
            ->assertOk();
        $payment = DoctorPayment::query()->sole();

        $this->actingAs($otherFacilityUser, 'facility')
            ->get(route('facility.collections.receipt', $payment))
            ->assertNotFound();
    }

    public function test_reversal_preserves_original_and_records_a_separate_negative_entry(): void
    {
        [$facilityUser, $appointment] = $this->scenario('سامي يوسف');
        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('5.000'))
            ->assertOk();
        $original = DoctorPayment::query()->sole();

        $response = $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.collections.reverse', $original), [
                'reason' => 'تم تسجيل المبلغ على الموعد الخطأ',
                'revision' => 2,
                'request_key' => (string) Str::uuid(),
            ]);

        $response->assertOk()->assertJsonPath('refresh', true);
        $this->assertSame(5000, $original->fresh()->amount_minor);
        $reversal = $original->reversal()->sole();
        $this->assertSame(-5000, $reversal->amount_minor);
        $this->assertSame($facilityUser->id, $reversal->facility_user_id);
        $this->assertSame(0, (int) $appointment->payments()->sum('amount_minor'));
        $this->assertDatabaseHas('doctor_appointment_events', [
            'doctor_appointment_id' => $appointment->id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'payment_reversed',
        ]);
    }

    public function test_collections_are_visible_to_the_doctor_without_duplicate_payment_records(): void
    {
        [$facilityUser, $appointment] = $this->scenario('هبة عادل');
        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.collections.store', $appointment), $this->paymentPayload('5.000'))
            ->assertOk();

        $payment = DoctorPayment::query()->sole();
        $this->actingAs($appointment->doctor, 'doctor')
            ->get(route('doctor.finance.collections', [
                'date' => $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString(),
                'appointment' => $appointment->id,
            ]))
            ->assertOk()
            ->assertSee('5.000');
        $this->actingAs($appointment->doctor, 'doctor')
            ->get(route('doctor.finance.receipt', $payment))
            ->assertOk()
            ->assertSee($facilityUser->name);
        $this->assertDatabaseCount('doctor_payments', 1);
    }

    /** @return array{FacilityUser, DoctorAppointment} */
    private function scenario(string $patientName, int $priceMinor = 20000): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create([
            'is_active' => true,
            'bookings_enabled' => true,
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facility->id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);
        $appointment = DoctorAppointment::factory()->create([
            'doctor_id' => $membership->doctor_id,
            'doctor_facility_id' => $membership->id,
            'patient_name' => $patientName,
            'price_minor' => $priceMinor,
            'currency' => 'JOD',
            'starts_at' => CarbonImmutable::parse('2026-11-14 09:00', config('thera.schedule_timezone'))->utc(),
            'ends_at' => CarbonImmutable::parse('2026-11-14 09:30', config('thera.schedule_timezone'))->utc(),
            'status' => 'confirmed',
            'source' => DoctorAppointment::SOURCE_FACILITY,
            'revision' => 1,
        ]);

        return [$facilityUser, $appointment];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function paymentPayload(string $amount, array $overrides = []): array
    {
        return array_replace([
            'amount' => $amount,
            'method' => 'cash',
            'revision' => 1,
            'request_key' => (string) Str::uuid(),
        ], $overrides);
    }

    /** @return array<string, string> */
    private function period(): array
    {
        return ['from' => '2026-11-14', 'to' => '2026-11-14'];
    }
}
