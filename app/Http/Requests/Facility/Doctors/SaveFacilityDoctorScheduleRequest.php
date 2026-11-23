<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Http\Requests\Doctor\Practice\SaveDoctorScheduleRequest;
use App\Models\DoctorFacility;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveFacilityDoctorScheduleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');
        $membership = $this->route('doctorFacility');

        if (! $facilityUser instanceof FacilityUser || ! $membership instanceof DoctorFacility) {
            return false;
        }

        abort_unless($membership->facility_id === $facilityUser->facility_id, 404);

        return $facilityUser->canManageFacilitySchedules();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:0'],
            'daily_capacity' => ['required', 'integer', 'min:0', 'max:500'],
            'is_active' => ['required', 'boolean'],
            ...SaveDoctorScheduleRequest::periodRules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('periods_payload')) {
            $raw = $this->input('periods_payload');
            $this->merge(['periods' => is_string($raw) ? json_decode($raw, true) : null]);
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return __('facility_doctors.schedule_messages');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return __('facility_doctors.schedule_attributes');
    }
}
