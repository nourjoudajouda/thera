<?php

namespace App\Models;

use Database\Factories\FacilityDocumentPrintFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['facility_id', 'facility_user_id', 'doctor_appointment_id', 'document_type', 'document_id', 'document_reference', 'action', 'patient_name', 'actor_name', 'ip_address', 'user_agent', 'occurred_at'])]
class FacilityDocumentPrint extends Model
{
    /** @use HasFactory<FacilityDocumentPrintFactory> */
    use HasFactory;

    public const ACTION_PREVIEWED = 'previewed';

    public const ACTION_PRINT_REQUESTED = 'print_requested';

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function facilityUser(): BelongsTo
    {
        return $this->belongsTo(FacilityUser::class);
    }

    public function doctorAppointment(): BelongsTo
    {
        return $this->belongsTo(DoctorAppointment::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['document_id' => 'integer', 'occurred_at' => 'immutable_datetime'];
    }
}
