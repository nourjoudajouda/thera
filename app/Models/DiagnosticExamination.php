<?php

namespace App\Models;

use Database\Factories\DiagnosticExaminationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiagnosticExamination extends Model
{
    /** @use HasFactory<DiagnosticExaminationFactory> */
    use HasFactory;

    protected $fillable = ['operational_department_id', 'name', 'instructions', 'requires_order', 'is_active'];

    protected function casts(): array
    {
        return ['requires_order' => 'boolean', 'is_active' => 'boolean'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(OperationalDepartment::class, 'operational_department_id');
    }
}
