<?php

namespace App\Models;

use Database\Factories\FacilityVerificationRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'facility_id',
    'decided_by',
    'reference',
    'status',
    'license_number',
    'license_issuer',
    'documents',
    'profile_snapshot',
    'submitted_at',
    'decided_at',
    'rejection_reason',
])]
class FacilityVerificationRequest extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_CHANGES_REQUIRED = 'changes_required';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const DOCUMENT_LICENSE = 'license';

    public const DOCUMENT_REGISTRATION = 'registration';

    public const DOCUMENT_REPRESENTATIVE_IDENTITY = 'representative_identity';

    public const DOCUMENT_ACCOUNT_AUTHORIZATION = 'account_authorization';

    /** @use HasFactory<FacilityVerificationRequestFactory> */
    use HasFactory;

    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'decided_by');
    }

    /** @return array<string, string> */
    public static function requiredDocumentLabels(): array
    {
        return [
            self::DOCUMENT_LICENSE => 'نسخة ترخيص المركز الطبي',
            self::DOCUMENT_REGISTRATION => 'إثبات تسجيل أو نشاط المنشأة',
        ];
    }

    /** @return array<string, string> */
    public static function optionalDocumentLabels(): array
    {
        return [
            self::DOCUMENT_REPRESENTATIVE_IDENTITY => 'هوية ممثل المركز',
            self::DOCUMENT_ACCOUNT_AUTHORIZATION => 'تفويض إدارة حساب المركز',
        ];
    }

    /** @return array<string, string> */
    public static function documentLabels(): array
    {
        return [
            ...self::requiredDocumentLabels(),
            ...self::optionalDocumentLabels(),
        ];
    }

    public function hasAllRequiredDocuments(): bool
    {
        $documents = $this->documents ?? [];

        return collect(array_keys(self::requiredDocumentLabels()))
            ->every(fn (string $type): bool => filled($documents[$type]['path'] ?? null));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'documents' => 'array',
            'profile_snapshot' => 'array',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }
}
