<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFacilityDoctorStaffAuthorizationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $membership = $this->route('doctorFacility');
        $authorization = $this->route('doctorFacilityStaffAuthorization');
        $facilityUser = $this->user('facility');

        abort_unless(
            $membership instanceof DoctorFacility
            && $authorization instanceof DoctorFacilityStaffAuthorization
            && $facilityUser instanceof FacilityUser
            && $membership->facility_id === $facilityUser->facility_id
            && $authorization->doctor_facility_id === $membership->id,
            404,
        );

        return $facilityUser->canManageDoctorStaffAuthorizations();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['required', 'array', 'min:1', 'max:'.count(DoctorFacilityStaffAuthorization::PERMISSIONS)],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(DoctorFacilityStaffAuthorization::PERMISSIONS))],
            'is_active' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'permissions' => array_values((array) $this->input('permissions', [])),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'permissions.required' => __('facility_doctors.choose_at_least_one_permission'),
            'permissions.min' => __('facility_doctors.choose_at_least_one_permission'),
            'permissions.*.in' => __('facility_doctors.one_of_the_selected_permissions_is_invalid'),
        ];
    }
}
