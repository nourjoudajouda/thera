<?php

namespace App\Http\Requests\Facility;

use App\Models\DoctorAppointment;
use App\Models\DoctorPayment;
use App\Models\DoctorVisit;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterFacilityReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user('facility');

        return $user instanceof FacilityUser && $user->canViewFacilityReports();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $report = $this->route('report', 'appointments');
        $states = match ($report) {
            'visits' => array_keys(DoctorVisit::STATUSES),
            'collections' => ['payment', 'reversal'],
            default => array_keys(DoctorAppointment::STATUSES),
        };

        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'doctor_facility_id' => ['nullable', 'integer', Rule::in($this->user('facility')->accessibleDoctorFacilityIds('view_appointments'))],
            'status' => ['nullable', Rule::in($states)],
            'currency' => ['nullable', Rule::in(array_keys(config('thera.currencies')))],
            'source' => ['nullable', Rule::in([DoctorAppointment::SOURCE_FACILITY, DoctorAppointment::SOURCE_DOCTOR, DoctorAppointment::SOURCE_PATIENT_APP])],
            'method' => [$report === 'collections' ? 'nullable' : 'exclude', Rule::in(array_keys(DoctorPayment::METHODS))],
            'search' => ['nullable', 'string', 'max:100'],
            'balance' => [$report === 'balances' ? 'nullable' : 'exclude', Rule::in(['due', 'credit', 'settled'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $this->merge([
            'from' => $this->input('from') ?: $today->startOfMonth()->toDateString(),
            'to' => $this->input('to') ?: $today->toDateString(),
            'search' => is_string($this->input('search')) ? trim($this->input('search')) : $this->input('search'),
        ]);
    }
}
