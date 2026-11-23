<?php

namespace App\Models;

use Database\Factories\SpecialtyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['parent_id', 'name_ar', 'name_en', 'is_active'])]
class Specialty extends Model
{
    /** @use HasFactory<SpecialtyFactory> */
    use HasFactory;

    public function nameForLocale(): string
    {
        return (string) (app()->isLocale('en') ? ($this->name_en ?: $this->name_ar) : $this->name_ar);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function doctorAssignments(): HasMany
    {
        return $this->hasMany(DoctorSpecialty::class);
    }

    public function facilityAssignments(): HasMany
    {
        return $this->hasMany(FacilitySpecialty::class);
    }

    public function facilityServices(): HasMany
    {
        return $this->hasMany(FacilityService::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
