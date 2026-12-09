<?php

namespace App\Http\Controllers;

use App\Models\DiagnosticRequest;
use App\Models\OperationalDepartment;
use App\Services\PatientRecordReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OperationalDepartmentController extends Controller
{
    public function login(): View
    {
        return view('operational-departments.login');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string']]);
        $guard = Auth::guard('department');
        if (! $guard->attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'status' => 'active'])) {
            throw ValidationException::withMessages(['email' => 'بيانات الدخول غير صحيحة.']);
        }
        $request->session()->regenerate();

        return redirect()->route('department.workspace');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('department')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('department.login');
    }

    public function workspace(Request $request): Response
    {
        $department = $this->department($request);
        $view = $request->query('tab') === 'catalog' ? 'catalog' : 'requests';

        return response()->view('operational-departments.workspace', [
            'department' => $department,
            'tab' => $view,
            'requests' => $view === 'requests' ? $department->diagnosticRequests()->with('patient:id,name')->latest('id')->paginate(20)->withQueryString() : [],
            'examinations' => $view === 'catalog' ? $department->examinations()->orderBy('name')->paginate(20)->withQueryString() : [],
            'statuses' => DiagnosticRequest::STATUSES,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function saveExamination(Request $request, ?int $examination = null): RedirectResponse
    {
        $department = $this->department($request);
        $current = $examination === null ? null : $department->examinations()->findOrFail($examination);
        $nameRule = Rule::unique('diagnostic_examinations', 'name')->where('operational_department_id', $department->id);
        if ($current) {
            $nameRule->ignore($current);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160', $nameRule],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'requires_order' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);
        if ($current) {
            $current->update($data);
        } else {
            $department->examinations()->create($data);
        }

        return redirect()->route('department.workspace', ['tab' => 'catalog'])->with('status', 'تم حفظ الفحص.');
    }

    public function updateRequest(Request $request, int $diagnosticRequest): RedirectResponse
    {
        $department = $this->department($request);
        $actor = $request->user('department');
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(DiagnosticRequest::STATUSES))],
            'response_note' => ['required_if:status,needs_information,rejected', 'nullable', 'string', 'max:1000'],
            'revision' => ['required', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($department, $diagnosticRequest, $actor, $data): void {
            $record = $department->diagnosticRequests()->lockForUpdate()->findOrFail($diagnosticRequest);
            abort_unless($record->revision === (int) $data['revision'] && in_array($data['status'], DiagnosticRequest::TRANSITIONS[$record->status] ?? [], true), 409, 'تم تحديث الطلب. أعد تحميله.');
            $record->update([
                'status' => $data['status'], 'response_note' => $data['response_note'] ?? null,
                'reviewed_by_id' => $actor->id, 'revision' => $record->revision + 1,
            ]);
            $record->patient->recordAccess('diagnostic_request_status_updated', detail: [
                'request_id' => $record->id, 'department_user_id' => $actor->id, 'status' => $record->status,
            ]);
        });

        return redirect()->route('department.workspace')->with('status', 'تم تحديث الطلب.');
    }

    public function attachment(Request $request, int $diagnosticRequest, string $attachment): BinaryFileResponse
    {
        $record = $this->department($request)->diagnosticRequests()->findOrFail($diagnosticRequest);
        $file = collect($record->attachments)->firstWhere('id', $attachment);
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);
        $record->patient->recordAccess('diagnostic_attachment_downloaded', detail: [
            'request_id' => $record->id, 'department_user_id' => $request->user('department')->id,
        ]);

        return response()->download(Storage::disk('local')->path($file['path']), 'THERA-'.basename($file['path']), [
            'Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function order(Request $request, int $diagnosticRequest, PatientRecordReader $reader): Response
    {
        $record = $this->department($request)->diagnosticRequests()->with('patient')->findOrFail($diagnosticRequest);
        abort_unless($record->source === 'internal' && $record->doctor_diagnostic_order_id, 404);
        $document = $reader->record($record->patient, 'order', $record->doctor_diagnostic_order_id);
        $record->patient->recordAccess('diagnostic_order_downloaded', detail: [
            'request_id' => $record->id, 'department_user_id' => $request->user('department')->id,
        ]);

        return response($reader->pdf($record->patient, $document))->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="THERA-order-'.$record->doctor_diagnostic_order_id.'.pdf"')
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    private function department(Request $request): OperationalDepartment
    {
        $operator = $request->user('department');
        abort_unless($operator->status === 'active' && $operator->email_verified_at, 403);

        return OperationalDepartment::availableForDiagnostics()->findOrFail($operator->operational_department_id);
    }
}
