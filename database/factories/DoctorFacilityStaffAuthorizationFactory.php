<?php

namespace Database\Factories;

use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\FacilityUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DoctorFacilityStaffAuthorization>
 */
class DoctorFacilityStaffAuthorizationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'doctor_facility_id' => DoctorFacility::factory(),
            'facility_user_id' => function (array $attributes): int {
                $membership = DoctorFacility::query()->findOrFail($attributes['doctor_facility_id']);

                return FacilityUser::factory()->create([
                    'facility_id' => $membership->facility_id,
                    'role' => 'receptionist',
                ])->id;
            },
            'granted_by_id' => null,
            'permissions' => ['view_appointments'],
            'is_active' => true,
        ];
    }
}
