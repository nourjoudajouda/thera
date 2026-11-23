<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Onboarding\StoreFacilityVerificationDocumentRequest;
use App\Http\Requests\Facility\Onboarding\SubmitFacilityVerificationRequest;
use App\Http\Requests\Facility\Onboarding\UpdateFacilityVerificationDetailsRequest;
use App\Models\Facility;
use App\Models\FacilityVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class FacilityVerificationController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        $facility = $this->facility($request);
        $facility->load(['specialtyAssignments.specialty', 'services.specialty']);

        if (! $this->servicesAreComplete($facility)) {
            return redirect()->route('facility.onboarding.services.edit')
                ->withErrors(['verification' => __('أضف تخصصًا وخدمة نشطة واحدة على الأقل قبل الانتقال إلى وثائق الاعتماد.')]);
        }

        $draftRequest = $facility->verificationRequests()
            ->where('status', FacilityVerificationRequest::STATUS_DRAFT)
            ->latest()
            ->first();
        $latestRequest = $facility->verificationRequests()
            ->where('status', '!=', FacilityVerificationRequest::STATUS_DRAFT)
            ->latest('submitted_at')
            ->latest('id')
            ->first();
        $verificationRequest = $draftRequest ?? $latestRequest;

        if ($latestRequest?->status === FacilityVerificationRequest::STATUS_SUBMITTED
            || $latestRequest?->status === FacilityVerificationRequest::STATUS_APPROVED) {
            return redirect()->route('facility.onboarding.verification.status');
        }

        $verificationDocuments = collect(FacilityVerificationRequest::documentLabels())
            ->map(function (string $label, string $type) use ($verificationRequest): array {
                $document = $verificationRequest?->documents[$type] ?? null;

                return [
                    'type' => $type,
                    'label' => $label,
                    'required' => array_key_exists($type, FacilityVerificationRequest::requiredDocumentLabels()),
                    'uploaded' => is_array($document),
                    'original_name' => is_array($document) ? $document['original_name'] : null,
                    'size' => is_array($document) ? $document['size'] : null,
                    'download_url' => is_array($document) && $verificationRequest
                        ? route('facility.onboarding.verification.documents.download', [$verificationRequest, $type])
                        : null,
                ];
            })
            ->values();

        return view('facility.onboarding.documents', [
            'facility' => $facility,
            'facilityUser' => $request->user('facility'),
            'draftRequest' => $draftRequest,
            'latestRequest' => $latestRequest,
            'verificationRequest' => $verificationRequest,
            'verificationDocuments' => $verificationDocuments,
            'requiredDocumentsCount' => count(FacilityVerificationRequest::requiredDocumentLabels()),
            'uploadedRequiredDocumentsCount' => $verificationDocuments->where('required', true)->where('uploaded', true)->count(),
        ]);
    }

    public function updateDetails(UpdateFacilityVerificationDetailsRequest $request): JsonResponse|RedirectResponse
    {
        $facility = $this->facility($request);

        DB::transaction(function () use ($facility, $request): void {
            $facility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
            $this->ensureCanApply($facility);
            $this->draft($facility)->update($request->validated());
        });

        return $this->respond($request, __('تم حفظ بيانات الترخيص.'), route('facility.onboarding.verification.edit'));
    }

    public function storeDocument(StoreFacilityVerificationDocumentRequest $request): JsonResponse|RedirectResponse
    {
        $facility = $this->facility($request);
        $path = null;
        $oldPath = null;

        try {
            DB::transaction(function () use ($facility, $request, &$path, &$oldPath): void {
                $facility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
                $this->ensureCanApply($facility);
                $verificationRequest = $this->draft($facility);
                $documentType = $request->string('document_type')->toString();
                $file = $request->file('document');
                $path = $file->store("facility-verification-documents/{$facility->id}", 'local');
                abort_unless(is_string($path), 500, __('تعذر حفظ المستند.'));

                $documents = $verificationRequest->documents ?? [];
                $oldPath = $documents[$documentType]['path'] ?? null;
                $documents[$documentType] = [
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'uploaded_at' => now()->toISOString(),
                ];
                $verificationRequest->update(['documents' => $documents]);
            });
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        if (is_string($oldPath) && $oldPath !== $path && ! $this->documentIsStillReferenced($facility, $oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        return $this->respond($request, __('تم رفع المستند بنجاح.'), route('facility.onboarding.verification.edit'));
    }

    public function destroyDocument(Request $request, string $documentType): JsonResponse|RedirectResponse
    {
        abort_unless(array_key_exists($documentType, FacilityVerificationRequest::documentLabels()), 404);

        $facility = $this->facility($request);
        $removedPath = null;

        DB::transaction(function () use ($facility, $documentType, &$removedPath): void {
            $facility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
            $this->ensureCanApply($facility);
            $verificationRequest = $this->draft($facility);
            $documents = $verificationRequest->documents ?? [];
            $removedPath = $documents[$documentType]['path'] ?? null;
            unset($documents[$documentType]);
            $verificationRequest->update(['documents' => $documents]);
        });

        if (is_string($removedPath) && ! $this->documentIsStillReferenced($facility, $removedPath)) {
            Storage::disk('local')->delete($removedPath);
        }

        return $this->respond($request, __('تم حذف المستند من المسودة.'), route('facility.onboarding.verification.edit'));
    }

    public function submit(SubmitFacilityVerificationRequest $request): JsonResponse|RedirectResponse
    {
        $facility = $this->facility($request);

        DB::transaction(function () use ($facility): void {
            $facility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
            $facility->load(['specialtyAssignments.specialty', 'services.specialty']);
            $this->ensureCanApply($facility);
            $verificationRequest = $facility->verificationRequests()
                ->where('status', FacilityVerificationRequest::STATUS_DRAFT)
                ->lockForUpdate()
                ->latest()
                ->first();

            if (! $verificationRequest) {
                throw ValidationException::withMessages(['verification' => __('أدخل بيانات الترخيص وارفع المستندات المطلوبة قبل إرسال الطلب.')]);
            }

            if (! $this->servicesAreComplete($facility)) {
                throw ValidationException::withMessages(['verification' => __('أكمل بيانات المركز وأضف تخصصًا وخدمة نشطة قبل إرسال الطلب.')]);
            }

            if (! filled($verificationRequest->license_number) || ! filled($verificationRequest->license_issuer)) {
                throw ValidationException::withMessages(['verification' => __('أدخل رقم ترخيص المنشأة والجهة المصدرة قبل إرسال الطلب.')]);
            }

            if (! $verificationRequest->hasAllRequiredDocuments()) {
                throw ValidationException::withMessages(['verification' => __('ارفع جميع وثائق الاعتماد الأساسية قبل إرسال الطلب.')]);
            }

            if ($facility->verificationRequests()->where('status', FacilityVerificationRequest::STATUS_SUBMITTED)
                ->whereKeyNot($verificationRequest->id)->exists()) {
                throw ValidationException::withMessages(['verification' => __('يوجد طلب اعتماد قيد المراجعة بالفعل.')]);
            }

            $verificationRequest->update([
                'reference' => 'FVR-'.now()->format('Y').'-'.str_pad((string) $verificationRequest->id, 6, '0', STR_PAD_LEFT),
                'status' => FacilityVerificationRequest::STATUS_SUBMITTED,
                'profile_snapshot' => $this->profileSnapshot($facility),
                'submitted_at' => now(),
                'decided_at' => null,
                'decided_by' => null,
                'rejection_reason' => null,
            ]);
            $facility->update(['verification_status' => 'pending']);
        });

        $statusUrl = route('facility.onboarding.verification.status');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('تم إرسال طلب اعتماد المركز إلى الإدارة بنجاح.'),
                'navigate' => true,
                'url' => $statusUrl,
            ]);
        }

        return redirect()->to($statusUrl)->with('status', __('تم إرسال طلب اعتماد المركز إلى الإدارة بنجاح.'));
    }

    public function status(Request $request): View|RedirectResponse
    {
        $facility = $this->facility($request);
        $facility->load(['specialtyAssignments.specialty', 'services']);
        $verificationRequest = $facility->verificationRequests()
            ->with('decidedBy:id,name')
            ->where('status', '!=', FacilityVerificationRequest::STATUS_DRAFT)
            ->latest('submitted_at')
            ->latest('id')
            ->first();

        if (! $verificationRequest) {
            return redirect()->route('facility.onboarding.verification.edit');
        }

        return view('facility.onboarding.status', [
            'facility' => $facility,
            'facilityUser' => $request->user('facility'),
            'verificationRequest' => $verificationRequest,
            'verificationHistory' => $facility->verificationRequests()
                ->with('decidedBy:id,name')
                ->whereNotNull('submitted_at')
                ->latest('submitted_at')
                ->latest('id')
                ->get(),
        ]);
    }

    public function download(Request $request, FacilityVerificationRequest $facilityVerificationRequest, string $documentType): StreamedResponse
    {
        $facility = $this->facility($request);
        abort_unless($facilityVerificationRequest->facility_id === $facility->id, 404);
        abort_unless(array_key_exists($documentType, FacilityVerificationRequest::documentLabels()), 404);

        $document = $facilityVerificationRequest->documents[$documentType] ?? null;
        abort_unless(is_array($document) && Storage::disk('local')->exists($document['path']), 404);

        return Storage::disk('local')->download($document['path'], $document['original_name'], [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function restart(Request $request): JsonResponse|RedirectResponse
    {
        $facility = $this->facility($request);

        DB::transaction(function () use ($facility): void {
            $facility = Facility::query()->lockForUpdate()->findOrFail($facility->id);
            $this->ensureCanApply($facility);
            $latestRequest = $facility->verificationRequests()->whereNotNull('submitted_at')
                ->latest('submitted_at')->latest('id')->first();

            if (! in_array($latestRequest?->status, [
                FacilityVerificationRequest::STATUS_CHANGES_REQUIRED,
                FacilityVerificationRequest::STATUS_REJECTED,
            ], true)) {
                throw ValidationException::withMessages(['verification' => __('يمكن تعديل الطلب بعد طلب استكمال الوثائق أو رفضه فقط.')]);
            }

            $this->draft($facility);
        });

        $editUrl = route('facility.onboarding.verification.edit');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('تم تجهيز مسودة جديدة بالبيانات السابقة. عدّل المطلوب ثم أعد الإرسال.'),
                'navigate' => true,
                'url' => $editUrl,
            ]);
        }

        return redirect()->to($editUrl)
            ->with('status', __('تم تجهيز مسودة جديدة بالبيانات السابقة. عدّل المطلوب ثم أعد الإرسال.'));
    }

    private function ensureCanApply(Facility $facility): void
    {
        if ($facility->verification_status === 'verified'
            || $facility->verificationRequests()->where('status', FacilityVerificationRequest::STATUS_APPROVED)->exists()) {
            throw ValidationException::withMessages(['verification' => __('تم اعتماد المركز بالفعل؛ لا يمكن تقديم طلب اعتماد جديد.')]);
        }

        if ($facility->verificationRequests()->where('status', FacilityVerificationRequest::STATUS_SUBMITTED)->exists()) {
            throw ValidationException::withMessages(['verification' => __('يوجد طلب اعتماد قيد المراجعة؛ لا يمكن تعديل البيانات أو الوثائق الآن.')]);
        }
    }

    private function draft(Facility $facility): FacilityVerificationRequest
    {
        $previousRequest = $facility->verificationRequests()
            ->whereIn('status', [
                FacilityVerificationRequest::STATUS_CHANGES_REQUIRED,
                FacilityVerificationRequest::STATUS_REJECTED,
            ])->latest('submitted_at')->latest('id')->first();

        return $facility->verificationRequests()->firstOrCreate(
            ['status' => FacilityVerificationRequest::STATUS_DRAFT],
            [
                'license_number' => $previousRequest?->license_number,
                'license_issuer' => $previousRequest?->license_issuer,
                'documents' => $previousRequest?->documents ?? [],
            ],
        );
    }

    private function facility(Request $request): Facility
    {
        $facility = $request->user('facility')?->facility;
        abort_unless($facility instanceof Facility, 403);

        return $facility;
    }

    private function servicesAreComplete(Facility $facility): bool
    {
        return $facility->profile_completed_at !== null
            && $facility->specialtyAssignments->isNotEmpty()
            && $facility->services->contains('is_active', true);
    }

    /** @return array<string, mixed> */
    private function profileSnapshot(Facility $facility): array
    {
        return [
            ...$facility->only(['name', 'type', 'city', 'area', 'address', 'phone', 'email']),
            'specialties' => $facility->specialtyAssignments
                ->map(fn ($assignment): array => [
                    'id' => $assignment->specialty_id,
                    'name' => $assignment->specialty->name_ar,
                ])->values()->all(),
            'services' => $facility->services
                ->map(fn ($service): array => [
                    'id' => $service->id,
                    'specialty_id' => $service->specialty_id,
                    'name' => $service->name,
                    'price_minor' => $service->price_minor,
                    'currency' => $service->currency,
                    'duration_minutes' => $service->duration_minutes,
                    'is_active' => $service->is_active,
                ])->values()->all(),
        ];
    }

    private function documentIsStillReferenced(Facility $facility, string $path): bool
    {
        return $facility->verificationRequests()->get(['documents'])
            ->contains(fn (FacilityVerificationRequest $item): bool => collect($item->documents ?? [])->contains('path', $path));
    }

    private function respond(Request $request, string $message, string $url): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'refresh' => true,
                'url' => $url,
            ]);
        }

        return redirect()->to($url)->with('status', $message);
    }
}
