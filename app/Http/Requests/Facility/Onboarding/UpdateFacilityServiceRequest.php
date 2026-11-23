<?php

namespace App\Http\Requests\Facility\Onboarding;

use App\Models\FacilityService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFacilityServiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $facilityService = $this->route('facilityService');

        return $this->user('facility') !== null
            && $this->user('facility')->canManageFacilityServices()
            && $facilityService instanceof FacilityService
            && $facilityService->facility_id === $this->user('facility')->facility_id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $facilityService = $this->route('facilityService');

        return [
            'specialty_id' => [
                'required',
                'integer',
                Rule::exists('facility_specialties', 'specialty_id')
                    ->where('facility_id', $this->user('facility')->facility_id),
            ],
            'name' => [
                'required',
                'string',
                'max:150',
                Rule::unique('facility_services', 'name')
                    ->where('facility_id', $this->user('facility')->facility_id)
                    ->ignore($facilityService),
            ],
            'price' => ['required', 'numeric', 'min:0', 'max:999999.999', 'decimal:0,3'],
            'currency' => ['required', Rule::in(['JOD'])],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:240', 'multiple_of:5'],
            'notes' => ['nullable', 'string', 'max:280'],
            'is_active' => ['required', 'boolean'],
            'return_to' => ['nullable', Rule::in(['services'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'notes' => trim((string) $this->input('notes')),
            'currency' => $this->input('currency', 'JOD'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'specialty_id.exists' => __('اختر تخصصًا مضافًا إلى هذا المركز.'),
            'name.required' => __('أدخل اسم الخدمة.'),
            'name.unique' => __('اسم الخدمة مستخدم في المركز بالفعل.'),
            'price.required' => __('أدخل سعر الخدمة.'),
            'duration_minutes.multiple_of' => __('مدة الخدمة يجب أن تكون بمضاعفات 5 دقائق.'),
        ];
    }
}
