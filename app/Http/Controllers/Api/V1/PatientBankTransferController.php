<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\Patient;
use App\Services\Finance\PatientBankTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PatientBankTransferController extends Controller
{
    private function appointment(Request $request): DoctorAppointment
    {
        $patient = Patient::accessibleTo($request->user())->where('public_id', $request->route('patient'))->firstOrFail();

        return DoctorAppointment::whereHas('patient', fn ($query) => $query->where('patient_id', $patient->id))->findOrFail($request->route('appointment'));
    }

    public function store(Request $request, PatientBankTransferService $service): JsonResponse
    {
        $appointment = $this->appointment($request);
        $data = $request->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'extensions:jpg,jpeg,png,pdf', 'max:5120'],
            'request_key' => ['required', 'uuid'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
        $service->submit($appointment, $request->user(), $request->file('proof'), $data['request_key'], $data['reference'] ?? null);

        return app(PatientBookingController::class)->show($request);
    }

    public function proof(Request $request): BinaryFileResponse
    {
        $transfer = $this->appointment($request)->bankTransfers()->findOrFail($request->route('transfer'));
        abort_unless(Storage::disk('local')->exists($transfer->proof['path']), 404);

        return response()->file(Storage::disk('local')->path($transfer->proof['path']), [
            'Content-Type' => $transfer->proof['mime_type'], 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ])->setPrivate();
    }
}
