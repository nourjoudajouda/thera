<?php

namespace App\Http\Requests\Facility;

use App\Models\OperationalDepartment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationalDepartmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user('facility')?->canManageFacilityUsers() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(OperationalDepartment::TYPES)), Rule::unique('operational_departments')->where('facility_id', $this->user('facility')->facility_id)],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/', 'max:30'],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:220'],
            'accepts_internal_orders' => ['required', 'boolean'],
            'manager_name' => ['required', 'string', 'max:120'],
            'manager_email' => ['required', 'email', 'max:255', Rule::unique('operational_department_users', 'email')],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => preg_replace('/[\s()-]+/', '', (string) $this->input('phone')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'manager_email' => mb_strtolower(trim((string) $this->input('manager_email'))),
        ]);
    }
}
