<?php

namespace App\Http\Requests\Facility\Finance;

use App\Models\DoctorPayment;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReverseFacilityCollectionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');
        $payment = $this->route('doctorPayment');

        if (! $facilityUser instanceof FacilityUser || ! $payment instanceof DoctorPayment) {
            return false;
        }

        abort_unless(
            $payment->doctorAppointment->doctorFacility()->where('facility_id', $facilityUser->facility_id)->exists(),
            404,
        );

        return $facilityUser->canManageFacilityCollections();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'revision' => ['required', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.required' => __('اكتب سبب عكس القيد.')];
    }
}
