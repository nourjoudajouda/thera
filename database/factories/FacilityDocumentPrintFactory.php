<?php

namespace Database\Factories;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\Facility;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilityDocumentPrint>
 */
class FacilityDocumentPrintFactory extends Factory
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
            'facility_user_id' => fn (array $attributes): int => FacilityUser::factory()->create(['facility_id' => $attributes['facility_id']])->id,
            'doctor_appointment_id' => function (array $attributes): int {
                $membership = DoctorFacility::factory()->create(['facility_id' => $attributes['facility_id']]);

                return DoctorAppointment::factory()->create([
                    'doctor_facility_id' => $membership->id,
                    'doctor_id' => $membership->doctor_id,
                ])->id;
            },
            'document_type' => 'prescription',
            'document_id' => fake()->numberBetween(1, 9999),
            'document_reference' => 'RX-'.fake()->numberBetween(1, 9999),
            'action' => FacilityDocumentPrint::ACTION_PRINT_REQUESTED,
            'patient_name' => fake()->name(),
            'actor_name' => fake()->name(),
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'occurred_at' => now(),
        ];
    }
}
