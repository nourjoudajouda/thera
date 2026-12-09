<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PatientBankTransfer;
use App\Services\Finance\PatientBankTransferService;
use App\Services\Finance\PatientRefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PatientBankTransferController extends Controller
{
    public function index(Request $request, PatientRefundService $refunds): View
    {
        abort_unless($request->user('admin')->is_active, 403);
        $data = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,cancelled,all']]);
        $status = $data['status'] ?? 'pending';
        $records = PatientBankTransfer::with(['doctorAppointment.doctor', 'doctorAppointment.doctorFacility.facility', 'doctorAppointment.latestChange', 'user', 'refunds', 'payment.reversal'])
            ->when($status === 'cancelled', fn ($query) => $query->whereHas('doctorAppointment', fn ($appointments) => $appointments->where('status', 'cancelled')))
            ->when(! in_array($status, ['all', 'cancelled'], true), fn ($query) => $query->where('status', $status))->latest('id')->paginate(20)->withQueryString();
        foreach ($records as $transfer) {
            $transfer->setAttribute('refund_can_request', $refunds->available($transfer) > 0 && ! $transfer->refunds->contains(fn ($refund) => in_array($refund->status, ['pending', 'approved'], true)));
        }

        return view('admin.patient-bank-transfers', [
            'status' => $status,
            'records' => $records,
        ]);
    }

    public function proof(Request $request, PatientBankTransfer $transfer): BinaryFileResponse
    {
        abort_unless($request->user('admin')->is_active, 403);
        abort_unless(Storage::disk('local')->exists($transfer->proof['path']), 404);

        return response()->file(Storage::disk('local')->path($transfer->proof['path']), [
            'Content-Type' => $transfer->proof['mime_type'], 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ])->setPrivate();
    }

    public function update(Request $request, PatientBankTransfer $transfer, PatientBankTransferService $service): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:approve,reject'], 'reason' => ['required', 'string', 'max:500']]);
        $service->review($transfer, $request->user('admin'), $data['action'], $data['reason']);

        return back()->with('status', $data['action'] === 'approve' ? 'تم اعتماد الحوالة وتحديث الموعد.' : 'تم رفض الحوالة مع حفظ سبب القرار.');
    }
}
