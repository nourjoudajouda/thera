<?php

namespace Database\Factories;

use App\Models\DiagnosticExamination;
use App\Models\OperationalDepartment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiagnosticExamination>
 */
class DiagnosticExaminationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operational_department_id' => OperationalDepartment::factory()->state(['type' => 'laboratory']),
            'name' => fake()->unique()->words(3, true),
            'requires_order' => false,
            'is_active' => true,
        ];
    }
}
