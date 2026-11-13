<?php

namespace App\Http\Requests\Facility\Staff;

use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateFacilityUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $actor = $this->user('facility');
        $facilityUser = $this->route('facilityUser');

        abort_unless(
            $actor instanceof FacilityUser
            && $facilityUser instanceof FacilityUser
            && $actor->facility_id === $facilityUser->facility_id,
            404,
        );

        return $actor->canManageFacilityUser($facilityUser);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var FacilityUser $actor */
        $actor = $this->user('facility');
        /** @var FacilityUser $facilityUser */
        $facilityUser = $this->route('facilityUser');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('facility_users', 'email')->ignore($facilityUser)],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/', 'max:30', Rule::unique('facility_users', 'phone')->ignore($facilityUser)],
            'role' => ['required', 'string', Rule::in(array_keys($actor->assignableFacilityUserRoles()))],
            'status' => ['required', 'string', Rule::in([FacilityUser::STATUS_ACTIVE, FacilityUser::STATUS_INACTIVE])],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'phone' => preg_replace('/[\s()-]+/', '', (string) $this->input('phone')),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'أدخل اسم الموظف.',
            'email.required' => 'أدخل البريد الإلكتروني للموظف.',
            'email.email' => 'أدخل بريدًا إلكترونيًا صحيحًا.',
            'email.unique' => 'البريد الإلكتروني مستخدم في حساب آخر.',
            'phone.required' => 'أدخل رقم هاتف الموظف.',
            'phone.regex' => 'أدخل رقم هاتف صحيحًا مع رمز الدولة.',
            'phone.unique' => 'رقم الهاتف مستخدم في حساب آخر.',
            'role.in' => 'لا يمكنك منح هذا الدور.',
            'password.confirmed' => 'كلمتا المرور غير متطابقتين.',
            'password.min' => 'كلمة المرور يجب أن تكون 8 أحرف على الأقل.',
        ];
    }
}
