<?php

namespace Database\Factories;

use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DoctorFacilityStaffAuthorizationEvent>
 */
class DoctorFacilityStaffAuthorizationEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'doctor_facility_staff_authorization_id' => DoctorFacilityStaffAuthorization::factory(),
            'actor_facility_user_id' => null,
            'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_GRANTED,
            'before_permissions' => null,
            'after_permissions' => ['view_appointments'],
            'before_active' => null,
            'after_active' => true,
            'created_at' => now(),
        ];
    }
}
