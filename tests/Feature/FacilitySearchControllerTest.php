<?php

namespace Tests\Feature;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FacilitySearchControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_requires_a_facility_session(): void
    {
        $this->getJson(route('facility.shell.search', ['q' => 'Patient']))->assertUnauthorized();
    }

    public function test_search_respects_the_center_and_doctor_authorization_and_does_not_return_clinical_content(): void
    {
        $user = FacilityUser::factory()->create(['role' => 'receptionist']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $user->facility_id]);
        DoctorFacilityStaffAuthorization::factory()->create(['facility_user_id' => $user->id, 'doctor_facility_id' => $membership->id, 'permissions' => ['view_appointments']]);
        $visible = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'patient_name' => 'Authorized Patient', 'notes' => 'Private clinical note', 'is_test' => false]);
        $hiddenMembership = DoctorFacility::factory()->create(['facility_id' => $user->facility_id]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $hiddenMembership->id, 'patient_name' => 'Hidden Patient']);
        DoctorAppointment::factory()->create(['patient_name' => 'Foreign Patient']);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'patient_name' => 'Simulation Patient', 'is_test' => true]);

        $response = $this->actingAs($user, 'facility')->getJson(route('facility.shell.search', ['q' => 'Patient']))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(2, 'items');
        $this->assertSame(['appointment', 'patient'], array_column($response->json('items'), 'kind'));
        foreach ($response->json('items') as $item) {
            $this->assertSame('Authorized Patient', $item['title']);
            $this->assertStringNotContainsString('Private clinical note', json_encode($item));
            $this->get($item['url'])->assertOk()->assertSee($visible->patient_name);
        }
    }

    #[TestWith(['ar', 'المرضى'])]
    #[TestWith(['en', 'Patients'])]
    public function test_search_finds_an_appointment_by_number_and_localizes_result_labels(string $locale, string $patientLabel): void
    {
        $user = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create(['facility_id' => $user->facility_id]);
        $appointment = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'is_test' => false]);

        $this->actingAs($user, 'facility')->withSession(['facility_locale' => $locale])
            ->getJson(route('facility.shell.search', ['q' => '#'.$appointment->id]))
            ->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('items.0.title', $appointment->patient_name)
            ->assertJsonPath('items.1.label', $patientLabel);
    }

    public function test_search_limits_results_treats_wildcards_as_text_and_validates_input(): void
    {
        $user = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create(['facility_id' => $user->facility_id]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'patient_name' => 'A%_Patient', 'is_test' => false]);
        for ($index = 0; $index < 24; $index++) {
            DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'patient_name' => 'Another Patient', 'patient_phone' => '+97059911'.str_pad((string) $index, 4, '0', STR_PAD_LEFT), 'is_test' => false]);
        }

        $this->actingAs($user, 'facility')->getJson(route('facility.shell.search', ['q' => 'A%_']))->assertOk()->assertJsonCount(2, 'items');
        $this->getJson(route('facility.shell.search', ['q' => 'Patient']))->assertOk()->assertJsonCount(10, 'items');
        $this->getJson(route('facility.shell.search', ['q' => ' ']))->assertOk()->assertExactJson(['items' => []]);
        $this->getJson(route('facility.shell.search', ['q' => str_repeat('x', 101)]))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson(route('facility.shell.search', ['q' => ['invalid']]))->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_viewless_employee_and_revoked_authorization_return_no_results(): void
    {
        $user = FacilityUser::factory()->create(['role' => 'receptionist']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $user->facility_id]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'patient_name' => 'Patient']);
        $authorization = DoctorFacilityStaffAuthorization::factory()->create(['facility_user_id' => $user->id, 'doctor_facility_id' => $membership->id, 'permissions' => ['create_appointments']]);

        $this->actingAs($user, 'facility')->getJson(route('facility.shell.search', ['q' => 'Patient']))->assertOk()->assertExactJson(['items' => []]);
        $authorization->update(['permissions' => ['view_appointments'], 'is_active' => false]);
        $this->getJson(route('facility.shell.search', ['q' => 'Patient']))->assertOk()->assertExactJson(['items' => []]);
    }
}
