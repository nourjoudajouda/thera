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
        return $this->user('facility')?->canManageFacilityProfile() ?? false;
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
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=1600,max_height=1600'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=2400,max_height=2400'],
            'latitude' => [$requiredRule, 'numeric', 'between:-90,90'],
            'longitude' => [$requiredRule, 'numeric', 'between:-180,180'],
            'location_url' => ['nullable', 'url:http,https', 'max:500'],
            'responsible_name' => [$requiredRule, 'string', 'max:120'],
            'responsible_job_title' => ['nullable', 'string', 'max:100'],
            'administrative_phone' => [$requiredRule, 'string', 'regex:/^\+?[0-9]{8,15}$/', 'max:30'],
            'administrative_email' => ['nullable', 'email', 'max:255'],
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

        if ($this->exists('administrative_phone')) {
            $normalized['administrative_phone'] = preg_replace('/[\s()-]+/', '', (string) $this->input('administrative_phone'));
        }

        if ($this->exists('administrative_email')) {
            $normalized['administrative_email'] = mb_strtolower(trim((string) $this->input('administrative_email')));
        }

        $this->merge($normalized);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => __('أدخل اسم المنشأة الرسمي.'),
            'type.required' => __('اختر نوع المنشأة.'),
            'type.in' => __('نوع المنشأة المحدد غير مدعوم.'),
            'phone.required' => __('أدخل هاتف المنشأة.'),
            'phone.regex' => __('أدخل رقم هاتف صحيحًا مع رمز الدولة.'),
            'email.email' => __('أدخل بريدًا إلكترونيًا صحيحًا.'),
            'city.required' => __('أدخل المدينة.'),
            'address.required' => __('أدخل العنوان التفصيلي.'),
            'logo.image' => __('ارفع شعارًا بصيغة صورة صحيحة.'),
            'logo.mimes' => __('صيغة الشعار يجب أن تكون JPG أو PNG أو WEBP.'),
            'logo.max' => __('حجم الشعار يجب ألا يتجاوز 2 ميجابايت.'),
            'latitude.required' => __('حدد خط عرض موقع المنشأة.'),
            'latitude.between' => __('خط العرض يجب أن يكون بين -90 و90.'),
            'longitude.required' => __('حدد خط طول موقع المنشأة.'),
            'longitude.between' => __('خط الطول يجب أن يكون بين -180 و180.'),
            'location_url.url' => __('أدخل رابط موقع صحيحًا يبدأ بـ http أو https.'),
            'responsible_name.required' => __('أدخل اسم المسؤول عن المركز.'),
            'administrative_phone.required' => __('أدخل رقم التواصل الإداري.'),
            'administrative_phone.regex' => __('أدخل رقم تواصل إداري صحيحًا مع رمز الدولة.'),
            'administrative_email.email' => __('أدخل بريدًا إداريًا صحيحًا.'),
        ];
    }
}
