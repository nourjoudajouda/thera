<?php

namespace App\Http\Controllers\Doctor\Finance;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\DoctorPayment;
use App\Services\Finance\AppointmentCollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DoctorCollectionController extends Controller
{
    public function __construct(private AppointmentCollectionService $collectionService) {}

    public function index(Request $request): View
    {
        $doctor = $request->user('doctor');
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'membership' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:100'], 'payment_status' => ['nullable', Rule::in(['open', 'settled'])], 'appointment' => ['nullable', 'integer']]);
        $day = CarbonImmutable::parse($data['date'] ?? CarbonImmutable::today(config('thera.schedule_timezone'))->toDateString(), config('thera.schedule_timezone'));
        $memberships = $doctor->facilityMemberships()->with('facility')->get();
        if ($request->filled('membership')) {
            abort_unless($memberships->contains('id', $request->integer('membership')), 404);
        }
        $query = DoctorAppointment::query()->whereBelongsTo($doctor)->where('is_test', false)->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())
            ->when($request->filled('membership'), fn ($query) => $query->where('doctor_facility_id', $request->integer('membership')))
            ->when($request->filled('search'), fn ($query) => $query->where(fn ($query) => $query->where('patient_name', 'like', '%'.$data['search'].'%')->orWhere('patient_phone', 'like', '%'.$data['search'].'%')->orWhere('id', $data['search'])));
        $net = DoctorPayment::query()->selectRaw('COALESCE(SUM(amount_minor), 0)')->whereColumn('doctor_appointment_id', 'doctor_appointments.id');
        if ($request->filled('payment_status')) {
            $query->where('price_minor', $data['payment_status'] === 'open' ? '>' : '<=', $net);
            if ($data['payment_status'] === 'open') {
                $query->whereIn('status', ['confirmed', 'completed']);
            }
        }
        $summaryRows = (clone $query)->withSum('payments as paid_minor', 'amount_minor')->get();
        $totals = $summaryRows->groupBy('currency')->map(fn ($rows) => ['paid' => $rows->sum(fn ($item) => $item->paidMinor()), 'remaining' => $rows->whereIn('status', ['confirmed', 'completed'])->sum(fn ($item) => $item->remainingMinor())]);
        $appointments = $query->with(['doctorFacility.facility', 'queueEntry'])->withSum('payments as paid_minor', 'amount_minor')->withSum('platformPayments as thera_paid_minor', 'amount_minor')->orderByDesc('updated_at')->orderByDesc('id')->paginate(20)->withQueryString();
        $selected = $request->filled('appointment') ? DoctorAppointment::query()->whereBelongsTo($doctor)->where('is_test', false)->with(['doctorFacility.facility', 'queueEntry', 'payments.reversal'])->withSum('payments as paid_minor', 'amount_minor')->findOrFail($request->integer('appointment')) : null;

        return view('doctor.finance.collections', compact('doctor', 'day', 'memberships', 'appointments', 'selected', 'totals'));
    }

    public function store(Request $request, DoctorAppointment $doctorAppointment): JsonResponse|RedirectResponse
    {
        Gate::forUser($request->user('doctor'))->authorize('update', $doctorAppointment);
        $decimals = (int) config('thera.currencies.'.$doctorAppointment->currency.'.decimals', 2);
        $request->validate(['amount' => ['required', 'string', 'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,'.$decimals.'})?\z/'], 'method' => ['required', Rule::in(array_keys(DoctorPayment::METHODS))], 'reference' => ['required_if:method,bank_transfer', 'nullable', 'string', 'max:100'], 'reason' => ['nullable', 'string', 'max:500'], 'revision' => ['required', 'integer', 'min:1'], 'request_key' => ['required', 'uuid']], ['amount.regex' => 'أدخل مبلغًا صحيحًا وفق دقة عملة الموعد، بدون فواصل آلاف أو صيغة أسية.', 'reference.required_if' => 'أدخل مرجع التحويل المسجل للتحقق منه.', 'request_key.required' => 'أعد فتح نموذج التحصيل ثم حاول مجددًا.']);
        [$whole, $fraction] = array_pad(explode('.', $request->input('amount'), 2), 2, '');
        $amount = (int) $whole * (10 ** $decimals) + (int) str_pad($fraction, $decimals, '0');
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'مبلغ التحصيل يجب أن يكون أكبر من صفر.']);
        }

        $payment = $this->collectionService->record(
            $doctorAppointment,
            $amount,
            $request->string('method')->toString(),
            $request->input('reference'),
            $request->input('reason'),
            $request->integer('revision'),
            $request->string('request_key')->toString(),
            actorDoctor: $request->user('doctor'),
        );

        return $this->respond($request, $doctorAppointment, $payment, false);
    }

    public function reverse(Request $request, DoctorPayment $doctorPayment): JsonResponse|RedirectResponse
    {
        Gate::forUser($request->user('doctor'))->authorize('update', $doctorPayment->doctorAppointment);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500'], 'revision' => ['required', 'integer', 'min:1'], 'request_key' => ['required', 'uuid']], ['reason.required' => 'اكتب سبب عكس القيد.']);

        $payment = $this->collectionService->reverse(
            $doctorPayment,
            $request->string('reason')->toString(),
            $request->integer('revision'),
            $request->string('request_key')->toString(),
            actorDoctor: $request->user('doctor'),
        );

        return $this->respond($request, $doctorPayment->doctorAppointment, $payment, true);
    }

    private function respond(
        Request $request,
        DoctorAppointment $appointment,
        DoctorPayment $payment,
        bool $reversed,
    ): JsonResponse|RedirectResponse {
        $message = $reversed
            ? 'حُفظ قيد عكسي مستقل مع السبب. لا ينفذ هذا الإجراء استردادًا ماليًا فعليًا.'
            : 'تم تسجيل التحصيل وحفظ الإيصال وتحديث المتبقي.';
        $url = route('doctor.finance.collections', ['appointment' => $appointment->id, 'date' => $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString()]);

        return $request->expectsJson() ? response()->json(['message' => $message, 'url' => $url, 'receipt_url' => route('doctor.finance.receipt', $payment)]) : redirect($url)->with('status', $message);
    }

    public function receipt(Request $request, DoctorPayment $doctorPayment): View
    {
        Gate::forUser($request->user('doctor'))->authorize('view', $doctorPayment->doctorAppointment);
        $doctorPayment->load(['doctor', 'facilityUser', 'original', 'reversal']);

        return view('doctor.finance.receipt', ['payment' => $doctorPayment]);
    }
}
