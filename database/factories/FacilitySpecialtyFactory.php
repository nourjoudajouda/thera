<?php

namespace Database\Factories;

use App\Models\Facility;
use App\Models\FacilitySpecialty;
use App\Models\Specialty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilitySpecialty>
 */
class FacilitySpecialtyFactory extends Factory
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
            'specialty_id' => Specialty::factory(),
        ];
    }
}
