<?php

namespace App\Models;

use Database\Factories\OperationalDepartmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['facility_id', 'created_by_id', 'type', 'name', 'phone', 'email', 'address', 'is_active', 'accepts_internal_orders'])]
class OperationalDepartment extends Model
{
    /** @use HasFactory<OperationalDepartmentFactory> */
    use HasFactory;

    public const TYPES = ['pharmacy' => 'الصيدلية', 'laboratory' => 'المختبر', 'radiology' => 'الأشعة'];

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function invitation(): HasOne
    {
        return $this->hasOne(OperationalDepartmentInvitation::class);
    }

    public function manager(): HasOne
    {
        return $this->hasOne(OperationalDepartmentUser::class);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'accepts_internal_orders' => 'boolean'];
    }
}
