<?php

namespace Tests\Feature;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorPayment;
use App\Models\DoctorVisit;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FacilityReportControllerTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['appointments'])]
    #[TestWith(['visits'])]
    #[TestWith(['collections'])]
    #[TestWith(['balances'])]
    public function test_reports_and_exports_require_authentication_and_exclude_foreign_and_test_data(string $report): void
    {
        [$owner, $appointment] = $this->scenario('Own patient');
        [, $foreign] = $this->scenario('Foreign patient');
        $simulation = DoctorAppointment::factory()->create(['doctor_facility_id' => $appointment->doctor_facility_id, 'patient_name' => 'Simulation patient', 'is_test' => true, 'starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at]);
        foreach ([$appointment, $foreign, $simulation] as $record) {
            DoctorVisit::factory()->create(['doctor_appointment_id' => $record->id, 'started_at' => $record->starts_at]);
            DoctorPayment::factory()->create(['doctor_appointment_id' => $record->id, 'created_at' => $record->starts_at]);
        }
        $this->get(route('facility.reports.index', ['report' => $report]))->assertRedirect(route('facility.login'));
        $this->getJson(route('facility.reports.export', ['report' => $report]))->assertUnauthorized();

        $response = $this->actingAs($owner, 'facility')->get($this->url($report))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertSee('Own patient')->assertDontSee('Foreign patient')->assertDontSee('Simulation patient');
        $this->assertSame(1, $response->viewData('rows')->total());
        $export = $this->get($this->url($report, [], true))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $export->streamedContent();
        $this->assertStringContainsString('Own patient', $csv);
        $this->assertStringNotContainsString('Foreign patient', $csv);
        $this->assertStringNotContainsString('Simulation patient', $csv);
    }

    public function test_appointments_totals_do_not_multiply_with_multiple_payments_and_separate_currencies(): void
    {
        [$owner, $appointment] = $this->scenario();
        DoctorPayment::factory()->count(2)->create(['doctor_appointment_id' => $appointment->id, 'amount_minor' => 1000]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $appointment->doctor_facility_id, 'price_minor' => 1250, 'currency' => 'USD', 'starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at]);

        $response = $this->actingAs($owner, 'facility')->get($this->url('appointments'))->assertOk();
        $totals = $response->viewData('totals')->keyBy('currency');
        $this->assertSame(20000, $totals['JOD']->charge_minor);
        $this->assertSame(1, $totals['JOD']->records_count);
        $this->assertSame(1250, $totals['USD']->charge_minor);
        $this->assertSame(2, $response->viewData('rows')->total());
    }

    public function test_collections_use_ledger_dates_and_net_original_and_reversal_entries(): void
    {
        [$owner, $appointment] = $this->scenario();
        $appointment->update(['starts_at' => '2026-10-01 07:00:00', 'ends_at' => '2026-10-01 07:30:00']);
        $original = DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'amount_minor' => 7125, 'created_at' => '2026-11-14 08:00:00']);
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'kind' => 'reversal', 'amount_minor' => -7125, 'reversal_of_id' => $original->id, 'created_at' => '2026-11-14 09:00:00']);
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'amount_minor' => 1000, 'created_at' => '2026-11-15 08:00:00']);

        $response = $this->actingAs($owner, 'facility')->get($this->url('collections'))->assertOk();
        $total = $response->viewData('totals')->sole();
        $this->assertSame(7125, $total->collected_minor);
        $this->assertSame(7125, $total->reversed_minor);
        $this->assertSame(0, $total->paid_minor);
        $this->assertSame(2, $response->viewData('rows')->total());
        $csv = $this->csv($this->get($this->url('collections', [], true))->streamedContent());
        $this->assertSame(['-7.125', '7.125'], array_column($csv, 'قيمة القيد'));
    }

    public function test_balances_reconcile_each_booking_at_period_end_and_keep_cancelled_patient_credit_separate(): void
    {
        [$owner, $appointment] = $this->scenario();
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'amount_minor' => 5000, 'created_at' => '2026-11-14 08:00:00']);
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'amount_minor' => 3000, 'created_at' => '2026-11-15 08:00:00']);
        $cancelled = DoctorAppointment::factory()->create(['doctor_facility_id' => $appointment->doctor_facility_id, 'status' => 'cancelled', 'starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at]);
        DoctorPayment::factory()->create(['doctor_appointment_id' => $cancelled->id, 'amount_minor' => 2000, 'created_at' => '2026-11-14 08:00:00']);

        $response = $this->actingAs($owner, 'facility')->get($this->url('balances'))->assertOk();
        $total = $response->viewData('totals')->sole();
        $this->assertSame(20000, $total->charge_minor);
        $this->assertSame(7000, $total->paid_minor);
        $this->assertSame(15000, $total->due_minor);
        $this->assertSame(2000, $total->credit_minor);
        $this->assertSame($total->charge_minor - $total->paid_minor, $total->due_minor - $total->credit_minor);
        $credit = $this->get($this->url('balances', ['balance' => 'credit']))->assertOk();
        $this->assertSame(1, $credit->viewData('rows')->total());
        $this->assertSame(2000, $credit->viewData('totals')->sole()->credit_minor);
    }

    public function test_visit_report_uses_visit_start_date_and_excludes_clinical_content(): void
    {
        [$owner, $appointment] = $this->scenario();
        $appointment->update(['starts_at' => '2026-10-01 07:00:00', 'ends_at' => '2026-10-01 07:30:00']);
        $visit = DoctorVisit::factory()->create(['doctor_appointment_id' => $appointment->id, 'status' => 'initial', 'started_at' => '2026-11-14 08:00:00', 'content' => ['diagnosis' => 'Secret clinical information']]);

        $response = $this->actingAs($owner, 'facility')->get($this->url('visits', ['status' => 'initial']))->assertOk()->assertDontSee('Secret clinical information');
        $this->assertSame(1, $response->viewData('totals')->sole()->records_count);
        $this->assertSame((string) $visit->id, $response->viewData('rows')->items()[0]['values']['id']);
        $this->assertStringContainsString('2026-10-01', $response->viewData('rows')->items()[0]['source_url']);
        $export = $this->get($this->url('visits', ['status' => 'initial'], true))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Secret clinical information', $export);
    }

    public function test_filters_and_export_apply_the_same_doctor_status_currency_source_and_method(): void
    {
        [$owner, $appointment] = $this->scenario('Matched patient');
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'method' => 'bank_transfer', 'amount_minor' => 5555, 'created_at' => $appointment->starts_at]);
        DoctorPayment::factory()->create(['doctor_appointment_id' => $appointment->id, 'method' => 'cash', 'amount_minor' => 1000, 'created_at' => $appointment->starts_at]);
        $filters = ['doctor_facility_id' => $appointment->doctor_facility_id, 'status' => 'payment', 'currency' => 'JOD', 'source' => 'facility', 'method' => 'bank_transfer', 'search' => 'Matched'];
        $response = $this->actingAs($owner, 'facility')->get($this->url('collections', $filters))->assertOk();
        $this->assertSame(5555, $response->viewData('totals')->sole()->paid_minor);
        $export = $this->csv($this->get($this->url('collections', $filters, true))->assertOk()->streamedContent());
        $this->assertCount(1, $export);
        $this->assertSame('5.555', $export[0]['قيمة القيد']);
    }

    public function test_local_midnight_boundaries_are_applied_to_the_original_timestamps(): void
    {
        [$owner, $appointment] = $this->scenario('At start');
        $start = CarbonImmutable::parse('2026-11-14 00:00', config('thera.schedule_timezone'))->utc();
        $appointment->update(['starts_at' => $start, 'ends_at' => $start->addMinutes(30)]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $appointment->doctor_facility_id, 'patient_name' => 'Before start', 'starts_at' => $start->subMinute(), 'ends_at' => $start->addMinutes(29)]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $appointment->doctor_facility_id, 'patient_name' => 'At next day', 'starts_at' => $start->addDay(), 'ends_at' => $start->addDay()->addMinutes(30)]);
        $response = $this->actingAs($owner, 'facility')->get($this->url('appointments'))->assertOk()->assertSee('At start')->assertDontSee('Before start')->assertDontSee('At next day');
        $this->assertSame(1, $response->viewData('rows')->total());
    }

    public function test_totals_include_all_pages_and_export_includes_every_filtered_row(): void
    {
        [$owner, $appointment] = $this->scenario();
        DoctorAppointment::factory()->count(30)->create(['doctor_facility_id' => $appointment->doctor_facility_id, 'starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at, 'price_minor' => 1001]);
        $response = $this->actingAs($owner, 'facility')->get($this->url('appointments'))->assertOk();
        $this->assertCount(25, $response->viewData('rows')->items());
        $this->assertSame(31, $response->viewData('rows')->total());
        $this->assertSame(50030, $response->viewData('totals')->sole()->charge_minor);
        $second = $this->get($this->url('appointments', ['page' => 2]))->assertOk();
        $this->assertCount(6, $second->viewData('rows')->items());
        $export = $this->csv($this->get($this->url('appointments', ['page' => 2], true))->assertOk()->streamedContent());
        $this->assertCount(31, $export);
        $this->assertSame(50030, array_sum(array_map(fn (array $row): int => (int) str_replace('.', '', $row['قيمة الحجز']), $export)));
    }

    public function test_finance_user_sees_only_explicitly_authorized_doctors_in_reports_and_export(): void
    {
        [$owner, $appointment] = $this->scenario('Authorized patient');
        $otherMembership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        DoctorAppointment::factory()->create(['doctor_facility_id' => $otherMembership->id, 'patient_name' => 'Unauthorized patient', 'starts_at' => $appointment->starts_at, 'ends_at' => $appointment->ends_at]);
        $staff = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'finance']);
        DoctorFacilityStaffAuthorization::factory()->create(['doctor_facility_id' => $appointment->doctor_facility_id, 'facility_user_id' => $staff->id, 'permissions' => ['view_appointments']]);
        $this->actingAs($staff, 'facility')->get($this->url('balances'))->assertOk()->assertSee('Authorized patient')->assertDontSee('Unauthorized patient');
        $csv = $this->get($this->url('balances', [], true))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Unauthorized patient', $csv);
        $this->getJson($this->url('balances', ['doctor_facility_id' => $otherMembership->id], true))->assertUnprocessable();
    }

    #[TestWith(['receptionist'])]
    public function test_unprivileged_roles_cannot_open_or_export_reports(string $role): void
    {
        $staff = FacilityUser::factory()->create(['role' => $role]);
        $this->actingAs($staff, 'facility')->get($this->url('appointments'))->assertForbidden();
        $this->get($this->url('appointments', [], true))->assertForbidden();
    }

    public function test_invalid_filters_and_unknown_report_types_are_rejected(): void
    {
        [$owner] = $this->scenario();
        $this->actingAs($owner, 'facility')->getJson($this->url('appointments', ['to' => '2026-11-01', 'currency' => 'XXX', 'status' => 'injected']))
            ->assertUnprocessable()->assertJsonValidationErrors(['to', 'currency', 'status']);
        $this->get('/medical-center/reports/settlements')->assertNotFound();
        $this->get('/medical-center/reports/invalid/export')->assertNotFound();
    }

    public function test_html_escapes_names_and_csv_neutralizes_spreadsheet_formulas(): void
    {
        [$owner, $appointment] = $this->scenario('<script>alert(1)</script>');
        $this->actingAs($owner, 'facility')->get($this->url('appointments'))->assertOk()->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $appointment->update(['patient_name' => '=HYPERLINK("https://example.test")']);
        $export = $this->csv($this->get($this->url('appointments', [], true))->assertOk()->streamedContent());
        $this->assertSame('\'=HYPERLINK("https://example.test")', $export[0]['المريض']);
    }

    public function test_default_entry_point_and_english_locale_render_the_report_navigation_and_export(): void
    {
        [$owner] = $this->scenario();
        $this->actingAs($owner, 'facility')->withSession(['facility_locale' => 'en'])
            ->get(route('facility.reports.index'))->assertOk()->assertSee('Reports')->assertSee('Export all results as CSV')
            ->assertSee('<html lang="en" dir="ltr">', false);
        $this->get($this->url('balances'))->assertOk()->assertSee('Balances')->assertSee('Patient credit')->assertSee('Amount due');
    }

    public function test_unassigned_finance_user_gets_empty_results_and_a_header_only_export(): void
    {
        [$owner] = $this->scenario('Hidden patient');
        $staff = FacilityUser::factory()->create(['facility_id' => $owner->facility_id, 'role' => 'finance']);
        $response = $this->actingAs($staff, 'facility')->get($this->url('appointments'))->assertOk()->assertDontSee('Hidden patient');
        $this->assertSame(0, $response->viewData('rows')->total());
        $this->assertCount(0, $response->viewData('totals'));
        $this->assertSame([], $this->csv($this->get($this->url('appointments', [], true))->assertOk()->streamedContent()));
    }

    /** @return array{FacilityUser, DoctorAppointment} */
    private function scenario(string $patientName = 'Report patient'): array
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-22 08:00', config('thera.schedule_timezone')));
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id]);
        $appointment = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'patient_name' => $patientName, 'price_minor' => 20000, 'source' => 'facility',
            'starts_at' => CarbonImmutable::parse('2026-11-14 10:00', config('thera.schedule_timezone'))->utc(), 'ends_at' => CarbonImmutable::parse('2026-11-14 10:30', config('thera.schedule_timezone'))->utc()]);

        return [$owner, $appointment];
    }

    /** @param array<string, mixed> $filters */
    private function url(string $report, array $filters = [], bool $export = false): string
    {
        return route($export ? 'facility.reports.export' : 'facility.reports.index', ['report' => $report, 'from' => '2026-11-14', 'to' => '2026-11-14', ...$filters]);
    }

    /** @return list<array<string, string>> */
    private function csv(string $content): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, substr($content, 3));
        rewind($stream);
        $headers = fgetcsv($stream, escape: '');
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = array_combine($headers, $row);
        }
        fclose($stream);

        return $rows;
    }
}
