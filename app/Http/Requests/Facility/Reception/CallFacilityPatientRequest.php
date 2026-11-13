<?php

namespace App\Http\Requests\Facility\Reception;

use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CallFacilityPatientRequest extends FormRequest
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

        abort_unless($appointment->doctorFacility?->facility_id === $facilityUser->facility_id, 404);

        return $facilityUser->canAccessDoctorAppointments($appointment->doctorFacility, 'manage_waiting_queue');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'revision.*' => 'تغيّرت بيانات الموعد. حدّث قائمة الانتظار قبل الاستدعاء.',
        ];
    }
}
