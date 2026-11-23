<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\FilterFacilityReportRequest;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorVisit;
use App\Services\Facility\FacilityReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FacilityReportController extends Controller
{
    public function index(FilterFacilityReportRequest $request, FacilityReport $reports, string $report = 'appointments'): Response
    {
        $actor = $request->user('facility');
        $filters = array_filter($request->validated(), fn (mixed $value): bool => $value !== null && $value !== '');
        $query = $reports->query($actor, $report, $filters);
        $totals = $reports->totals($query);
        $rows = (clone $query)->orderByDesc('occurred_at')->orderByDesc('id')->paginate(25)->withQueryString();
        $columns = $reports->columns($report);
        $rows->through(fn (object $row): array => [
            'values' => collect($columns)->mapWithKeys(fn (string $label, string $field): array => [$field => $reports->value($row, $field, $report)])->all(),
            'source_url' => $report === 'collections' ? route('facility.collections.receipt', ['doctorPayment' => $row->id])
                : route('facility.appointments.index', ['date' => CarbonImmutable::parse($row->appointment_starts_at)->setTimezone(config('thera.schedule_timezone'))->toDateString(), 'search' => $row->appointment_id]),
        ]);

        return response()->view('facility.reports.index', [
            'facilityUser' => $actor, 'facility' => $actor->facility,
            'report' => $report, 'types' => FacilityReport::TYPES, 'columns' => $columns,
            'filters' => $filters, 'rows' => $rows, 'totals' => $totals,
            'memberships' => DoctorFacility::query()->where('facility_id', $actor->facility_id)
                ->whereIn('id', $actor->accessibleDoctorFacilityIds('view_appointments'))->with('doctor:id,name')->orderBy('id')->get(),
            'states' => match ($report) {
                'visits' => DoctorVisit::STATUSES,
                'collections' => ['payment' => 'تحصيل', 'reversal' => 'قيد عكسي'],
                default => DoctorAppointment::STATUSES,
            },
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(FilterFacilityReportRequest $request, FacilityReport $reports, string $report): StreamedResponse
    {
        $filters = array_filter($request->validated(), fn (mixed $value): bool => $value !== null && $value !== '');
        $query = $reports->query($request->user('facility'), $report, $filters)->orderByDesc('occurred_at')->orderByDesc('id');
        $columns = $reports->columns($report);

        return response()->streamDownload(function () use ($query, $columns, $reports, $report): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, array_map(fn (string $label): string => __($label), array_values($columns)), ',', '"', '');
            foreach ($query->lazy(500) as $row) {
                $values = [];
                foreach ($columns as $field => $label) {
                    $value = $reports->value($row, $field, $report);
                    if (preg_match('/^[\s\x00-\x1F]*[=+@-]/u', $value) && ! is_numeric($value)) {
                        $value = "'".$value;
                    }
                    $values[] = $value;
                }
                fputcsv($output, $values, ',', '"', '');
            }
            fclose($output);
        }, 'facility-'.$report.'-'.$filters['from'].'-'.$filters['to'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
