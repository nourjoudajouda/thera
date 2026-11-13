<?php

namespace Tests\Feature;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorPatient;
use App\Models\Facility;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DoctorAppointmentSourceBadgeTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['list'])]
    #[TestWith(['week'])]
    #[TestWith(['details'])]
    public function test_patient_application_bookings_show_the_source_badge(string $view): void
    {
        $appointment = DoctorAppointment::factory()->create(['source' => DoctorAppointment::SOURCE_PATIENT_APP]);
        $this->actingAs($appointment->doctor, 'doctor');
        $this->get($this->url($appointment, $view))->assertOk()->assertSee('من تطبيق المريض')->assertSee('حجزه المريض من تطبيق THERA');
        $this->assertSame('patient_app', $appointment->fresh()->source);
    }

    #[TestWith(['list'])]
    #[TestWith(['week'])]
    #[TestWith(['details'])]
    public function test_a_thera_patient_booked_by_the_doctor_does_not_get_an_application_badge(string $view): void
    {
        $appointment = DoctorAppointment::factory()->create(['source' => 'doctor']);
        $patient = DoctorPatient::factory()->create(['doctor_id' => $appointment->doctor_id, 'patient_id' => Patient::factory()->bookable()->create()->id]);
        $appointment->update(['doctor_patient_id' => $patient->id]);
        $this->actingAs($appointment->doctor, 'doctor');
        $this->get($this->url($appointment, $view))->assertOk()->assertDontSee('من تطبيق المريض');
    }

    public function test_unknown_sources_are_not_mislabelled_and_foreign_app_bookings_are_not_disclosed(): void
    {
        $appointment = DoctorAppointment::factory()->create(['source' => 'external']);
        $this->actingAs($appointment->doctor, 'doctor');
        $this->get($this->url($appointment, 'list'))->assertOk()->assertDontSee('من تطبيق المريض');
        $foreign = DoctorAppointment::factory()->create(['source' => DoctorAppointment::SOURCE_PATIENT_APP, 'patient_name' => 'مريض طبيب آخر']);
        $this->get($this->url($foreign, 'details'))->assertNotFound();
        $this->get($this->url($foreign, 'list'))->assertOk()->assertDontSee('مريض طبيب آخر')->assertDontSee('من تطبيق المريض');
        $this->assertDatabaseCount('doctor_appointments', 2);
    }

    public function test_appointments_show_the_care_location_and_facility_booking_source(): void
    {
        $clinicAppointment = DoctorAppointment::factory()->create([
            'source' => DoctorAppointment::SOURCE_DOCTOR,
            'doctor_facility_id' => DoctorFacility::factory()->for(Facility::factory()->create(['name' => 'عيادة الطبيب الخاصة', 'type' => 'clinic'])),
        ]);
        $centerMembership = DoctorFacility::factory()
            ->for($clinicAppointment->doctor)
            ->for(Facility::factory()->create(['name' => 'مركز ثيرا الطبي', 'type' => 'medical_center']))
            ->create();
        DoctorAppointment::factory()->create([
            'doctor_facility_id' => $centerMembership->id,
            'source' => DoctorAppointment::SOURCE_FACILITY,
            'starts_at' => $clinicAppointment->starts_at,
            'ends_at' => $clinicAppointment->ends_at,
        ]);
        $this->actingAs($clinicAppointment->doctor, 'doctor');

        $response = $this->get($this->url($clinicAppointment, 'list'));

        $response->assertOk()
            ->assertSee('عيادتي · عيادة الطبيب الخاصة')
            ->assertSee('المركز · مركز ثيرا الطبي')
            ->assertSee('أُضيف من لوحة المركز')
            ->assertSee('timeline-context', false)
            ->assertSee('timeline-icon-action', false)
            ->assertSee('aria-label="تفاصيل الموعد"', false);
    }

    private function url(DoctorAppointment $appointment, string $view): string
    {
        return $view === 'details'
            ? route('doctor.appointments.show', ['appointment' => $appointment->id])
            : route('doctor.appointments.index', ['view' => $view, 'date' => $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString()]);

    }
}
