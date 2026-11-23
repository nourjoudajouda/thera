<?php

namespace Tests\Feature;

use App\Models\DoctorAppointment;
use App\Models\DoctorPayment;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\DoctorVisit;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use App\Notifications\FacilityAppointmentChanged;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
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

    private function assertJourneyState(string $state, int $waiting): void
    {
        $reception = $this->get(route('facility.reception.index'))->assertOk();
        $dashboard = $this->get(route('facility.dashboard'))->assertOk();

        $this->assertSame($state, $reception->viewData('appointments')->sole()->reception_state);
        $dashboard->assertSee(__("facility.reception.states.{$state}"));
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$reception->getContent());
        $xpath = new \DOMXPath($dom);
        foreach (['//table[contains(@class, "fq-table")]//span[contains(@class, "fq-state-")]', '//article[contains(@class, "fq-mobile-card")]/header/span[contains(@class, "fq-state-")]'] as $selector) {
            $badges = $xpath->query($selector);
            $this->assertSame(1, $badges->length);
            $this->assertSame(__("facility.reception.states.{$state}"), trim($badges->item(0)->textContent));
        }
        $this->assertSame($waiting, $reception->viewData('summary')['waiting']);
        $this->assertSame($state === 'completed' ? 1 : 0, $reception->viewData('summary')['completed']);
        $this->assertSame($state === 'in_visit' ? 1 : 0, $reception->viewData('summary')['in_visit']);
        foreach ($reception->viewData('summary') as $key => $count) {
            $this->assertSame($count, $dashboard->viewData('counts')[$key], $key);
        }
    }
}
