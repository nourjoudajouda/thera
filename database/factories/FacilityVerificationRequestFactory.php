<?php

namespace Database\Factories;

use App\Models\Facility;
use App\Models\FacilityVerificationRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityVerificationRequest>
 */
class FacilityVerificationRequestFactory extends Factory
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
            'status' => FacilityVerificationRequest::STATUS_DRAFT,
            'license_number' => fake()->bothify('MC-####-????'),
            'license_issuer' => 'وزارة الصحة',
            'documents' => [],
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'reference' => 'FVR-'.now()->format('Y').'-'.fake()->unique()->numerify('######'),
            'status' => FacilityVerificationRequest::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'profile_snapshot' => ['name' => 'مركز طبي تجريبي'],
        ]);
    }
}
