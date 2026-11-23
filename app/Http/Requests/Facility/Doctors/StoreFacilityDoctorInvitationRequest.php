<?php

namespace App\Http\Requests\Facility\Doctors;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilityUser;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFacilityDoctorInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('facility') instanceof FacilityUser
            && $this->user('facility')->canManageFacilityDoctors();
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'doctor_id' => ['nullable', 'integer', Rule::exists('doctors', 'id')],
            'name' => [Rule::requiredIf(! $this->filled('doctor_id')), 'nullable', 'string', 'max:150'],
            'email' => [Rule::requiredIf(! $this->filled('doctor_id')), 'nullable', 'email:rfc', 'max:255'],
            'specialty_id' => [
                'required',
                'integer',
                $this->filled('doctor_id')
                    ? Rule::exists('specialties', 'id')
                    : Rule::exists('facility_specialties', 'specialty_id')
                        ->where('facility_id', $this->user('facility')->facility_id),
            ],
            'role' => ['required', Rule::in(['طبيب معالج', 'طبيب زائر'])],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $facilityUser = $this->user('facility');
                $doctor = $this->filled('doctor_id')
                    ? Doctor::query()->find($this->integer('doctor_id'))
                    : Doctor::query()->where('email', $this->string('email')->toString())->first();
                $email = $doctor?->email ?? $this->string('email')->toString();

                if (! $facilityUser instanceof FacilityUser || $email === '') {
                    return;
                }

                $primarySpecialtyId = $doctor?->primarySpecialtyAssignment?->specialty_id;

                if ($primarySpecialtyId !== null && $primarySpecialtyId !== $this->integer('specialty_id')) {
                    $validator->errors()->add('specialty_id', __('facility.doctors.invitation_validation.primary_specialty'));
                }

                if ($doctor !== null && $primarySpecialtyId === null) {
                    $specialtyBelongsToFacility = $facilityUser->facility->specialtyAssignments()
                        ->where('specialty_id', $this->integer('specialty_id'))
                        ->exists();

                    if (! $specialtyBelongsToFacility) {
                        $validator->errors()->add('specialty_id', __('facility.doctors.invitation_validation.facility_specialty'));
                    }
                }

                $hasMembership = DoctorFacility::query()
                    ->where('facility_id', $facilityUser->facility_id)
                    ->whereHas('doctor', fn ($query) => $query->where('email', $email))
                    ->exists();

                if ($hasMembership) {
                    $validator->errors()->add('doctor_id', __('facility.doctors.invitation_validation.existing_membership'));
                }

                $hasPendingInvitation = FacilityDoctorInvitation::query()
                    ->where('facility_id', $facilityUser->facility_id)
                    ->where('email', $email)
                    ->where('status', FacilityDoctorInvitation::STATUS_PENDING)
                    ->exists();

                if ($hasPendingInvitation) {
                    $validator->errors()->add('email', __('facility.doctors.invitation_validation.existing_invitation'));
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => $this->filled('name') ? $this->string('name')->trim()->toString() : null,
            'email' => $this->filled('email') ? Str::lower($this->string('email')->trim()->toString()) : null,
            'role' => $this->string('role')->trim()->toString(),
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'doctor_id.exists' => __('facility.doctors.validation.doctor_unavailable'),
            'name.required' => __('facility.doctors.validation.name_required'),
            'name.max' => __('facility.doctors.validation.name_max'),
            'email.required' => __('facility.doctors.validation.email_required'),
            'email.email' => __('facility.doctors.validation.email_valid'),
            'specialty_id.required' => __('facility.doctors.validation.specialty_required'),
            'specialty_id.exists' => __('facility.doctors.validation.specialty_unavailable'),
            'role.required' => __('facility.doctors.validation.role_required'),
            'role.in' => __('facility.doctors.validation.role_invalid'),
        ];
    }
}
