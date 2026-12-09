<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\Patient;
use App\Models\PatientRefund;
use App\Services\Finance\PatientRefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PatientRefundController extends Controller
{
    private function appointment(Request $request): DoctorAppointment
    {
        $patient = Patient::accessibleTo($request->user())->where('public_id', $request->route('patient'))->firstOrFail();

        return DoctorAppointment::whereHas('patient', fn ($query) => $query->where('patient_id', $patient->id))->findOrFail($request->route('appointment'));
    }

    public function index(Request $request, PatientRefundService $service): JsonResponse
    {
        $appointment = $this->appointment($request);
        $transfers = $appointment->bankTransfers()->where('status', 'approved')->with(['refunds', 'payment.reversal', 'doctorAppointment'])->get();
        $base = 'patients/'.$request->route('patient').'/appointments/'.$appointment->id.'/refunds';

        return response()->json([
            'data' => $transfers->flatMap(fn ($transfer) => $transfer->refunds->map(fn ($refund) => [
                ...$refund->only('id', 'amount_minor', 'currency', 'reason', 'status', 'review_reason', 'reference', 'created_at', 'reviewed_at', 'completed_at'),
                'transfer_id' => $transfer->id,
                'proof_path' => $refund->status === 'completed' ? $base.'/'.$refund->id.'/proof' : null,
                'proof_mime' => $refund->proof['mime_type'] ?? null,
            ]))->sortByDesc('id')->values(),
            'transfers' => $transfers->map(fn ($transfer) => [
                'id' => $transfer->id, 'reference' => $transfer->reference, 'currency' => $transfer->currency,
                'available_minor' => $service->available($transfer),
                'can_request' => $service->available($transfer) > 0 && ! $transfer->refunds->contains(fn ($refund) => in_array($refund->status, ['pending', 'approved'], true)),
            ]),
            'is_test' => $appointment->is_test,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PatientRefundService $service): JsonResponse
    {
        $appointment = $this->appointment($request);
        $data = $request->validate(['transfer_id' => ['required', 'integer'], 'request_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:500']]);
        $transfer = $appointment->bankTransfers()->findOrFail($data['transfer_id']);
        $service->request($transfer, $request->user(), $data['request_key'], $data['reason']);

        return $this->index($request, $service);
    }

    public function proof(Request $request): BinaryFileResponse
    {
        $appointment = $this->appointment($request);
        $refund = PatientRefund::whereHas('bankTransfer', fn ($query) => $query->where('doctor_appointment_id', $appointment->id))->findOrFail($request->route('refund'));
        abort_unless($refund->status === 'completed' && Storage::disk('local')->exists($refund->proof['path']), 404);

        return response()->file(Storage::disk('local')->path($refund->proof['path']), ['Content-Type' => $refund->proof['mime_type'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"])->setPrivate();
    }
}
