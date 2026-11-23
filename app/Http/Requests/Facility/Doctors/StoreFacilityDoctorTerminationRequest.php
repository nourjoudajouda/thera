<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Models\DoctorFacility;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreFacilityDoctorTerminationRequest extends FormRequest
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

        return $facilityUser->canManageDoctorStaffAuthorizations();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'termination_effective_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.CarbonImmutable::today(config('thera.schedule_timezone'))->toDateString(),
                'before_or_equal:'.CarbonImmutable::today(config('thera.schedule_timezone'))->addYear()->toDateString(),
            ],
            'termination_reason' => ['required', 'string', 'min:10', 'max:1000'],
            'financial_reviewed' => ['accepted'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'termination_reason' => $this->string('termination_reason')->trim()->toString(),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'termination_effective_on.required' => __('facility_doctors.choose_the_relationship_end_date'),
            'termination_effective_on.date_format' => __('facility_doctors.the_end_date_is_invalid'),
            'termination_effective_on.after_or_equal' => __('facility_doctors.the_end_date_cannot_be_before_today'),
            'termination_effective_on.before_or_equal' => __('facility_doctors.termination_may_be_scheduled_up_to_one'),
            'termination_reason.required' => __('facility_doctors.enter_the_reason_for_termination'),
            'termination_reason.min' => __('facility_doctors.enter_a_clear_reason_of_at_least'),
            'termination_reason.max' => __('facility_doctors.the_termination_reason_is_too_long'),
            'financial_reviewed.accepted' => __('facility_doctors.confirm_that_you_reviewed_the_related_collections'),
        ];
    }
}
