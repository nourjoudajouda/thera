<?php

namespace App\Http\Requests\Facility\Appointments;

use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveFacilityAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');
        $appointment = $this->route('doctorAppointment');

        if (! $facilityUser instanceof FacilityUser) {
            return false;
        }

        if (! $appointment instanceof DoctorAppointment) {
            return true;
        }

        abort_unless($appointment->doctorFacility?->facility_id === $facilityUser->facility_id, 404);

        return $facilityUser->canAccessDoctorAppointments($appointment->doctorFacility, 'update_appointments');
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $editing = $this->route('doctorAppointment') instanceof DoctorAppointment;

        return [
            'doctor_service_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addYear()->toDateString()],
            'time' => ['required', 'date_format:H:i'],
            'patient_name' => [$editing ? 'exclude' : 'required', 'string', 'max:150'],
            'patient_phone' => [$editing ? 'exclude' : 'required', 'string', 'regex:/^\+?[0-9]{8,15}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'request_key' => [$editing ? 'exclude' : 'required', 'uuid'],
            'revision' => [$editing ? 'required' : 'exclude', 'integer', 'min:1'],
            'reason' => [$editing ? 'required' : 'exclude', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'patient_name' => $this->string('patient_name')->trim()->toString(),
            'patient_phone' => $this->string('patient_phone')->trim()->toString(),
            'notes' => $this->filled('notes') ? $this->string('notes')->trim()->toString() : null,
            'reason' => $this->filled('reason') ? $this->string('reason')->trim()->toString() : null,
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => 'هذا الحقل مطلوب.',
            'date.*' => 'اختر تاريخًا صحيحًا من اليوم وحتى سنة.',
            'time.*' => 'اختر وقتًا صحيحًا من الأوقات المتاحة.',
            'patient_phone.regex' => 'أدخل رقم هاتف من 8 إلى 15 رقمًا مع رمز الدولة عند الحاجة.',
            'request_key.*' => 'مفتاح الحجز غير صالح. افتح نموذج حجز جديد.',
            'revision.*' => 'نسخة الموعد غير صالحة. أعد فتح تفاصيله.',
            'max' => 'القيمة أطول من الحد المسموح.',
        ];
    }
}
