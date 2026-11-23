<?php

namespace App\Console\Commands;

use App\Services\Facility\DoctorFacilityTerminationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('thera:finalize-facility-memberships')]
#[Description('Finalize due doctor-facility terminations and revoke operational access')]
class FinalizeDueDoctorFacilityTerminations extends Command
{
    public function handle(DoctorFacilityTerminationService $terminationService): int
    {
        $count = $terminationService->finalizeDue(
            CarbonImmutable::today(config('thera.schedule_timezone')),
        );

        $this->info("Finalized {$count} doctor-facility memberships.");

        return self::SUCCESS;
    }
}
