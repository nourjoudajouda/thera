<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DiagnosticRequest;
use App\Models\DoctorDiagnosticOrder;
use App\Models\OperationalDepartment;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PatientDiagnosticRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $patient = $this->patient($request);
        $records = DiagnosticRequest::where('patient_id', $patient->id)
            ->with('department:id,name,type')->latest('id')->paginate(20);

        return response()->json([
            'data' => $records->getCollection()->map(fn (DiagnosticRequest $record): array => $this->present($record)),
            'meta' => ['last_page' => $records->lastPage()],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $patient, int $diagnosticRequest): JsonResponse
    {
        $beneficiary = $this->patient($request);
        $record = DiagnosticRequest::where('patient_id', $beneficiary->id)->findOrFail($diagnosticRequest);

        return $this->response($record);
    }

    public function store(Request $request): JsonResponse
    {
        $patient = $this->patient($request);
        $data = $request->validate([
            'department_id' => ['required', 'integer', 'min:1'],
            'examination_id' => ['required', 'integer', 'min:1'],
            'request_key' => ['required', 'uuid'],
            'source' => ['required', 'in:direct,internal,external'],
            'order_id' => ['required_if:source,internal', 'prohibited_unless:source,internal', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'proof' => $this->proofRules('required_if:source,external', 'prohibited_unless:source,external'),
        ]);
        $file = $request->file('proof');
        $fingerprint = hash('sha256', json_encode([
            (int) $data['department_id'], (int) $data['examination_id'], $data['source'],
            (int) ($data['order_id'] ?? 0), $data['notes'] ?? null,
            $file ? hash_file('sha256', $file->getPathname()) : null,
        ], JSON_THROW_ON_ERROR));
        $existing = DiagnosticRequest::where('patient_id', $patient->id)->where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless($existing->request_fingerprint === $fingerprint, 409);

            return $this->response($existing);
        }

        $department = OperationalDepartment::availableForDiagnostics()->findOrFail($data['department_id']);
        $exam = $department->examinations()->where('is_active', true)->findOrFail($data['examination_id']);

        if ($data['source'] === 'direct' && $exam->requires_order) {
            throw ValidationException::withMessages(['source' => 'هذا الفحص يتطلب طلبًا طبيًا.']);
        }
        if ($data['source'] === 'internal') {
            if (! $department->accepts_internal_orders) {
                throw ValidationException::withMessages(['source' => 'القسم لا يستقبل طلبات THERA الداخلية.']);
            }
            DoctorDiagnosticOrder::whereHas('doctorVisit.doctorAppointment.patient', fn ($query) => $query->where('patient_id', $patient->id))
                ->where('kind', $department->type === 'laboratory' ? 'lab' : 'radiology')
                ->where('status', 'approved')->whereNotNull('approved_at')
                ->whereDoesntHave('correction', fn ($query) => $query->whereNotNull('approved_at'))
                ->findOrFail($data['order_id']);
        }

        $attachment = null;
        try {
            $record = DB::transaction(function () use ($request, $patient, $data, $department, $exam, $fingerprint, $file, &$attachment): DiagnosticRequest {
                $record = DiagnosticRequest::firstOrCreate([
                    'patient_id' => $patient->id, 'request_key' => $data['request_key'],
                ], [
                    'user_id' => $request->user()->id, 'operational_department_id' => $department->id,
                    'diagnostic_examination_id' => $exam->id, 'examination_name' => $exam->name,
                    'doctor_diagnostic_order_id' => $data['order_id'] ?? null, 'source' => $data['source'],
                    'notes' => $data['notes'] ?? null, 'request_fingerprint' => $fingerprint,
                ]);
                abort_unless($record->request_fingerprint === $fingerprint, 409);
                if ($record->wasRecentlyCreated) {
                    if ($file) {
                        $attachment = $this->storeAttachment($file);
                        $record->update(['attachments' => [$attachment]]);
                    }
                    $patient->recordAccess('diagnostic_request_submitted', $request->user()->id, detail: ['request_id' => $record->id]);
                }

                return $record;
            });
        } catch (Throwable $exception) {
            if ($attachment) {
                Storage::disk('local')->delete($attachment['path']);
            }
            throw $exception;
        }

        return $this->response($record, $record->wasRecentlyCreated ? 201 : 200);
    }

    public function complete(Request $request, string $patient, int $diagnosticRequest): JsonResponse
    {
        $beneficiary = $this->patient($request);
        $data = $request->validate([
            'notes' => ['required_without:proof', 'nullable', 'string', 'max:1000'],
            'proof' => $this->proofRules('nullable'),
            'revision' => ['required', 'integer', 'min:1'],
        ]);
        $attachment = null;
        try {
            $record = DB::transaction(function () use ($request, $beneficiary, $diagnosticRequest, $data, &$attachment): DiagnosticRequest {
                $record = DiagnosticRequest::where('patient_id', $beneficiary->id)->lockForUpdate()->findOrFail($diagnosticRequest);
                abort_unless($record->status === 'needs_information' && $record->revision === (int) $data['revision'], 409, 'تم تحديث الطلب. أعد تحميله.');
                OperationalDepartment::availableForDiagnostics()->findOrFail($record->operational_department_id);
                $attachments = $record->attachments ?? [];
                if ($request->hasFile('proof')) {
                    abort_if(count($attachments) >= 5, 422, 'تم بلوغ الحد المسموح للمرفقات.');
                    $attachment = $this->storeAttachment($request->file('proof'));
                    $attachments[] = $attachment;
                }
                $record->update([
                    'additional_notes' => $data['notes'] ?? null, 'attachments' => $attachments,
                    'status' => 'pending', 'revision' => $record->revision + 1,
                    'response_note' => null, 'reviewed_by_id' => null,
                ]);
                $beneficiary->recordAccess('diagnostic_request_completed_info', $request->user()->id, detail: ['request_id' => $record->id]);

                return $record;
            });
        } catch (Throwable $exception) {
            if ($attachment) {
                Storage::disk('local')->delete($attachment['path']);
            }
            throw $exception;
        }

        return $this->response($record);
    }

    private function patient(Request $request): Patient
    {
        return Patient::accessibleTo($request->user())->where('public_id', $request->route('patient'))->firstOrFail();
    }

    /** @return list<string> */
    private function proofRules(string ...$conditions): array
    {
        return [...$conditions, 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:5120'];
    }

    /** @return array{id: string, path: string, mime: string} */
    private function storeAttachment(UploadedFile $file): array
    {
        $mime = $file->getMimeType();
        abort_unless(in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true), 422);
        $path = $file->store('diagnostic-request-attachments', 'local');
        abort_unless(is_string($path), 503, 'تعذر حفظ المرفق.');

        return ['id' => (string) Str::uuid(), 'path' => $path, 'mime' => $mime];
    }

    /** @return array<string, mixed> */
    private function present(DiagnosticRequest $record): array
    {
        return [
            ...$record->only('id', 'examination_name', 'status', 'source', 'response_note', 'revision', 'created_at'),
            'reference' => ($record->department->type === 'laboratory' ? 'LAB-' : 'RAD-').$record->id,
            'department' => $record->department->only('id', 'name', 'type'),
        ];
    }

    private function response(DiagnosticRequest $record, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present($record)], $status)->header('Cache-Control', 'private, no-store');
    }
}
