<?php

namespace Database\Factories;

use App\Models\Facility;
use App\Models\FacilityService;
use App\Models\Specialty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityService>
 */
class FacilityServiceFactory extends Factory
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
            'name' => fake()->unique()->words(3, true),
            'price_minor' => fake()->numberBetween(10_000, 250_000),
            'currency' => 'JOD',
            'duration_minutes' => fake()->randomElement([15, 20, 30, 45, 60]),
            'notes' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }
}
