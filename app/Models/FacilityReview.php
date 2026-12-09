<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacilityReview extends Model
{
    protected $fillable = ['patient_id', 'user_id', 'facility_id', 'doctor_appointment_id', 'rating', 'comment', 'status', 'reviewed_by', 'review_reason'];

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
