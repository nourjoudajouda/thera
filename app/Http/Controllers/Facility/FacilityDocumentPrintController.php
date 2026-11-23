<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorDiagnosticOrder;
use App\Models\DoctorPrescription;
use App\Models\DoctorVisit;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class FacilityDocumentPrintController extends Controller
{
    public function showVisit(Request $request, DoctorVisit $doctorVisit): Response
    {
        $this->authorizeVisit($request, $doctorVisit, 'view_documents');
        $doctorVisit->loadMissing(['doctor:id,name,professional_title', 'doctorAppointment.doctorFacility.facility']);
        $this->audit($request, $doctorVisit, 'visit_summary', 'VIS-'.$doctorVisit->id, FacilityDocumentPrint::ACTION_PREVIEWED);

        $appointment = $doctorVisit->doctorAppointment;
        $snapshot = [
            'doctor_name' => $doctorVisit->doctor->name,
            'professional_title' => $doctorVisit->doctor->professional_title,
            'patient_name' => $appointment->patient_name,
            'patient_phone' => $appointment->patient_phone,
            'facility_name' => $appointment->doctorFacility->facility->name,
            'visit_date' => $doctorVisit->started_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i'),
            'logo_data_uri' => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/doctor/thera-logo.png'))),
            'stamp_data_uri' => null,
        ];

        return $this->preview(
            $doctorVisit,
            'visit_summary',
            __('ملخص الزيارة والتشخيص'),
            'VIS-'.$doctorVisit->id,
            $snapshot,
            $doctorVisit->content,
            $doctorVisit->closed_at,
            route('facility.documents.visits.print.store', $doctorVisit),
            $this->canPrint($request, $doctorVisit),
        );
    }

    public function storeVisit(Request $request, DoctorVisit $doctorVisit): JsonResponse
    {
        $this->authorizeVisit($request, $doctorVisit, 'print_documents');
        $this->audit($request, $doctorVisit, 'visit_summary', 'VIS-'.$doctorVisit->id, FacilityDocumentPrint::ACTION_PRINT_REQUESTED);

        return $this->printResponse();
    }

    public function showPrescription(Request $request, DoctorPrescription $doctorPrescription): Response
    {
        $this->authorizeDocument($request, $doctorPrescription, 'view_documents');
        $doctorPrescription->loadMissing('doctorVisit.doctorAppointment');
        $this->audit($request, $doctorPrescription, 'prescription', 'RX-'.$doctorPrescription->id, FacilityDocumentPrint::ACTION_PREVIEWED);

        return $this->preview(
            $doctorPrescription,
            'prescription',
            __('وصفة طبية'),
            'RX-'.$doctorPrescription->id,
            $doctorPrescription->issued_snapshot,
            $doctorPrescription->content,
            $doctorPrescription->approved_at,
            route('facility.documents.prescriptions.print.store', $doctorPrescription),
            $this->canPrint($request, $doctorPrescription),
        );
    }

    public function storePrescription(Request $request, DoctorPrescription $doctorPrescription): JsonResponse
    {
        $this->authorizeDocument($request, $doctorPrescription, 'print_documents');
        $this->audit($request, $doctorPrescription, 'prescription', 'RX-'.$doctorPrescription->id, FacilityDocumentPrint::ACTION_PRINT_REQUESTED);

        return $this->printResponse();
    }

    public function showOrder(Request $request, DoctorDiagnosticOrder $doctorDiagnosticOrder): Response
    {
        $this->authorizeDocument($request, $doctorDiagnosticOrder, 'view_documents');
        $doctorDiagnosticOrder->loadMissing('doctorVisit.doctorAppointment');
        $type = $doctorDiagnosticOrder->kind === 'lab' ? 'lab_order' : 'radiology_order';
        $this->audit($request, $doctorDiagnosticOrder, $type, $doctorDiagnosticOrder->reference(), FacilityDocumentPrint::ACTION_PREVIEWED);

        return $this->preview(
            $doctorDiagnosticOrder,
            $type,
            $doctorDiagnosticOrder->kind === 'lab' ? __('طلب مختبر') : __('طلب أشعة'),
            $doctorDiagnosticOrder->reference(),
            $doctorDiagnosticOrder->issued_snapshot,
            $doctorDiagnosticOrder->content,
            $doctorDiagnosticOrder->approved_at,
            route('facility.documents.orders.print.store', $doctorDiagnosticOrder),
            $this->canPrint($request, $doctorDiagnosticOrder),
        );
    }

    public function storeOrder(Request $request, DoctorDiagnosticOrder $doctorDiagnosticOrder): JsonResponse
    {
        $this->authorizeDocument($request, $doctorDiagnosticOrder, 'print_documents');
        $type = $doctorDiagnosticOrder->kind === 'lab' ? 'lab_order' : 'radiology_order';
        $this->audit($request, $doctorDiagnosticOrder, $type, $doctorDiagnosticOrder->reference(), FacilityDocumentPrint::ACTION_PRINT_REQUESTED);

        return $this->printResponse();
    }

    private function authorizeVisit(Request $request, DoctorVisit $visit, string $permission): void
    {
        $facilityUser = $this->facilityUser($request);
        $visit->loadMissing('doctorAppointment.doctorFacility');
        $membership = $visit->doctorAppointment->doctorFacility;
        abort_unless($membership->facility_id === $facilityUser->facility_id && $facilityUser->canAccessDoctorAppointments($membership, $permission), 404);
        abort_unless($visit->status === 'completed' && $visit->closed_at, 409, __('الطباعة متاحة لملخص الزيارة المغلقة فقط.'));
    }

    private function authorizeDocument(Request $request, DoctorPrescription|DoctorDiagnosticOrder $document, string $permission): void
    {
        $facilityUser = $this->facilityUser($request);
        $document->loadMissing('doctorVisit.doctorAppointment.doctorFacility');
        $membership = $document->doctorVisit->doctorAppointment->doctorFacility;
        abort_unless($membership->facility_id === $facilityUser->facility_id && $facilityUser->canAccessDoctorAppointments($membership, $permission), 404);
        abort_unless($document->status === 'approved' && $document->approved_at && is_array($document->issued_snapshot), 409, __('الطباعة متاحة للمستند المعتمد فقط.'));
        abort_if($document->correction()->whereNotNull('approved_at')->exists(), 409, __('صدر إصدار تصحيحي لهذا المستند. اطبع الإصدار الأحدث.'));
    }

    private function facilityUser(Request $request): FacilityUser
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        return $facilityUser;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $content
     */
    private function preview(
        DoctorVisit|DoctorPrescription|DoctorDiagnosticOrder $document,
        string $type,
        string $title,
        string $reference,
        array $snapshot,
        array $content,
        mixed $issuedAt,
        string $printUrl,
        bool $canPrint,
    ): Response {
        return response()->view('facility.documents.print', compact('document', 'type', 'title', 'reference', 'snapshot', 'content', 'issuedAt', 'printUrl', 'canPrint'))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function audit(
        Request $request,
        DoctorVisit|DoctorPrescription|DoctorDiagnosticOrder $document,
        string $type,
        string $reference,
        string $action,
    ): void {
        $facilityUser = $this->facilityUser($request);
        if ($document instanceof DoctorVisit) {
            $document->loadMissing('doctorAppointment');
            $appointment = $document->doctorAppointment;
        } else {
            $document->loadMissing('doctorVisit.doctorAppointment');
            $appointment = $document->doctorVisit->doctorAppointment;
        }

        FacilityDocumentPrint::query()->create([
            'facility_id' => $facilityUser->facility_id,
            'facility_user_id' => $facilityUser->id,
            'doctor_appointment_id' => $appointment->id,
            'document_type' => $type,
            'document_id' => $document->id,
            'document_reference' => $reference,
            'action' => $action,
            'patient_name' => $appointment->patient_name,
            'actor_name' => $facilityUser->name,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'occurred_at' => now('UTC'),
        ]);
    }

    private function printResponse(): JsonResponse
    {
        return response()->json(['message' => __('تم تسجيل طلب الطباعة باسم الموظف الحالي. ستفتح نافذة الطباعة الآن.')])
            ->header('Cache-Control', 'private, no-store');
    }

    private function canPrint(Request $request, DoctorVisit|DoctorPrescription|DoctorDiagnosticOrder $document): bool
    {
        $facilityUser = $this->facilityUser($request);
        if ($document instanceof DoctorVisit) {
            $document->loadMissing('doctorAppointment.doctorFacility');
            $membership = $document->doctorAppointment->doctorFacility;
        } else {
            $document->loadMissing('doctorVisit.doctorAppointment.doctorFacility');
            $membership = $document->doctorVisit->doctorAppointment->doctorFacility;
        }

        return $facilityUser->canAccessDoctorAppointments($membership, 'print_documents');
    }
}
