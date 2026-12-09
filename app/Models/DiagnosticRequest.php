<?php

namespace App\Models;

use Database\Factories\DiagnosticRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiagnosticRequest extends Model
{
    /** @use HasFactory<DiagnosticRequestFactory> */
    use HasFactory;

    public const TRANSITIONS = [
        'pending' => ['needs_information', 'accepted', 'rejected'],
        'needs_information' => ['rejected'],
        'accepted' => ['in_progress', 'rejected'],
        'in_progress' => ['completed', 'rejected'],
    ];

    public const STATUSES = [
        'pending' => 'بانتظار المراجعة',
        'needs_information' => 'يحتاج استكمالًا',
        'accepted' => 'مقبول',
        'rejected' => 'مرفوض',
        'in_progress' => 'قيد التنفيذ',
        'completed' => 'مكتمل',
    ];

    protected $fillable = ['patient_id', 'user_id', 'operational_department_id', 'diagnostic_examination_id', 'doctor_diagnostic_order_id', 'examination_name', 'source', 'status', 'notes', 'additional_notes', 'response_note', 'attachments', 'reviewed_by_id', 'revision', 'request_key', 'request_fingerprint'];

    protected $attributes = ['status' => 'pending', 'revision' => 1];

    protected $hidden = ['attachments', 'request_key', 'request_fingerprint'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'revision' => 'integer'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(OperationalDepartment::class, 'operational_department_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
