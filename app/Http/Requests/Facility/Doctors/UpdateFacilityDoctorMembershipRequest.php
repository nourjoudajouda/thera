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
        return $this->user('facility') instanceof FacilityUser;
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
            'role.required' => 'اختر دور الطبيب داخل المركز.',
            'role.in' => 'دور الطبيب المحدد غير صالح.',
            'membership_status.required' => 'اختر حالة العضوية.',
            'membership_status.in' => 'حالة العضوية المحددة غير صالحة.',
            'context.in' => 'وجهة العودة المحددة غير صالحة.',
        ];
    }
}
