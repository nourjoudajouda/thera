<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateFacilityVerificationApprovalRequest;
use App\Models\Facility;
use App\Models\FacilityVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FacilityVerificationApprovalController extends Controller
{
    public function show(FacilityVerificationRequest $facilityVerificationRequest): View
    {
        abort_if($facilityVerificationRequest->status === FacilityVerificationRequest::STATUS_DRAFT, 404);

        $facilityVerificationRequest->load([
            'facility.users:id,facility_id,name,email,phone,role,status',
            'facility.specialtyAssignments.specialty:id,name_ar',
            'facility.services.specialty:id,name_ar',
            'decidedBy:id,name',
        ]);

        $documents = collect(FacilityVerificationRequest::documentLabels())
            ->map(function (string $label, string $type) use ($facilityVerificationRequest): array {
                $document = $facilityVerificationRequest->documents[$type] ?? null;

                return [
                    'type' => $type,
                    'label' => $label,
                    'required' => array_key_exists($type, FacilityVerificationRequest::requiredDocumentLabels()),
                    'uploaded' => is_array($document),
                    'original_name' => is_array($document) ? $document['original_name'] : null,
                    'mime_type' => is_array($document) ? $document['mime_type'] ?? null : null,
                    'size' => is_array($document) ? $document['size'] ?? null : null,
                    'download_url' => is_array($document)
                        ? route('admin.approvals.facility-verifications.document', [$facilityVerificationRequest, $type])
                        : null,
                ];
            })->values();
        $snapshot = $facilityVerificationRequest->profile_snapshot ?? [];
        $snapshotSpecialties = collect($snapshot['specialties'] ?? []);
        $snapshotServices = collect($snapshot['services'] ?? []);

        if ($snapshotSpecialties->isEmpty()) {
            $snapshotSpecialties = $facilityVerificationRequest->facility->specialtyAssignments
                ->map(fn ($assignment): array => [
                    'id' => $assignment->specialty_id,
                    'name' => $assignment->specialty->name_ar,
                ]);
        }

        if ($snapshotServices->isEmpty()) {
            $snapshotServices = $facilityVerificationRequest->facility->services
                ->map(fn ($service): array => [
                    'id' => $service->id,
                    'specialty_id' => $service->specialty_id,
                    'name' => $service->name,
                    'price_minor' => $service->price_minor,
                    'currency' => $service->currency,
                    'duration_minutes' => $service->duration_minutes,
                    'is_active' => $service->is_active,
                ]);
        }

        return view('admin.approvals.facility-verifications.show', [
            'facilityVerificationRequest' => $facilityVerificationRequest,
            'facility' => $facilityVerificationRequest->facility,
            'documents' => $documents,
            'snapshot' => $snapshot,
            'snapshotServices' => $snapshotServices,
            'snapshotSpecialties' => $snapshotSpecialties,
            'history' => $facilityVerificationRequest->facility->verificationRequests()
                ->with('decidedBy:id,name')
                ->whereNotNull('submitted_at')
                ->latest('submitted_at')
                ->latest('id')
                ->get(),
        ]);
    }

    public function update(
        UpdateFacilityVerificationApprovalRequest $request,
        FacilityVerificationRequest $facilityVerificationRequest,
    ): RedirectResponse {
        $validated = $request->validated();
        $adminId = $request->user('admin')->getAuthIdentifier();

        DB::transaction(function () use ($facilityVerificationRequest, $validated, $adminId): void {
            $verificationRequest = FacilityVerificationRequest::query()
                ->lockForUpdate()
                ->findOrFail($facilityVerificationRequest->id);
            abort_unless(
                $verificationRequest->status === FacilityVerificationRequest::STATUS_SUBMITTED,
                409,
                'تمت معالجة طلب اعتماد المركز مسبقًا.',
            );

            $facility = Facility::query()->lockForUpdate()->findOrFail($verificationRequest->facility_id);
            $requestStatus = match ($validated['decision']) {
                'approve' => FacilityVerificationRequest::STATUS_APPROVED,
                'changes_required' => FacilityVerificationRequest::STATUS_CHANGES_REQUIRED,
                default => FacilityVerificationRequest::STATUS_REJECTED,
            };
            $facilityStatus = match ($validated['decision']) {
                'approve' => 'verified',
                'changes_required' => 'changes_required',
                default => 'rejected',
            };

            $verificationRequest->update([
                'status' => $requestStatus,
                'decided_by' => $adminId,
                'decided_at' => now(),
                'rejection_reason' => $validated['decision'] === 'approve' ? null : $validated['review_note'],
            ]);
            $facility->update([
                'verification_status' => $facilityStatus,
                ...($validated['decision'] === 'approve' ? ['is_active' => true] : []),
            ]);
        });

        $message = match ($validated['decision']) {
            'approve' => 'تم اعتماد المركز الطبي بنجاح.',
            'changes_required' => 'تم إرسال طلب استكمال إلى المركز مع ملاحظات المراجعة.',
            default => 'تم رفض طلب اعتماد المركز وحفظ السبب.',
        };

        return redirect()->route('admin.approvals.index')->with('status', $message);
    }
}
