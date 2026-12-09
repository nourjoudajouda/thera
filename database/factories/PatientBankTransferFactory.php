<?php

namespace Database\Factories;

use App\Models\DoctorAppointment;
use App\Models\PatientBankTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PatientBankTransfer>
 */
class PatientBankTransferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'doctor_appointment_id' => DoctorAppointment::factory(),
            'user_id' => User::factory(),
            'request_key' => (string) Str::uuid(),
            'request_fingerprint' => hash('sha256', (string) Str::uuid()),
            'amount_minor' => 5000,
            'currency' => 'JOD',
            'proof' => ['path' => 'patient-bank-transfers/example.pdf', 'checksum' => hash('sha256', 'example'), 'mime_type' => 'application/pdf', 'size' => 100],
            'status' => 'pending',
            'review_expires_at' => now()->addDay(),
        ];
    }
}
