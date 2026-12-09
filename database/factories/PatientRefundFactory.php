<?php

namespace Database\Factories;

use App\Models\PatientBankTransfer;
use App\Models\PatientRefund;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PatientRefund> */
class PatientRefundFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'patient_bank_transfer_id' => PatientBankTransfer::factory(),
            'requested_by' => fn (array $attributes) => PatientBankTransfer::findOrFail($attributes['patient_bank_transfer_id'])->user_id,
            'request_key' => (string) Str::uuid(), 'request_fingerprint' => hash('sha256', (string) Str::uuid()),
            'amount_minor' => 5000, 'currency' => 'JOD', 'reason' => 'طلب مراجعة دفعة موعد ملغى', 'status' => 'pending', 'revision' => 1,
        ];
    }
}
