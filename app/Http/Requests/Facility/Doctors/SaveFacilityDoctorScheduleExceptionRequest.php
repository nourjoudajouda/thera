<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Http\Requests\Doctor\Practice\SaveDoctorScheduleRequest;
use App\Models\DoctorFacility;
use App\Models\DoctorScheduleException;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveFacilityDoctorScheduleExceptionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $facilityUser = $this->user('facility');
        $membership = $this->route('doctorFacility');

        if (! $facilityUser instanceof FacilityUser || ! $membership instanceof DoctorFacility) {
            return false;
        }

        abort_unless($membership->facility_id === $facilityUser->facility_id, 404);

        $exception = $this->route('doctorScheduleException');

        if ($exception instanceof DoctorScheduleException) {
            abort_unless($exception->doctorSchedule->doctor_facility_id === $membership->id, 404);
        }

        return $facilityUser->canManageFacilitySchedules();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $periodRules = $this->input('type') === DoctorScheduleException::TYPE_SPECIAL
            ? array_replace(SaveDoctorScheduleRequest::periodRules(), [
                'periods' => ['required', 'array', 'min:1', 'max:4'],
            ])
            : ['periods' => ['exclude']];

        return [
            'revision' => ['required', 'integer', 'min:1'],
            'date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$today->toDateString(),
                'before_or_equal:'.$today->addYear()->toDateString(),
            ],
            'type' => ['required', Rule::in(array_keys(DoctorScheduleException::TYPES))],
            'note' => ['nullable', 'string', 'max:500'],
            ...$periodRules,
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('periods_payload')) {
            $raw = $this->input('periods_payload');
            $this->merge(['periods' => is_string($raw) ? json_decode($raw, true) : null]);
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return array_replace(__('facility_doctors.schedule_messages'), [
            'type.in' => __('facility_doctors.the_exception_type_is_invalid'),
            'date.date_format' => __('facility_doctors.enter_a_valid_date'),
            'date.after_or_equal' => __('facility_doctors.an_exception_dated_before_today_cannot_be'),
            'date.before_or_equal' => __('facility_doctors.choose_a_date_within_one_year_from'),
            'periods.min' => __('facility_doctors.add_special_working_hours_for_this_date'),
            'periods.max' => __('facility_doctors.a_day_can_have_no_more_than'),
            'note.max' => __('facility_doctors.the_note_must_not_exceed_500_characters'),
        ]);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return array_replace(__('facility_doctors.schedule_attributes'), [
            'date' => __('facility_doctors.exception_date'),
            'type' => __('facility_doctors.exception_type'),
            'note' => __('facility_doctors.note'),
        ]);
    }
}
