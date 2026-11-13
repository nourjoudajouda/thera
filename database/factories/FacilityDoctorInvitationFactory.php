<?php

namespace Database\Factories;

use App\Models\Facility;
use App\Models\FacilityDoctorInvitation;
use App\Models\Specialty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityDoctorInvitation>
 */
class FacilityDoctorInvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'facility_id' => Facility::factory(),
            'doctor_id' => null,
            'specialty_id' => Specialty::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => 'طبيب معالج',
            'status' => FacilityDoctorInvitation::STATUS_PENDING,
            'responded_at' => null,
        ];
    }
}
