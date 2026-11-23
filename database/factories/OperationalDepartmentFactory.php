<?php

namespace Database\Factories;

use App\Models\Facility;
use App\Models\FacilityUser;
use App\Models\OperationalDepartment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationalDepartment>
 */
class OperationalDepartmentFactory extends Factory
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
            'created_by_id' => FacilityUser::factory(),
            'type' => fake()->randomElement(array_keys(OperationalDepartment::TYPES)),
            'name' => fake()->company(),
            'phone' => '+96279'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
            'address' => fake()->address(),
            'is_active' => true,
            'accepts_internal_orders' => true,
        ];
    }
}
