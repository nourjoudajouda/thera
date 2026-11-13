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
            'facility_user_id.exists' => 'اختر موظفًا نشطًا تابعًا لهذا المركز.',
            'facility_user_id.unique' => 'هذا الموظف مخوّل لهذه العضوية بالفعل. عدّل صلاحياته من الجدول.',
            'permissions.required' => 'اختر صلاحية واحدة على الأقل.',
            'permissions.min' => 'اختر صلاحية واحدة على الأقل.',
            'permissions.*.in' => 'إحدى الصلاحيات المحددة غير معتمدة.',
        ];
    }
}
