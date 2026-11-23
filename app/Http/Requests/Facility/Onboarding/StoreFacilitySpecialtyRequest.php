<?php

namespace App\Http\Requests\Facility\Onboarding;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFacilitySpecialtyRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user('facility') !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'specialty_id' => [
                'required',
                'integer',
                Rule::exists('specialties', 'id')->where('is_active', true),
                Rule::unique('facility_specialties', 'specialty_id')
                    ->where('facility_id', $this->user('facility')->facility_id),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'specialty_id.required' => __('اختر تخصصًا لإضافته إلى المركز.'),
            'specialty_id.exists' => __('التخصص المحدد غير متاح.'),
            'specialty_id.unique' => __('هذا التخصص مضاف إلى المركز بالفعل.'),
        ];
    }
}
