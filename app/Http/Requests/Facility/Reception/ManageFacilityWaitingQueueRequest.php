<?php

namespace App\Http\Requests\Facility\Reception;

use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ManageFacilityWaitingQueueRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');
        $appointment = $this->route('doctorAppointment');

        if (! $facilityUser instanceof FacilityUser || ! $appointment instanceof DoctorAppointment) {
            return false;
        }

        abort_unless($appointment->doctorFacility?->facility_id === $facilityUser->facility_id, 404);

        return $facilityUser->canAccessDoctorAppointments($appointment->doctorFacility, 'manage_waiting_queue');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'operation' => ['required', Rule::in(['move_up', 'move_down', 'mark_late', 'mark_departed', 'restore'])],
            'revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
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
            'operation.*' => __('facility.reception.validation.operation'),
            'revision.*' => __('facility.reception.validation.revision'),
            'reason.required' => __('facility.reception.validation.reason_required'),
            'reason.max' => __('facility.reception.validation.reason_max'),
        ];
    }
}
