<?php

namespace App\Observers;

use App\Models\DoctorPrescription;
use App\Services\FacilityNotificationService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class DoctorPrescriptionObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly FacilityNotificationService $notifications) {}

    public function updated(DoctorPrescription $doctorPrescription): void
    {
        if ($doctorPrescription->wasChanged('approved_at') && $doctorPrescription->approved_at) {
            $this->notifications->prescriptionApproved($doctorPrescription);
        }
    }
}
