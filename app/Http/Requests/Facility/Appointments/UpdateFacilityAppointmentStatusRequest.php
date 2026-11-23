<?php

namespace App\Http\Requests\Facility\Appointments;

use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFacilityAppointmentStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');
        $appointment = $this->route('doctorAppointment');

        if (! $facilityUser instanceof FacilityUser || ! $appointment instanceof DoctorAppointment) {
            return false;
        }

        abort_unless($appointment->doctorFacility?->facility_id === $facilityUser->facility_id, 404);

        $permission = match ($this->input('action')) {
            'arrived' => 'check_in_patients',
            'cancelled' => 'cancel_appointments',
            default => 'update_appointments',
        };

        return $facilityUser->canAccessDoctorAppointments($appointment->doctorFacility, $permission);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['cancelled', 'arrived', 'no_show'])],
            'revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required_if:action,cancelled,no_show', 'nullable', 'string', 'max:500'],
            'return_to' => ['nullable', Rule::in(['appointments', 'reception'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => $this->filled('reason') ? $this->string('reason')->trim()->toString() : null,
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'action.in' => __('facility.appointments.validation.action'),
            'revision.*' => __('facility.appointments.validation.status_revision'),
            'reason.required_if' => __('facility.appointments.validation.reason'),
        ];
    }
}
