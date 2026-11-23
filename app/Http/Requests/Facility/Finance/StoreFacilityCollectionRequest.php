<?php

namespace App\Http\Requests\Facility\Finance;

use App\Models\DoctorAppointment;
use App\Models\DoctorPayment;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFacilityCollectionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');
        $appointment = $this->route('doctorAppointment');

        if (! $facilityUser instanceof FacilityUser || ! $appointment instanceof DoctorAppointment) {
            return false;
        }

        abort_unless($appointment->doctorFacility()->where('facility_id', $facilityUser->facility_id)->exists(), 404);

        return $facilityUser->canManageFacilityCollections();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $appointment = $this->route('doctorAppointment');
        $currency = $appointment instanceof DoctorAppointment ? $appointment->currency : 'JOD';
        $decimals = (int) config('thera.currencies.'.$currency.'.decimals', 2);

        return [
            'amount' => ['required', 'string', 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,'.$decimals.'})?\z/'],
            'method' => ['required', Rule::in(array_keys(DoctorPayment::METHODS))],
            'transfer_proof' => [
                'required_if:method,bank_transfer',
                'prohibited_unless:method,bank_transfer',
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'extensions:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'reason' => ['nullable', 'string', 'max:500'],
            'revision' => ['required', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'amount.regex' => __('أدخل مبلغًا صحيحًا وفق دقة عملة الموعد، بدون فواصل آلاف أو صيغة أسية.'),
            'transfer_proof.required_if' => __('أرفق صورة الحوالة عند اختيار التحويل البنكي.'),
            'transfer_proof.image' => __('يجب أن يكون إثبات التحويل صورة صالحة.'),
            'transfer_proof.mimes' => __('صورة الحوالة يجب أن تكون JPG أو PNG أو WebP.'),
            'transfer_proof.extensions' => __('امتداد صورة الحوالة غير مسموح.'),
            'transfer_proof.max' => __('يجب ألا يزيد حجم صورة الحوالة عن 5 ميجابايت.'),
            'transfer_proof.prohibited_unless' => __('يمكن إرفاق صورة الحوالة مع التحويل البنكي فقط.'),
            'request_key.required' => __('أعد فتح نموذج التحصيل ثم حاول مجددًا.'),
        ];
    }
}
