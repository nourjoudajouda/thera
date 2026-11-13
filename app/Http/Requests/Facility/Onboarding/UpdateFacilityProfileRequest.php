<?php

namespace App\Http\Requests\Facility\Onboarding;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFacilityProfileRequest extends FormRequest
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
        $requiredRule = $this->input('intent') === 'draft' ? 'nullable' : 'required';

        return [
            'intent' => ['nullable', Rule::in(['draft', 'continue'])],
            'name' => [$requiredRule, 'string', 'max:110'],
            'type' => [$requiredRule, Rule::in(['medical_center', 'clinic'])],
            'phone' => [$requiredRule, 'string', 'regex:/^\+?[0-9]{8,15}$/', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'city' => [$requiredRule, 'string', 'max:80'],
            'area' => ['nullable', 'string', 'max:95'],
            'address' => [$requiredRule, 'string', 'max:220'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        if ($this->exists('name')) {
            $normalized['name'] = trim((string) $this->input('name'));
        }

        if ($this->exists('phone')) {
            $normalized['phone'] = preg_replace('/[\s()-]+/', '', (string) $this->input('phone'));
        }

        if ($this->exists('email')) {
            $normalized['email'] = mb_strtolower(trim((string) $this->input('email')));
        }

        $this->merge($normalized);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'أدخل اسم المنشأة الرسمي.',
            'type.required' => 'اختر نوع المنشأة.',
            'type.in' => 'نوع المنشأة المحدد غير مدعوم.',
            'phone.required' => 'أدخل هاتف المنشأة.',
            'phone.regex' => 'أدخل رقم هاتف صحيحًا مع رمز الدولة.',
            'email.email' => 'أدخل بريدًا إلكترونيًا صحيحًا.',
            'city.required' => 'أدخل المدينة.',
            'address.required' => 'أدخل العنوان التفصيلي.',
        ];
    }
}
