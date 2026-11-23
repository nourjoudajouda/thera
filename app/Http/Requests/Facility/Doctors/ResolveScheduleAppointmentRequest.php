<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveScheduleAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $actor = $this->user('facility');
        $membership = $this->route('doctorFacility');
        $appointment = $this->route('doctorAppointment');
        if (! $actor instanceof FacilityUser || ! $membership instanceof DoctorFacility || ! $appointment instanceof DoctorAppointment) {
            return false;
        }
        abort_unless($membership->facility_id === $actor->facility_id && $appointment->doctor_facility_id === $membership->id, 404);

        return $actor->canManageFacilitySchedules()
            && $actor->canAccessDoctorAppointments($membership, $this->input('action') === 'cancelled' ? 'cancel_appointments' : 'update_appointments');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));

        return [
            'action' => ['required', Rule::in(['rescheduled', 'cancelled'])],
            'revision' => ['required', 'integer', 'min:1'],
            'schedule_revision' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'date' => ['exclude_unless:action,rescheduled', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addYear()->toDateString()],
            'time' => ['exclude_unless:action,rescheduled', 'required', 'date_format:H:i'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.required' => __('اكتب سبب معالجة الموعد المتأثر.'), 'reason.min' => __('اكتب سببًا واضحًا من ثلاثة أحرف على الأقل.')];
    }
}
