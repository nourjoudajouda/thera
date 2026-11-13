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

        return true;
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
        return array_replace((new SaveDoctorScheduleRequest)->messages(), [
            'type.in' => 'نوع الاستثناء غير صالح.',
            'date.date_format' => 'أدخل تاريخًا صحيحًا.',
            'date.after_or_equal' => 'لا يمكن تعديل استثناء بتاريخ سابق لليوم.',
            'date.before_or_equal' => 'اختر تاريخًا خلال سنة من اليوم.',
            'periods.min' => 'أضف ساعات العمل الخاصة لهذا التاريخ.',
            'periods.max' => 'الحد الأقصى أربع فترات خاصة في اليوم.',
            'note.max' => 'الملاحظة لا تزيد عن 500 حرف.',
        ]);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return array_replace((new SaveDoctorScheduleRequest)->attributes(), [
            'date' => 'تاريخ الاستثناء',
            'type' => 'نوع الاستثناء',
            'note' => 'الملاحظة',
        ]);
    }
}
