<?php

namespace Database\Factories;

use App\Models\DiagnosticExamination;
use App\Models\DiagnosticRequest;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiagnosticRequest>
 */
class DiagnosticRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'user_id' => fn (array $attributes) => Patient::findOrFail($attributes['patient_id'])->user_id,
            'diagnostic_examination_id' => DiagnosticExamination::factory(),
            'operational_department_id' => fn (array $attributes) => DiagnosticExamination::findOrFail($attributes['diagnostic_examination_id'])->operational_department_id,
            'examination_name' => fn (array $attributes) => DiagnosticExamination::findOrFail($attributes['diagnostic_examination_id'])->name,
            'source' => 'direct',
            'request_key' => fake()->uuid(),
            'request_fingerprint' => hash('sha256', fake()->uuid()),
        ];
    }
}
