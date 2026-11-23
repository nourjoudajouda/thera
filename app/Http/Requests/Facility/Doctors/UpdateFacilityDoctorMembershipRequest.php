<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Models\DoctorFacility;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFacilityDoctorMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('facility') instanceof FacilityUser
            && $this->user('facility')->canManageFacilityDoctors();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(['طبيب معالج', 'طبيب زائر'])],
            'membership_status' => [
                'required',
                Rule::in([DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED]),
            ],
            'context' => ['nullable', Rule::in(['summary'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['role' => $this->string('role')->trim()->toString()]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'role.required' => __('facility.doctors.validation.role_required'),
            'role.in' => __('facility.doctors.validation.role_invalid'),
            'membership_status.required' => __('facility.doctors.validation.status_required'),
            'membership_status.in' => __('facility.doctors.validation.status_invalid'),
            'context.in' => __('facility.doctors.validation.context_invalid'),
        ];
    }
}
