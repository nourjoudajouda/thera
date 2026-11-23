<?php

namespace App\Http\Requests\Facility;

use App\Models\OperationalDepartment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOperationalDepartmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $department = $this->route('operationalDepartment');

        return $department instanceof OperationalDepartment
            && $department->facility_id === $this->user('facility')?->facility_id
            && ($this->user('facility')?->canManageFacilityUsers() ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/', 'max:30'],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:220'],
            'is_active' => ['required', 'boolean'],
            'accepts_internal_orders' => ['required', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => preg_replace('/[\s()-]+/', '', (string) $this->input('phone')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
        ]);
    }

    public function messages(): array
    {
        return ['phone.regex' => __('أدخل رقم هاتف صحيحًا مع رمز الدولة.'), 'email.email' => __('أدخل بريدًا صحيحًا للقسم.')];
    }
}
