<?php

namespace App\Http\Requests\Facility\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterFacilityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'facility_name' => ['required', 'string', 'max:110'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:facility_users,email'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/', 'max:30', 'unique:facility_users,phone'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'terms' => ['accepted'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'facility_name' => trim((string) $this->input('facility_name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'phone' => preg_replace('/[\s()-]+/', '', (string) $this->input('phone')),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'facility_name.required' => __('أدخل اسم المركز الطبي.'),
            'email.required' => __('أدخل البريد الإلكتروني.'),
            'email.email' => __('أدخل بريدًا إلكترونيًا صحيحًا.'),
            'email.unique' => __('البريد الإلكتروني مستخدم مسبقًا.'),
            'phone.required' => __('أدخل رقم الهاتف.'),
            'phone.regex' => __('أدخل رقم هاتف صحيحًا مع رمز الدولة.'),
            'phone.unique' => __('رقم الهاتف مستخدم مسبقًا.'),
            'password.required' => __('أدخل كلمة المرور.'),
            'password.confirmed' => __('كلمتا المرور غير متطابقتين.'),
            'password.min' => __('كلمة المرور يجب أن تكون 8 أحرف على الأقل.'),
            'terms.accepted' => __('يجب الموافقة على الشروط وسياسة الخصوصية.'),
        ];
    }
}
