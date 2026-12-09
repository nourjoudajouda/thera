<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DoctorAppointment;
use App\Models\DoctorPayment;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\DoctorVisit;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use App\Models\Patient;
use App\Models\PatientBankTransfer;
use App\Notifications\FacilityAppointmentChanged;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FacilityPatientJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    #[TestWith(['ar', 'rtl'])]
    #[TestWith(['en', 'ltr'])]
    public function test_booking_arrival_collection_visit_and_audited_printing_form_one_localized_journey(string $locale, string $direction): void
    {
        Mail::fake();
        Notification::fake();
        $day = CarbonImmutable::parse('2026-11-22 08:00', config('thera.schedule_timezone'));
        $this->travelTo($day);
        $service = DoctorService::factory()->create(['name' => 'Consultation', 'price_minor' => 10000, 'currency' => 'JOD', 'duration_minutes' => 30, 'is_active' => true]);
        $membership = $service->doctorFacility;
        $membership->facility->update(['is_active' => true, 'bookings_enabled' => true]);
        $membership->doctor->update(['verification_status' => 'verified', 'account_preferences' => ['require_collection_before_visit' => true]]);
        $owner = FacilityUser::factory()->create(['facility_id' => $membership->facility_id, 'role' => 'owner']);
        DoctorSchedule::factory()->create([
            'doctor_facility_id' => $membership->id,
            'periods' => [['weekday' => $day->dayOfWeek, 'start' => '09:00', 'end' => '12:00', 'breaks' => [], 'service_ids' => [$service->id]]],
            'is_active' => true,
        ]);
        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => $locale]);
        $this->get(route('facility.appointments.index'))->assertOk()->assertSee('lang="'.$locale.'" dir="'.$direction.'"', false);
        $this->postJson(route('facility.appointments.store'), [
            'doctor_service_id' => $service->id, 'date' => $day->toDateString(), 'time' => '09:00',
            'patient_mode' => 'new_thera', 'patient_name' => 'Journey Patient', 'patient_phone' => '+962790111333',
            'patient_email' => 'journey@example.test', 'request_key' => (string) Str::uuid(),
        ])->assertOk();
        $appointment = DoctorAppointment::sole();
        $this->assertJourneyState('not_arrived', 0);

        $this->patchJson(route('facility.appointments.status', $appointment), ['revision' => $appointment->revision, 'action' => 'arrived'])->assertOk();
        $this->assertJourneyState('waiting_payment', 1);
        $this->postJson(route('facility.reception.queue.store', $appointment), ['revision' => $appointment->fresh()->revision])->assertUnprocessable();
        foreach ([1, 2] as $paymentNumber) {
            $response = $this->postJson(route('facility.collections.store', $appointment), [
                'revision' => $appointment->fresh()->revision, 'amount' => '5.000', 'method' => 'cash', 'request_key' => (string) Str::uuid(),
            ])->assertOk();
            $this->get($response->json('receipt_url'))->assertOk()
                ->assertSee('lang="'.$locale.'" dir="'.$direction.'"', false)
                ->assertSee('Journey Patient')->assertSee('5.000');
            $this->assertJourneyState($paymentNumber === 1 ? 'waiting_payment' : 'ready', 1);
        }
        $this->assertSame(0, $appointment->fresh()->loadSum('payments as paid_minor', 'amount_minor')->remainingMinor());
        $this->assertSame(10000, (int) DoctorPayment::sum('amount_minor'));
        $this->postJson(route('facility.reception.queue.store', $appointment), ['revision' => $appointment->fresh()->revision])->assertOk();
        $this->assertJourneyState('called', 1);

        $this->actingAs($membership->doctor->fresh(), 'doctor')
            ->postJson(route('doctor.clinical.visits.start', $appointment), ['revision' => $appointment->fresh()->revision])->assertOk();
        $visit = DoctorVisit::sole();
        $this->actingAs($owner, 'facility');
        $this->assertJourneyState('in_visit', 0);
        $this->get(route('facility.documents.visits.print', $visit))->assertConflict();
        $this->actingAs($membership->doctor->fresh(), 'doctor')
            ->putJson(route('doctor.clinical.visits.update', $visit), ['revision' => $visit->revision, 'intent' => 'close', 'assessment' => 'Saved clinical assessment'])->assertOk();
        $this->actingAs($owner, 'facility');
        $this->assertJourneyState('completed', 0);
        $this->get(route('facility.documents.visits.print', $visit))->assertOk()
            ->assertSee('lang="'.$locale.'" dir="'.$direction.'"', false)
            ->assertSee('Saved clinical assessment')->assertSee('Journey Patient');
        $this->postJson(route('facility.documents.visits.print.store', $visit))->assertOk();

        $this->assertSame('completed', $appointment->fresh()->status);
        $this->assertDatabaseCount('doctor_payments', 2);
        $this->assertDatabaseHas('facility_document_prints', ['facility_user_id' => $owner->id, 'document_id' => $visit->id, 'action' => FacilityDocumentPrint::ACTION_PRINT_REQUESTED]);
        $this->assertDatabaseHas('doctor_appointment_events', ['doctor_appointment_id' => $appointment->id, 'actor_facility_user_id' => $owner->id, 'action' => 'payment_recorded']);
        $this->assertDatabaseHas('doctor_appointment_events', ['doctor_appointment_id' => $appointment->id, 'actor_doctor_id' => $membership->doctor_id, 'action' => 'visit_completed']);
        Notification::assertSentTo($membership->doctor, FacilityAppointmentChanged::class);
        Mail::assertNothingSent();
    }

    public function test_patient_bank_deposit_arrival_collection_and_closed_visit_stay_consistent_across_roles(): void
    {
        Mail::fake();
        Notification::fake();
        Storage::fake('local');
        $day = CarbonImmutable::parse('2026-12-03 08:00', config('thera.schedule_timezone'));
        $this->travelTo($day);
        config(['patient.development_payments' => false, 'patient.bank_transfer.enabled' => true]);
        $patient = Patient::factory()->bookable()->create();
        $service = DoctorService::factory()->create(['name' => 'Journey consultation', 'price_minor' => 25000, 'currency' => 'JOD', 'duration_minutes' => 30, 'is_active' => true]);
        $membership = $service->doctorFacility;
        $membership->facility->update(['is_active' => true, 'bookings_enabled' => true]);
        $membership->doctor->forceFill(['verification_status' => 'verified', 'account_preferences' => ['payment_policy' => ['type' => 'percentage', 'deposit_percent' => 20, 'remaining_timing' => 'before_visit', 'allow_early_payment' => true]]])->save();
        $owner = FacilityUser::factory()->create(['facility_id' => $membership->facility_id, 'role' => 'owner']);
        $admin = Admin::factory()->create();
        DoctorSchedule::factory()->create([
            'doctor_facility_id' => $membership->id,
            'periods' => [['weekday' => $day->dayOfWeek, 'start' => '09:00', 'end' => '12:00', 'breaks' => [], 'service_ids' => [$service->id]]],
            'is_active' => true,
        ]);
        $appointmentsUrl = '/api/v1/patients/'.$patient->public_id.'/appointments';
        $booking = $this->actingAs($patient->user, 'sanctum')->postJson($appointmentsUrl, [
            'doctor_service_id' => $service->id, 'date' => $day->toDateString(), 'time' => '09:00', 'request_key' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.status', 'pending_payment')->assertJsonPath('data.required_minor', 5000);
        $appointment = DoctorAppointment::findOrFail($booking->json('data.id'));
        $appointmentUrl = $appointmentsUrl.'/'.$appointment->id;
        $this->postJson($appointmentUrl.'/bank-transfers', [
            'proof' => UploadedFile::fake()->image('journey-deposit.png'), 'reference' => 'JOURNEY-DEPOSIT', 'request_key' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.payment_pending', true)->assertJsonPath('data.paid_minor', 0);
        $transfer = PatientBankTransfer::sole();
        $this->actingAs($admin, 'admin')->patch(route('admin.patient-bank-transfers.update', $transfer), ['action' => 'approve', 'reason' => 'Automated journey deposit verification'])->assertRedirect();
        $this->actingAs($patient->user, 'sanctum')->getJson($appointmentUrl)->assertOk()
            ->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.queue_state', 'not_arrived')
            ->assertJsonPath('data.paid_minor', 5000)->assertJsonPath('data.remaining_minor', 20000);
        $this->actingAs($owner, 'facility');
        $this->assertJourneyState('not_arrived', 0);

        $this->actingAs($patient->user, 'sanctum')->postJson($appointmentUrl.'/check-in', ['code' => $membership->facility->checkInCode()])
            ->assertOk()->assertJsonPath('data.queue_state', 'waiting_payment')->assertJsonPath('data.amount_due_minor', 20000);
        $this->postJson($appointmentUrl.'/check-in', ['code' => $membership->facility->checkInCode()])->assertOk();
        $this->assertSame(1, $appointment->events()->where('action', 'arrived')->count());
        $this->actingAs($owner, 'facility');
        $this->assertJourneyState('waiting_payment', 1);
        $this->postJson(route('facility.reception.queue.store', $appointment), ['revision' => $appointment->fresh()->revision])->assertUnprocessable();
        $this->actingAs($membership->doctor, 'doctor')->postJson(route('doctor.clinical.visits.start', $appointment), ['revision' => $appointment->fresh()->revision])->assertUnprocessable();
        $this->assertDatabaseCount('doctor_visits', 0);

        $collectionPayload = ['revision' => $appointment->fresh()->revision, 'amount' => '20.000', 'method' => 'cash', 'request_key' => (string) Str::uuid()];
        $receipt = $this->actingAs($owner, 'facility')->postJson(route('facility.collections.store', $appointment), $collectionPayload)->assertOk();
        $this->postJson(route('facility.collections.store', $appointment), $collectionPayload)->assertOk();
        $this->get($receipt->json('receipt_url'))->assertOk()->assertSee('20.000')->assertSee($patient->name);
        $this->assertJourneyState('ready', 1);
        $this->assertDatabaseCount('doctor_payments', 2);
        $this->assertSame(25000, (int) DoctorPayment::sum('amount_minor'));
        $this->assertSame(20000, (int) DoctorPayment::where('facility_user_id', $owner->id)->sum('amount_minor'));
        $this->actingAs($patient->user, 'sanctum')->getJson($appointmentUrl)->assertOk()
            ->assertJsonPath('data.queue_state', 'ready')->assertJsonPath('data.ahead', 0)
            ->assertJsonPath('data.paid_minor', 25000)->assertJsonPath('data.remaining_minor', 0);
        $finance = $this->actingAs($membership->doctor, 'doctor')->get(route('doctor.finance.collections', ['date' => $day->toDateString()]))->assertOk();
        $this->assertSame(5000, (int) $finance->viewData('appointments')->sole()->thera_paid_minor);
        $this->postJson(route('doctor.clinical.visits.start', $appointment), ['revision' => $appointment->fresh()->revision])->assertUnprocessable();

        $this->actingAs($owner, 'facility')->postJson(route('facility.reception.queue.store', $appointment), ['revision' => $appointment->fresh()->revision])->assertOk();
        $this->assertJourneyState('called', 1);
        $this->actingAs($patient->user, 'sanctum')->getJson($appointmentUrl)->assertOk()->assertJsonPath('data.queue_state', 'called');
        $this->actingAs($membership->doctor, 'doctor')->postJson(route('doctor.clinical.visits.start', $appointment), ['revision' => $appointment->fresh()->revision])->assertOk();
        $visit = DoctorVisit::sole();
        $this->actingAs($owner, 'facility');
        $this->assertJourneyState('in_visit', 0);
        $this->actingAs($patient->user, 'sanctum')->getJson($appointmentUrl)->assertOk()->assertJsonPath('data.queue_state', 'in_visit');
        $recordUrl = '/api/v1/patients/'.$patient->public_id.'/records/visit/'.$visit->id;
        $this->getJson($recordUrl)->assertNotFound();
        $this->actingAs($membership->doctor, 'doctor')->putJson(route('doctor.clinical.visits.update', $visit), [
            'revision' => $visit->revision, 'intent' => 'close', 'assessment' => 'Automated journey verification only.',
        ])->assertOk();
        $this->actingAs($owner, 'facility');
        $this->assertJourneyState('completed', 0);
        $this->actingAs($patient->user, 'sanctum')->getJson($appointmentUrl)->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.paid_minor', 25000)->assertJsonPath('data.remaining_minor', 0);
        $this->getJson($recordUrl)->assertOk()->assertJsonPath('data.content.assessment', 'Automated journey verification only.');
        $this->assertDatabaseCount('doctor_visits', 1);
        $this->assertSame('completed', $visit->fresh()->status);
        $this->assertDatabaseHas('doctor_appointment_events', ['doctor_appointment_id' => $appointment->id, 'actor_facility_user_id' => $owner->id, 'action' => 'payment_recorded']);
        $this->assertDatabaseHas('doctor_appointment_events', ['doctor_appointment_id' => $appointment->id, 'actor_doctor_id' => $membership->doctor_id, 'action' => 'visit_completed']);
        Mail::assertNothingSent();
    }

    private function assertJourneyState(string $state, int $waiting): void
    {
        $reception = $this->get(route('facility.reception.index'))->assertOk();
        $dashboard = $this->get(route('facility.dashboard'))->assertOk();

        $this->assertSame($state, $reception->viewData('appointments')->sole()->reception_state);
        $dashboard->assertSee(__("facility.reception.states.{$state}"));
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$reception->getContent());
        $xpath = new \DOMXPath($dom);
        $badges = $xpath->query('//table[contains(@class, "fq-table")]//span[contains(@class, "fq-state-")]');
        $this->assertSame(1, $badges->length);
        $this->assertSame(__("facility.reception.states.{$state}"), trim($badges->item(0)->textContent));
        $this->assertSame(0, $xpath->query('//article[contains(@class, "fq-mobile-card")]')->length);
        $this->assertSame($waiting, $reception->viewData('summary')['waiting']);
        $this->assertSame($state === 'completed' ? 1 : 0, $reception->viewData('summary')['completed']);
        $this->assertSame($state === 'in_visit' ? 1 : 0, $reception->viewData('summary')['in_visit']);
        foreach ($reception->viewData('summary') as $key => $count) {
            $this->assertSame($count, $dashboard->viewData('counts')[$key], $key);
        }
    }
}
