<?php

namespace App\Models;

use Database\Factories\FacilityDoctorInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['facility_id', 'doctor_id', 'specialty_id', 'name', 'email', 'role', 'status', 'responded_at'])]
class FacilityDoctorInvitation extends Model
{
    /** @use HasFactory<FacilityDoctorInvitationFactory> */
    use HasFactory;

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_PENDING = 'pending';

    public const STATUS_REJECTED = 'rejected';

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }
}
