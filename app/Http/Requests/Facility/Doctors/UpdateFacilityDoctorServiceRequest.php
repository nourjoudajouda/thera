<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Models\DoctorFacility;
use App\Models\DoctorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFacilityDoctorServiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $membership = $this->route('doctorFacility');
        $service = $this->route('doctorService');

        return $membership instanceof DoctorFacility
            && $service instanceof DoctorService
            && ($this->user('facility')?->canManageFacilityServices() ?? false)
            && $membership->facility_id === $this->user('facility')?->facility_id
            && $service->doctor_facility_id === $membership->id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'price' => ['required', 'numeric', 'min:0', 'max:999999.999', 'decimal:0,3'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:240', 'multiple_of:5'],
            'instructions' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
            'return_to' => ['nullable', Rule::in(['services'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'instructions' => trim((string) $this->input('instructions')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'price.required' => __('facility_doctors.enter_the_doctors_service_price'),
            'duration_minutes.multiple_of' => __('facility_doctors.the_service_duration_must_be_a_multiple'),
        ];
    }
}
