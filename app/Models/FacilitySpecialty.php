<?php

namespace App\Models;

use Database\Factories\FacilitySpecialtyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['facility_id', 'specialty_id'])]
class FacilitySpecialty extends Model
{
    /** @use HasFactory<FacilitySpecialtyFactory> */
    use HasFactory;

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }
}
