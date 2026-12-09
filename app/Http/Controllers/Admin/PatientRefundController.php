<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PatientBankTransfer;
use App\Models\PatientRefund;
use App\Services\Finance\PatientRefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PatientRefundController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user('admin')->is_active, 403);
        $data = $request->validate(['status' => ['nullable', 'in:pending,approved,completed,rejected,all']]);
        $status = $data['status'] ?? 'pending';

        return view('admin.patient-refunds', [
            'status' => $status,
            'records' => PatientRefund::with(['bankTransfer.doctorAppointment.doctor', 'bankTransfer.doctorAppointment.doctorFacility.facility'])
                ->when($status !== 'all', fn ($query) => $query->where('status', $status))->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function store(Request $request, PatientRefundService $service): RedirectResponse
    {
        abort_unless($request->user('admin')->is_active, 403);
        $data = $request->validate(['transfer_id' => ['required', 'integer'], 'request_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:500']]);
        $service->request(PatientBankTransfer::findOrFail($data['transfer_id']), $request->user('admin'), $data['request_key'], $data['reason']);

        return redirect()->route('admin.patient-refunds.index')->with('status', 'تم فتح طلب الاسترداد للمراجعة.');
    }

    public function update(Request $request, PatientRefund $refund, PatientRefundService $service): RedirectResponse
    {
        abort_unless($request->user('admin')->is_active, 403);
        $data = $request->validate(['action' => ['required', 'in:approve,reject,complete'], 'revision' => ['required', 'integer', 'min:1']]);
        if ($data['action'] === 'complete') {
            $completion = $request->validate([
                'reference' => ['required', 'string', 'max:100'], 'request_key' => ['required', 'uuid'],
                'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'extensions:jpg,jpeg,png,pdf', 'max:5120'],
                'transferred' => ['required', 'accepted'],
            ]);
            $service->complete($refund, $request->user('admin'), $data['revision'], $completion['request_key'], $completion['reference'], $request->file('proof'));
        } else {
            $decimals = (int) config('thera.currencies.'.$refund->currency.'.decimals', 2);
            $decision = $request->validate([
                'reason' => ['required', 'string', 'max:500'],
                'amount' => ['required_if:action,approve', 'nullable', 'string', 'regex:/^\d{1,9}(?:\.\d{1,'.$decimals.'})?$/'],
            ]);
            $amount = null;
            if ($data['action'] === 'approve') {
                [$whole, $fraction] = array_pad(explode('.', $decision['amount'], 2), 2, '');
                $amount = (int) $whole * (10 ** $decimals) + (int) str_pad($fraction, $decimals, '0');
            }
            $service->decide($refund, $request->user('admin'), $data['action'], $data['revision'], $decision['reason'], $amount);
        }

        return back()->with('status', $data['action'] === 'complete' ? 'تم توثيق الاسترداد وحفظ إثبات التحويل.' : 'تم حفظ قرار الاسترداد.');
    }

    public function proof(Request $request, PatientRefund $refund): BinaryFileResponse
    {
        abort_unless($request->user('admin')->is_active, 403);
        abort_unless($refund->status === 'completed' && Storage::disk('local')->exists($refund->proof['path']), 404);

        return response()->file(Storage::disk('local')->path($refund->proof['path']), ['Content-Type' => $refund->proof['mime_type'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"])->setPrivate();
    }
}
