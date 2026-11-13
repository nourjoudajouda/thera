<?php

namespace App\Models;

use Database\Factories\FacilityServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['facility_id', 'specialty_id', 'name', 'price_minor', 'currency', 'duration_minutes', 'notes', 'is_active'])]
class FacilityService extends Model
{
    /** @use HasFactory<FacilityServiceFactory> */
    use HasFactory;

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    public function doctorServices(): HasMany
    {
        return $this->hasMany(DoctorService::class);
    }

    public function priceForDisplay(): string
    {
        return rtrim(rtrim(number_format($this->price_minor / 1000, 3, '.', ''), '0'), '.');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
