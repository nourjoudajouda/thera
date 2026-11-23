<?php

namespace Tests\Feature;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorPatient;
use App\Models\DoctorPayment;
use App\Models\DoctorSchedule;
use App\Models\DoctorScheduleException;
use App\Models\DoctorService;
use App\Models\FacilityUser;
use App\Models\Patient;
use App\Models\PatientNotification;
use App\Notifications\FacilityAppointmentChanged;
use App\Services\Scheduling\DoctorScheduleImpact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FacilityScheduleAppointmentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_save_reports_affected_bookings_and_the_tab_shows_their_financial_impact(): void
    {
        [$owner, $membership, $service, $schedule, $appointment] = $this->scenario();
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'amount_minor' => 5000]);
        $this->actingAs($owner, 'facility')->postJson(route('facility.doctors.schedule.store', $membership), [
            'revision' => 1, 'daily_capacity' => 5, 'is_active' => true, 'periods' => $schedule->periods,
        ])->assertOk()->assertJsonPath('affected_count', 1);

        $this->get(route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']))
            ->assertOk()->assertSee('المواعيد المتأثرة بالدوام والإجازات')->assertSee($appointment->patient_name)
            ->assertSee('5.000')->assertSee('إلغاء موثّق')->assertSee('data-schedule-resolution', false);
        $this->assertSame('confirmed', $appointment->fresh()->status);
    }

    public function test_paid_appointment_can_be_rescheduled_without_changing_price_service_payment_or_patient_notifications(): void
    {
        [$owner, $membership, $service, $schedule, $appointment] = $this->scenario();
        $patient = Patient::factory()->create();
        $file = DoctorPatient::factory()->create(['doctor_id' => $membership->doctor_id, 'patient_id' => $patient->id]);
        $appointment->update(['doctor_patient_id' => $file->id]);
        $payment = DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'amount_minor' => 5000]);
        $beforePayment = $payment->refresh()->getAttributes();
        $beforeNotifications = PatientNotification::query()->count();

        $this->actingAs($owner, 'facility')->postJson($this->endpoint($membership, $appointment), [
            ...$this->payload(), 'action' => 'rescheduled', 'date' => '2026-11-23', 'time' => '10:00',
        ])->assertOk()->assertJsonPath('refresh', true);

        $appointment->refresh();
        $this->assertSame('2026-11-23 10:00', $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y-m-d H:i'));
        $this->assertSame(20000, $appointment->price_minor);
        $this->assertSame($service->id, $appointment->doctor_service_id);
        $this->assertSame($beforePayment, $payment->fresh()->getAttributes());
        $this->assertSame($beforeNotifications + 1, PatientNotification::query()->count());
        $this->assertDatabaseHas('doctor_appointment_events', ['doctor_appointment_id' => $appointment->id, 'actor_facility_user_id' => $owner->id, 'action' => 'rescheduled', 'reason' => 'تغيير ساعات الدوام']);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $membership->doctor_id, 'type' => FacilityAppointmentChanged::class]);
        $this->assertCount(0, app(DoctorScheduleImpact::class)->appointments($membership));
    }

    public function test_cancellation_keeps_payment_and_receipt_and_records_financial_review_and_notifications_once(): void
    {
        [$owner, $membership, , , $appointment] = $this->scenario();
        $patient = Patient::factory()->create();
        $file = DoctorPatient::factory()->create(['doctor_id' => $membership->doctor_id, 'patient_id' => $patient->id]);
        $appointment->update(['doctor_patient_id' => $file->id]);
        $payment = DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'amount_minor' => 7000]);
        $before = $payment->refresh()->getAttributes();
        $this->actingAs($owner, 'facility')->postJson($this->endpoint($membership, $appointment), $this->payload())->assertOk();

        $this->assertSame('cancelled', $appointment->fresh()->status);
        $this->assertSame($before, $payment->fresh()->getAttributes());
        $this->assertDatabaseCount('doctor_payments', 1);
        $event = $appointment->events()->sole();
        $this->assertSame(7000, $event->before['paid_minor']);
        $this->assertSame(7000, $event->after['financial_review_minor']);
        $this->assertCount(1, app(DoctorScheduleImpact::class)->financialReviews($membership));
        $this->get(route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']))
            ->assertOk()->assertSee('مواعيد ملغاة تحتاج مراجعة مالية')->assertSee('7.000')->assertSee('مراجعة التحصيل');
        $this->assertDatabaseHas('patient_notifications', ['patient_id' => $patient->id, 'event_key' => 'appointment:'.$appointment->id.':2']);
        $this->postJson($this->endpoint($membership, $appointment), $this->payload())->assertUnprocessable();
        $this->assertSame(1, $appointment->events()->count());
    }

    #[TestWith(['revision', 7])]
    #[TestWith(['schedule_revision', 7])]
    #[TestWith(['reason', '   '])]
    public function test_stale_or_undocumented_direct_requests_make_no_changes(string $field, mixed $value): void
    {
        [$owner, $membership, , , $appointment] = $this->scenario();
        $this->actingAs($owner, 'facility')->postJson($this->endpoint($membership, $appointment), [...$this->payload(), $field => $value])
            ->assertUnprocessable()->assertJsonValidationErrors($field === 'schedule_revision' ? 'revision' : $field);
        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->assertSame(0, $appointment->events()->count());
    }

    public function test_unauthorized_and_cross_facility_requests_cannot_resolve_appointments(): void
    {
        [$owner, $membership, , , $appointment] = $this->scenario();
        $url = $this->endpoint($membership, $appointment);
        $this->postJson($url, $this->payload())->assertUnauthorized();
        $staff = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist']);
        $this->actingAs($staff, 'facility')->postJson($url, $this->payload())->assertForbidden();
        $otherOwner = FacilityUser::factory()->create();
        $this->actingAs($otherOwner, 'facility')->postJson($url, $this->payload())->assertNotFound();
        $otherAppointment = DoctorAppointment::factory()->create();
        $this->actingAs($owner, 'facility')->postJson($this->endpoint($membership, $otherAppointment), $this->payload())->assertNotFound();
        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->assertSame(0, $appointment->events()->count());
    }

    public function test_new_time_is_rechecked_for_hours_collisions_and_duration_snapshot(): void
    {
        [$owner, $membership, $service, , $appointment] = $this->scenario();
        $service->update(['duration_minutes' => 15]);
        DoctorAppointment::factory()->create([
            'doctor_facility_id' => $membership->id, 'doctor_service_id' => $service->id,
            'starts_at' => CarbonImmutable::parse('2026-11-23 10:00', config('thera.schedule_timezone'))->utc(),
            'ends_at' => CarbonImmutable::parse('2026-11-23 10:30', config('thera.schedule_timezone'))->utc(),
        ]);
        foreach (['09:00', '10:00', '11:45'] as $time) {
            $this->actingAs($owner, 'facility')->postJson($this->endpoint($membership, $appointment), [
                ...$this->payload(), 'action' => 'rescheduled', 'date' => '2026-11-23', 'time' => $time,
            ])->assertUnprocessable()->assertJsonValidationErrors('time');
        }
        $this->assertSame(1, $appointment->fresh()->revision);
        $this->assertSame(0, $appointment->events()->count());
    }

    public function test_breaks_leave_capacity_and_live_payment_holds_are_detected_but_expired_holds_are_ignored(): void
    {
        [, $membership, $service, $schedule, $appointment] = $this->scenario();
        $schedule->update(['periods' => [['weekday' => 1, 'start' => '08:00', 'end' => '12:00', 'breaks' => [['start' => '09:00', 'end' => '09:30']], 'service_ids' => [$service->id]]]]);
        $this->assertCount(1, app(DoctorScheduleImpact::class)->appointments($membership));
        $schedule->update(['periods' => [['weekday' => 1, 'start' => '08:00', 'end' => '12:00', 'breaks' => [], 'service_ids' => [$service->id]]]]);
        $this->assertCount(0, app(DoctorScheduleImpact::class)->appointments($membership));
        DoctorScheduleException::factory()->create(['doctor_schedule_id' => $schedule->id, 'date' => '2026-11-23', 'type' => 'leave']);
        $appointment->forceFill(['status' => 'pending_payment', 'hold_expires_at' => now()->addHour()])->save();
        $this->assertCount(1, app(DoctorScheduleImpact::class)->appointments($membership));
        $appointment->forceFill(['hold_expires_at' => now()->subMinute()])->save();
        $this->assertCount(0, app(DoctorScheduleImpact::class)->appointments($membership));
    }

    public function test_capacity_reduction_and_started_appointments_require_explicit_handling(): void
    {
        [$owner, $membership, $service, $schedule, $appointment] = $this->scenario();
        $schedule->update(['daily_capacity' => 0]);
        $appointment->update(['arrived_at' => now()]);
        $this->actingAs($owner, 'facility')->postJson($this->endpoint($membership, $appointment), $this->payload())->assertUnprocessable();
        $this->assertSame('confirmed', $appointment->fresh()->status);
    }

    public function test_valid_appointment_is_rejected_by_the_resolution_endpoint_and_excess_capacity_is_detected(): void
    {
        [$owner, $membership, $service, $schedule, $appointment] = $this->scenario();
        $schedule->update(['periods' => [['weekday' => 1, 'start' => '08:00', 'end' => '12:00', 'breaks' => [], 'service_ids' => [$service->id]]]]);
        $this->actingAs($owner, 'facility')->postJson($this->endpoint($membership, $appointment), $this->payload())
            ->assertUnprocessable()->assertJsonValidationErrors('action');
        $schedule->update(['daily_capacity' => 0]);
        $this->assertSame('الحجز يتجاوز السعة اليومية الجديدة.', app(DoctorScheduleImpact::class)->appointments($membership)->sole()['reason']);
        $this->assertSame(0, $appointment->events()->count());
    }

    public function test_adding_leave_reports_existing_bookings_without_silently_cancelling_them(): void
    {
        [$owner, $membership, $service, $schedule, $appointment] = $this->scenario();
        $schedule->update(['periods' => [['weekday' => 1, 'start' => '08:00', 'end' => '12:00', 'breaks' => [], 'service_ids' => [$service->id]]]]);
        $this->actingAs($owner, 'facility')->postJson(route('facility.doctors.schedule.exceptions.store', $membership), [
            'revision' => 1, 'date' => '2026-11-23', 'type' => 'leave', 'note' => 'إجازة طارئة',
        ])->assertOk()->assertJsonPath('affected_count', 1);
        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->assertCount(1, app(DoctorScheduleImpact::class)->appointments($membership));
    }

    /** @return array{FacilityUser, DoctorFacility, DoctorService, DoctorSchedule, DoctorAppointment} */
    private function scenario(): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-22 08:00', config('thera.schedule_timezone')));
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $owner->facility->update(['is_active' => true, 'bookings_enabled' => true]);
        $membership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $membership->doctor->update(['verification_status' => 'verified']);
        $service = DoctorService::factory()->create(['doctor_facility_id' => $membership->id, 'duration_minutes' => 30, 'is_active' => true]);
        $schedule = DoctorSchedule::factory()->create(['doctor_facility_id' => $membership->id, 'daily_capacity' => 5, 'periods' => [
            ['weekday' => 1, 'start' => '10:00', 'end' => '12:00', 'breaks' => [], 'service_ids' => [$service->id]],
        ]]);
        $appointment = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'doctor_service_id' => $service->id]);

        return [$owner, $membership, $service, $schedule, $appointment];
    }

    private function endpoint(DoctorFacility $membership, DoctorAppointment $appointment): string
    {
        return route('facility.doctors.schedule.appointments.resolve', [$membership, $appointment]);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return ['revision' => 1, 'schedule_revision' => 1, 'action' => 'cancelled', 'reason' => 'تغيير ساعات الدوام'];
    }
}
