<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFacilityDoctorStaffAuthorizationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $membership = $this->route('doctorFacility');
        $facilityUser = $this->user('facility');

        abort_unless(
            $membership instanceof DoctorFacility
            && $facilityUser instanceof FacilityUser
            && $membership->facility_id === $facilityUser->facility_id,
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
        /** @var DoctorFacility $membership */
        $membership = $this->route('doctorFacility');

        return [
            'facility_user_id' => [
                'required',
                'integer',
                Rule::exists('facility_users', 'id')
                    ->where('facility_id', $membership->facility_id)
                    ->where('status', 'active'),
                Rule::unique('doctor_facility_staff_authorizations', 'facility_user_id')
                    ->where('doctor_facility_id', $membership->id),
            ],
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
            'facility_user_id.exists' => __('facility_doctors.choose_an_active_employee_belonging_to_this'),
            'facility_user_id.unique' => __('facility_doctors.this_employee_is_already_authorized_for_this'),
            'permissions.required' => __('facility_doctors.choose_at_least_one_permission'),
            'permissions.min' => __('facility_doctors.choose_at_least_one_permission'),
            'permissions.*.in' => __('facility_doctors.one_of_the_selected_permissions_is_invalid'),
        ];
    }
}
