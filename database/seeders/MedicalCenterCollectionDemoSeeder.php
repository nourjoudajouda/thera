<?php

namespace Database\Seeders;

use App\Models\DoctorAppointment;
use App\Models\DoctorPayment;
use App\Models\Facility;
use App\Models\FacilityUser;
use App\Services\Finance\AppointmentCollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MedicalCenterCollectionDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Medical-center collection demo data can only be seeded locally or while testing.');
        }

        $owner = FacilityUser::query()->where('email', 'center@thera.test')->with('facility')->firstOrFail();
        $finance = FacilityUser::query()->where('email', 'finance@thera.test')->firstOrFail();
        $facility = $owner->facility;

        if (! $facility instanceof Facility || $finance->facility_id !== $facility->id) {
            throw new RuntimeException('The demo collection accounts are not linked to the same medical center.');
        }

        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $appointments = DoctorAppointment::query()
            ->whereHas('doctorFacility', fn ($query) => $query->whereBelongsTo($facility))
            ->whereIn('status', ['confirmed', 'completed'])
            ->where('is_test', false)
            ->where('starts_at', '>=', $today->utc())
            ->where('starts_at', '<', $today->addDays(22)->utc())
            ->withSum('payments as paid_minor', 'amount_minor')
            ->orderBy('starts_at')
            ->take(8)
            ->get();
        $created = 0;

        foreach ($appointments as $index => $appointment) {
            if ($appointment->remainingMinor() <= 0) {
                continue;
            }

            $method = in_array($index % 8, [1, 4, 7], true) ? 'bank_transfer' : 'cash';
            $requestKey = $this->deterministicUuid("collection:{$appointment->id}:{$method}");

            if (DoctorPayment::query()->where('doctor_id', $appointment->doctor_id)->where('request_key', $requestKey)->exists()) {
                continue;
            }

            $amountMinor = $index % 3 === 0
                ? $appointment->remainingMinor()
                : max(1000, intdiv($appointment->remainingMinor(), 2));
            $transferProof = $method === 'bank_transfer'
                ? $this->demoTransferProof($facility->id, $appointment, $amountMinor)
                : null;

            app(AppointmentCollectionService::class)->record(
                $appointment,
                $amountMinor,
                $method,
                null,
                'بيانات تحصيل تجريبية لعرض السيناريو المالي داخل المركز.',
                $appointment->revision,
                $requestKey,
                $finance,
                $transferProof,
            );
            $created++;
        }

        $this->command?->info("Medical-center collection demo ready: {$created} new entries. No banking transaction was executed.");
    }

    /** @return array{path: string, original_name: string, mime_type: string, size: int, checksum: string} */
    private function demoTransferProof(int $facilityId, DoctorAppointment $appointment, int $amountMinor): array
    {
        $path = "facility-collections/{$facilityId}/demo-transfer-{$appointment->id}.png";

        if (! Storage::disk('local')->exists($path)) {
            $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);

            if (function_exists('imagecreatetruecolor')) {
                $image = imagecreatetruecolor(900, 520);
                $white = imagecolorallocate($image, 255, 255, 255);
                $navy = imagecolorallocate($image, 18, 35, 61);
                $blue = imagecolorallocate($image, 5, 153, 237);
                $gray = imagecolorallocate($image, 100, 116, 139);
                imagefill($image, 0, 0, $white);
                imagefilledrectangle($image, 0, 0, 900, 86, $navy);
                imagestring($image, 5, 34, 32, 'THERA MEDICAL CENTER - BANK TRANSFER PROOF', $white);
                imagestring($image, 5, 54, 145, 'DEMO TRANSFER RECEIPT', $blue);
                imagestring($image, 5, 54, 215, 'Appointment: #'.$appointment->id, $navy);
                imagestring($image, 5, 54, 285, 'Amount: '.DoctorAppointment::formatMoney($amountMinor, $appointment->currency).' '.$appointment->currency, $navy);
                imagestring($image, 5, 54, 355, 'Reference: DEMO-TRANSFER-'.str_pad((string) $appointment->id, 6, '0', STR_PAD_LEFT), $gray);
                imagestring($image, 3, 54, 455, 'Display fixture only - no banking transaction was executed.', $gray);
                ob_start();
                imagepng($image);
                $generatedBytes = ob_get_clean();
                imagedestroy($image);

                if (is_string($generatedBytes)) {
                    $bytes = $generatedBytes;
                }
            }

            if (! is_string($bytes) || ! Storage::disk('local')->put($path, $bytes)) {
                throw new RuntimeException('Failed to store the demo bank-transfer proof.');
            }
        }

        return [
            'path' => $path,
            'original_name' => "demo-transfer-{$appointment->id}.png",
            'mime_type' => 'image/png',
            'size' => Storage::disk('local')->size($path),
            'checksum' => hash_file('sha256', Storage::disk('local')->path($path)),
        ];
    }

    private function deterministicUuid(string $value): string
    {
        $hash = hash('sha256', "thera-medical-center-collection-demo:{$value}");

        return sprintf(
            '%s-%s-5%s-a%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }
}
