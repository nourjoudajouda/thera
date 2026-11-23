<?php

namespace App\Models;

use Database\Factories\OperationalDepartmentUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['operational_department_id', 'name', 'email', 'password', 'status', 'email_verified_at'])]
class OperationalDepartmentUser extends Authenticatable
{
    /** @use HasFactory<OperationalDepartmentUserFactory> */
    use HasFactory;

    protected $hidden = ['password', 'remember_token'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(OperationalDepartment::class, 'operational_department_id');
    }

    protected function casts(): array
    {
        return ['password' => 'hashed', 'email_verified_at' => 'immutable_datetime'];
    }
}
