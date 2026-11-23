<?php

namespace Tests\Feature\Facility;

use App\Models\DoctorAppointment;
use App\Models\DoctorDiagnosticOrder;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorPrescription;
use App\Models\DoctorVisit;
use App\Models\Facility;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityDocumentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_english_document_previews_translate_labels_without_changing_clinical_content(): void
    {
        [$owner, , $visit] = $this->documentScenario('Patient Jordan');
        $prescription = $this->approvedPrescription($visit);
        $lab = $this->approvedOrder($visit, 'lab');

        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => 'en'])
            ->get(route('facility.documents.prescriptions.print', $prescription))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Medications and instructions')
            ->assertSee('Print / Save PDF')
            ->assertSee('دواء تجريبي')
            ->assertDontSee('الأدوية والتعليمات');

        $this->get(route('facility.documents.orders.print', $lab))
            ->assertOk()->assertSee('Laboratory request')->assertSee('Requested tests')->assertSee('صورة دم كاملة');

        $this->assertSame('دواء تجريبي', $prescription->fresh()->content['items'][0]['name']);
    }

    public function test_guest_is_redirected_to_the_facility_login(): void
    {
        $this->get(route('facility.documents.index'))->assertRedirect(route('facility.login'));
    }

    public function test_owner_sees_only_current_approved_documents_from_their_facility(): void
    {
        [$owner, $membership, $visit] = $this->documentScenario('مريض المركز');
        $prescription = $this->approvedPrescription($visit);
        $lab = $this->approvedOrder($visit, 'lab');
        $radiology = $this->approvedOrder($visit, 'radiology');
        $draft = DoctorDiagnosticOrder::factory()->create(['doctor_visit_id' => $visit->id, 'kind' => 'lab']);
        [, , $foreignVisit] = $this->documentScenario('مريض مركز آخر');
        $this->approvedPrescription($foreignVisit);

        $response = $this->actingAs($owner, 'facility')->get(route('facility.documents.index'));

        $response->assertOk()
            ->assertSee('المستندات والطباعة')
            ->assertSee('مريض المركز')
            ->assertSee('VIS-'.$visit->id)
            ->assertSee('RX-'.$prescription->id)
            ->assertSee($lab->reference())
            ->assertSee($radiology->reference())
            ->assertDontSee('مريض مركز آخر')
            ->assertDontSee('LAB-'.$draft->id)
            ->assertSee(route('facility.documents.prescriptions.print', $prescription), escape: false)
            ->assertViewHas('documents', fn ($documents): bool => $documents->total() === 4);
        $this->assertSame($membership->id, $visit->doctor_facility_id);
    }

    public function test_filters_apply_without_exposing_other_document_types(): void
    {
        [$owner, , $visit] = $this->documentScenario('ليان الخطيب');
        $prescription = $this->approvedPrescription($visit);
        $lab = $this->approvedOrder($visit, 'lab');

        $this->actingAs($owner, 'facility')
            ->get(route('facility.documents.index', ['type' => 'prescription', 'search' => 'ليان']))
            ->assertOk()
            ->assertSee('RX-'.$prescription->id)
            ->assertDontSee($lab->reference())
            ->assertViewHas('documents', fn ($documents): bool => $documents->total() === 1);
    }

    public function test_receptionist_needs_explicit_document_permissions_for_each_doctor(): void
    {
        [$owner, $membership, $visit] = $this->documentScenario('مريض الصلاحيات');
        $prescription = $this->approvedPrescription($visit);
        $receptionist = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist']);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $receptionist->id,
            'permissions' => ['view_documents'],
            'is_active' => true,
        ]);

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.documents.index'))
            ->assertOk()
            ->assertSee('مريض الصلاحيات')
            ->assertSee('معاينة')
            ->assertDontSee('معاينة وطباعة');

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.documents.prescriptions.print', $prescription))
            ->assertOk()
            ->assertSee('لا تملك صلاحية الطباعة');

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.documents.prescriptions.print.store', $prescription))
            ->assertNotFound();

        $this->assertDatabaseMissing('facility_document_prints', ['facility_user_id' => $receptionist->id, 'action' => FacilityDocumentPrint::ACTION_PRINT_REQUESTED]);
    }

    public function test_print_preview_and_request_are_audited_with_actor_patient_and_document(): void
    {
        [$owner, , $visit] = $this->documentScenario('هبة عادل');
        $prescription = $this->approvedPrescription($visit);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.documents.prescriptions.print', $prescription))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('هبة عادل')
            ->assertSee('RX-'.$prescription->id)
            ->assertSee('طباعة / حفظ PDF');

        $this->actingAs($owner, 'facility')
            ->postJson(route('facility.documents.prescriptions.print.store', $prescription))
            ->assertOk()
            ->assertJsonPath('message', 'تم تسجيل طلب الطباعة باسم الموظف الحالي. ستفتح نافذة الطباعة الآن.');

        $this->assertDatabaseHas('facility_document_prints', [
            'facility_id' => $owner->facility_id,
            'facility_user_id' => $owner->id,
            'doctor_appointment_id' => $visit->doctor_appointment_id,
            'document_type' => 'prescription',
            'document_id' => $prescription->id,
            'document_reference' => 'RX-'.$prescription->id,
            'action' => FacilityDocumentPrint::ACTION_PREVIEWED,
            'patient_name' => 'هبة عادل',
            'actor_name' => $owner->name,
        ]);
        $this->assertDatabaseHas('facility_document_prints', ['facility_user_id' => $owner->id, 'document_id' => $prescription->id, 'action' => FacilityDocumentPrint::ACTION_PRINT_REQUESTED]);
        $this->assertDatabaseCount('facility_document_prints', 2);
    }

    public function test_recent_print_requests_do_not_expose_patients_of_unauthorized_doctors(): void
    {
        [$owner, $membership, $visit] = $this->documentScenario('مريض الطبيب المخول');
        $hiddenMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $hiddenAppointment = DoctorAppointment::factory()->create(['doctor_facility_id' => $hiddenMembership->id, 'doctor_id' => $hiddenMembership->doctor_id]);
        $allowed = FacilityDocumentPrint::factory()->create(['facility_id' => $owner->facility_id, 'facility_user_id' => $owner->id, 'doctor_appointment_id' => $visit->doctor_appointment_id, 'patient_name' => 'طباعة الطبيب المخول']);
        $hidden = FacilityDocumentPrint::factory()->create(['facility_id' => $owner->facility_id, 'facility_user_id' => $owner->id, 'doctor_appointment_id' => $hiddenAppointment->id, 'patient_name' => 'طباعة الطبيب غير المخول']);
        $staff = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'receptionist']);
        $authorization = DoctorFacilityStaffAuthorization::factory()->create(['facility_user_id' => $staff->id, 'doctor_facility_id' => $membership->id, 'permissions' => ['view_documents'], 'is_active' => true]);

        $this->actingAs($staff, 'facility')->get(route('facility.documents.index'))
            ->assertOk()->assertSee($allowed->patient_name)->assertDontSee($hidden->patient_name)
            ->assertViewHas('recentPrints', fn ($prints): bool => $prints->modelKeys() === [$allowed->id]);
        $authorization->update(['is_active' => false]);
        $this->get(route('facility.documents.index'))->assertOk()->assertViewHas('recentPrints', fn ($prints): bool => $prints->isEmpty());
        $this->actingAs($owner, 'facility')->get(route('facility.documents.index'))
            ->assertOk()->assertSee($allowed->patient_name)->assertSee($hidden->patient_name);
    }

    public function test_other_facility_cannot_preview_or_print_a_document_even_with_its_id(): void
    {
        [$owner, , $visit] = $this->documentScenario('مريض المركز الأول');
        $prescription = $this->approvedPrescription($visit);
        [$otherOwner] = $this->documentScenario('مريض المركز الثاني');

        $this->actingAs($otherOwner, 'facility')
            ->get(route('facility.documents.prescriptions.print', $prescription))
            ->assertNotFound();

        $this->actingAs($otherOwner, 'facility')
            ->postJson(route('facility.documents.prescriptions.print.store', $prescription))
            ->assertNotFound();

        $this->assertDatabaseCount('facility_document_prints', 0);
        $this->assertNotSame($owner->facility_id, $otherOwner->facility_id);
    }

    public function test_owner_can_preview_closed_visit_summary_and_approved_diagnostic_order(): void
    {
        [$owner, , $visit] = $this->documentScenario('سامي يوسف');
        $order = $this->approvedOrder($visit, 'lab');

        $this->actingAs($owner, 'facility')
            ->get(route('facility.documents.visits.print', $visit))
            ->assertOk()
            ->assertSee('ملخص الزيارة والتشخيص')
            ->assertSee('تشخيص معتمد')
            ->assertSee('VIS-'.$visit->id);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.documents.orders.print', $order))
            ->assertOk()
            ->assertSee('طلب مختبر')
            ->assertSee('صورة دم كاملة')
            ->assertSee($order->reference());

        $this->assertDatabaseHas('facility_document_prints', ['document_type' => 'visit_summary', 'document_id' => $visit->id, 'action' => FacilityDocumentPrint::ACTION_PREVIEWED]);
        $this->assertDatabaseHas('facility_document_prints', ['document_type' => 'lab_order', 'document_id' => $order->id, 'action' => FacilityDocumentPrint::ACTION_PREVIEWED]);
    }

    public function test_draft_documents_cannot_be_opened_through_print_routes(): void
    {
        [$owner, , $visit] = $this->documentScenario('مريض المسودة');
        $draft = DoctorDiagnosticOrder::factory()->create(['doctor_visit_id' => $visit->id, 'kind' => 'lab']);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.documents.orders.print', $draft))
            ->assertConflict();

        $this->assertDatabaseCount('facility_document_prints', 0);
    }

    public function test_patient_names_are_escaped_in_the_document_catalog(): void
    {
        [$owner] = $this->documentScenario('<script>alert(1)</script>');

        $this->actingAs($owner, 'facility')
            ->get(route('facility.documents.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', escape: false)
            ->assertDontSee('<script>alert(1)</script>', escape: false);
    }

    /** @return array{FacilityUser, DoctorFacility, DoctorVisit} */
    private function documentScenario(string $patientName): array
    {
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $appointment = DoctorAppointment::factory()->create([
            'doctor_facility_id' => $membership->id,
            'doctor_id' => $membership->doctor_id,
            'patient_name' => $patientName,
            'arrived_at' => now()->subHour(),
        ]);
        $visit = DoctorVisit::factory()->create([
            'doctor_appointment_id' => $appointment->id,
            'doctor_id' => $membership->doctor_id,
            'doctor_facility_id' => $membership->id,
            'status' => 'completed',
            'content' => ['assessment' => 'تقييم سريري معتمد', 'diagnosis' => 'تشخيص معتمد'],
            'closed_at' => now(),
        ]);

        return [$owner, $membership, $visit];
    }

    private function approvedPrescription(DoctorVisit $visit): DoctorPrescription
    {
        return DoctorPrescription::factory()->create([
            'doctor_visit_id' => $visit->id,
            'doctor_id' => $visit->doctor_id,
            'status' => 'approved',
            'content' => ['items' => [['name' => 'دواء تجريبي', 'dose' => 'مرة يوميًا']]],
            'issued_snapshot' => $this->snapshot($visit),
            'approved_at' => now(),
        ]);
    }

    private function approvedOrder(DoctorVisit $visit, string $kind): DoctorDiagnosticOrder
    {
        return DoctorDiagnosticOrder::factory()->create([
            'doctor_visit_id' => $visit->id,
            'doctor_id' => $visit->doctor_id,
            'kind' => $kind,
            'status' => 'approved',
            'content' => ['items' => [['name' => $kind === 'lab' ? 'صورة دم كاملة' : 'صورة صدر']]],
            'issued_snapshot' => $this->snapshot($visit),
            'approved_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function snapshot(DoctorVisit $visit): array
    {
        $visit->loadMissing('doctorAppointment.doctorFacility.facility', 'doctor');

        return [
            'patient_name' => $visit->doctorAppointment->patient_name,
            'patient_phone' => $visit->doctorAppointment->patient_phone,
            'doctor_name' => $visit->doctor->name,
            'professional_title' => $visit->doctor->professional_title,
            'facility_name' => $visit->doctorAppointment->doctorFacility->facility->name,
            'visit_date' => now()->format('Y/m/d H:i'),
            'visit_id' => $visit->id,
            'appointment_id' => $visit->doctor_appointment_id,
            'logo_data_uri' => null,
            'stamp_data_uri' => null,
        ];
    }
}
