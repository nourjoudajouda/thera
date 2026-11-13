<?php

namespace Database\Factories;

use App\Models\FacilityUser;
use App\Models\FacilityUserEvent;
use App\Models\FacilityUserEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityUserEvent>
 */
class FacilityUserEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'facility_user_id' => FacilityUser::factory(),
            'actor_facility_user_id' => null,
            'event_type' => FacilityUserEvent::TYPE_CREATED,
            'before_role' => null,
            'after_role' => 'receptionist',
            'before_status' => null,
            'after_status' => FacilityUser::STATUS_ACTIVE,
            'created_at' => now(),
        ];
    }
}
