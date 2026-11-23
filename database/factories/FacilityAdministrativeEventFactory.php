<?php

namespace Database\Factories;

use App\Models\Facility;
use App\Models\FacilityAdministrativeEvent;
use App\Models\FacilityUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityAdministrativeEvent>
 */
class FacilityAdministrativeEventFactory extends Factory
{
    protected $model = FacilityAdministrativeEvent::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'facility_id' => Facility::factory(),
            'actor_facility_user_id' => null,
            'action' => 'updated',
            'subject_type' => 'facility',
            'subject_id' => null,
            'subject_label' => fake()->company(),
            'context_label' => null,
            'reason' => null,
            'before' => ['status' => 'inactive'],
            'after' => ['status' => 'active'],
            'occurred_at' => now('UTC'),
        ];
    }

    public function byFacilityUser(FacilityUser $facilityUser): static
    {
        return $this->state(fn (): array => [
            'facility_id' => $facilityUser->facility_id,
            'actor_facility_user_id' => $facilityUser->id,
        ]);
    }
}
