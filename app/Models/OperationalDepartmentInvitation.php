<?php

namespace App\Models;

use Database\Factories\OperationalDepartmentInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['operational_department_id', 'invited_by_id', 'name', 'email', 'token_hash', 'status', 'expires_at', 'accepted_at'])]
class OperationalDepartmentInvitation extends Model
{
    /** @use HasFactory<OperationalDepartmentInvitationFactory> */
    use HasFactory;

    public function department(): BelongsTo
    {
        return $this->belongsTo(OperationalDepartment::class, 'operational_department_id');
    }

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime'];
    }
}
