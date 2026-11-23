<?php

namespace App\Http\Requests\Facility\Appointments;

use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveFacilityAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');
        $appointment = $this->route('doctorAppointment');

        if (! $facilityUser instanceof FacilityUser) {
            return false;
        }

        if (! $appointment instanceof DoctorAppointment) {
            return true;
        }

        abort_unless($appointment->doctorFacility?->facility_id === $facilityUser->facility_id, 404);

        return $facilityUser->canAccessDoctorAppointments($appointment->doctorFacility, 'update_appointments');
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $editing = $this->route('doctorAppointment') instanceof DoctorAppointment;
        $existingTheraPatient = $this->input('patient_mode') === 'thera';

        return [
            'doctor_service_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addYear()->toDateString()],
            'time' => ['required', 'date_format:H:i'],
            'patient_mode' => [$editing ? 'exclude' : 'required', Rule::in(['thera', 'new_thera'])],
            'thera_patient_id' => [$editing || ! $existingTheraPatient ? 'exclude' : 'required', 'ulid', Rule::exists('patients', 'public_id')->where('is_active', true)->whereNotNull('user_id')],
            'patient_name' => [$editing || $existingTheraPatient ? 'exclude' : 'required', 'string', 'max:150'],
            'patient_phone' => [$editing || $existingTheraPatient ? 'exclude' : 'required', 'string', 'regex:/^\+?[0-9]{8,15}$/'],
            'patient_email' => [$editing || $existingTheraPatient ? 'exclude' : 'nullable', 'string', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'request_key' => [$editing ? 'exclude' : 'required', 'uuid'],
            'revision' => [$editing ? 'required' : 'exclude', 'integer', 'min:1'],
            'reason' => [$editing ? 'required' : 'exclude', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->route('doctorAppointment') && ! $this->has('patient_mode')) {
            $this->merge(['patient_mode' => 'new_thera']);
        }

        $this->merge([
            'patient_name' => $this->string('patient_name')->trim()->toString(),
            'patient_phone' => $this->string('patient_phone')->trim()->toString(),
            'patient_email' => $this->filled('patient_email') && is_string($this->input('patient_email'))
                ? mb_strtolower(trim($this->input('patient_email')))
                : null,
            'notes' => $this->filled('notes') ? $this->string('notes')->trim()->toString() : null,
            'reason' => $this->filled('reason') ? $this->string('reason')->trim()->toString() : null,
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => __('facility.appointments.validation.required'),
            'patient_mode.in' => __('facility.appointments.validation.patient_mode'),
            'thera_patient_id.required' => __('facility.appointments.validation.patient_required'),
            'thera_patient_id.exists' => __('facility.appointments.validation.patient_unavailable'),
            'date.*' => __('facility.appointments.validation.date'),
            'time.*' => __('facility.appointments.validation.time'),
            'patient_phone.regex' => __('facility.appointments.validation.phone'),
            'request_key.*' => __('facility.appointments.validation.request_key'),
            'revision.*' => __('facility.appointments.validation.revision'),
            'max' => __('facility.appointments.validation.max'),
        ];
    }
}
