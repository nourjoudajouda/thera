<?php

namespace App\Observers;

use App\Models\DoctorDiagnosticOrder;
use App\Services\FacilityNotificationService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class DoctorDiagnosticOrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly FacilityNotificationService $notifications) {}

    public function updated(DoctorDiagnosticOrder $doctorDiagnosticOrder): void
    {
        if ($doctorDiagnosticOrder->wasChanged('approved_at') && $doctorDiagnosticOrder->approved_at) {
            $this->notifications->diagnosticOrderApproved($doctorDiagnosticOrder);
        }
    }
}
