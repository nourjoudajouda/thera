<?php

namespace App\Http\Requests\Facility\Notifications;

use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendFacilityTestNotificationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');

        return ! app()->isProduction()
            && $facilityUser instanceof FacilityUser
            && $facilityUser->canViewFacilityAuditLog();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'channels' => ['required', 'array', 'min:1', 'max:3'],
            'channels.*' => ['required', 'distinct', Rule::in(['push', 'sms', 'email'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'channels.required' => __('اختر قناة واحدة على الأقل لإرسال الاختبار.'),
            'channels.min' => __('اختر قناة واحدة على الأقل لإرسال الاختبار.'),
            'channels.*.in' => __('إحدى قنوات الاختبار المحددة غير صالحة.'),
            'channels.*.distinct' => __('لا يمكن تكرار قناة الاختبار.'),
        ];
    }
}
