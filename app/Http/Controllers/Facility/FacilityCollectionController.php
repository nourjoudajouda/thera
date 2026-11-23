<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Finance\ReverseFacilityCollectionRequest;
use App\Http\Requests\Facility\Finance\StoreFacilityCollectionRequest;
use App\Models\DoctorAppointment;
use App\Models\DoctorPayment;
use App\Models\FacilityUser;
use App\Services\Finance\AppointmentCollectionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class FacilityCollectionController extends Controller
{
    public function __construct(private AppointmentCollectionService $collectionService) {}

    public function index(Request $request): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'doctor_facility_id' => [
                'nullable',
                'integer',
                Rule::exists('doctor_facilities', 'id')->where('facility_id', $facilityUser->facility_id),
            ],
            'payment_status' => ['nullable', Rule::in(['open', 'settled'])],
            'appointment' => ['nullable', 'integer'],
        ]);
        $filters = collect($filters)
            ->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)
            ->filter(fn (mixed $value): bool => $value !== null && $value !== '')
            ->all();
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $from = CarbonImmutable::parse($filters['from'] ?? $today->toDateString(), config('thera.schedule_timezone'))->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? ($filters['from'] ?? $today->toDateString()), config('thera.schedule_timezone'))->startOfDay();
        $facility = $facilityUser->facility;

        $query = DoctorAppointment::query()
            ->where('is_test', false)
            ->whereHas('doctorFacility', fn (Builder $membershipQuery): Builder => $membershipQuery->whereBelongsTo($facility))
            ->where('starts_at', '>=', $from->utc())
            ->where('starts_at', '<', $to->addDay()->utc())
            ->when($filters['doctor_facility_id'] ?? null, fn (Builder $appointmentQuery, int $membershipId): Builder => $appointmentQuery->where('doctor_facility_id', $membershipId))
            ->when($filters['search'] ?? null, fn (Builder $appointmentQuery, string $search): Builder => $appointmentQuery->where(
                fn (Builder $searchQuery): Builder => $searchQuery
                    ->where('patient_name', 'like', '%'.$search.'%')
                    ->orWhere('patient_phone', 'like', '%'.$search.'%')
                    ->orWhere('id', $search)
                    ->orWhereHas('doctor', fn (Builder $doctorQuery): Builder => $doctorQuery->where('name', 'like', '%'.$search.'%')),
            ));
        $netPayments = DoctorPayment::query()
            ->selectRaw('COALESCE(SUM(amount_minor), 0)')
            ->whereColumn('doctor_appointment_id', 'doctor_appointments.id');

        if (($filters['payment_status'] ?? null) === 'open') {
            $query->whereIn('status', ['confirmed', 'completed'])->where('price_minor', '>', $netPayments);
        } elseif (($filters['payment_status'] ?? null) === 'settled') {
            $query->where('price_minor', '<=', $netPayments);
        }

        $summaryRows = (clone $query)
            ->withSum('payments as paid_minor', 'amount_minor')
            ->get(['id', 'price_minor', 'currency', 'status']);
        $totals = $summaryRows->groupBy('currency')->map(fn ($rows): array => [
            'total' => $rows->whereIn('status', ['confirmed', 'completed'])->sum('price_minor'),
            'paid' => $rows->sum(fn (DoctorAppointment $appointment): int => $appointment->paidMinor()),
            'remaining' => $rows->whereIn('status', ['confirmed', 'completed'])->sum(fn (DoctorAppointment $appointment): int => $appointment->remainingMinor()),
        ]);
        $openCount = $summaryRows
            ->whereIn('status', ['confirmed', 'completed'])
            ->filter(fn (DoctorAppointment $appointment): bool => $appointment->remainingMinor() > 0)
            ->count();
        $appointments = $query
            ->with(['doctor:id,name', 'doctorFacility:id,doctor_id,facility_id,specialty_id', 'queueEntry:id,doctor_appointment_id'])
            ->withSum('payments as paid_minor', 'amount_minor')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
        $selected = isset($filters['appointment'])
            ? DoctorAppointment::query()
                ->where('is_test', false)
                ->whereHas('doctorFacility', fn (Builder $membershipQuery): Builder => $membershipQuery->whereBelongsTo($facility))
                ->with([
                    'doctor:id,name',
                    'doctorFacility.facility:id,name',
                    'queueEntry:id,doctor_appointment_id',
                    'payments' => fn ($paymentQuery) => $paymentQuery->with(['reversal', 'facilityUser:id,name'])->latest('id'),
                ])
                ->withSum('payments as paid_minor', 'amount_minor')
                ->findOrFail((int) $filters['appointment'])
            : null;
        $doctorOptions = $facility->doctorMemberships()
            ->with('doctor:id,name')
            ->whereNot('membership_status', 'rejected')
            ->get()
            ->sortBy('doctor.name')
            ->values();

        return response()->view('facility.collections.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facility,
            'appointments' => $appointments,
            'selected' => $selected,
            'totals' => $totals,
            'openCount' => $openCount,
            'filters' => $filters,
            'from' => $from,
            'to' => $to,
            'today' => $today,
            'doctorOptions' => $doctorOptions,
            'canManage' => $facilityUser->canManageFacilityCollections(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(
        StoreFacilityCollectionRequest $request,
        DoctorAppointment $doctorAppointment,
    ): JsonResponse|RedirectResponse {
        $decimals = (int) config('thera.currencies.'.$doctorAppointment->currency.'.decimals', 2);
        [$whole, $fraction] = array_pad(explode('.', $request->validated('amount'), 2), 2, '');
        $amountMinor = (int) $whole * (10 ** $decimals) + (int) str_pad($fraction, $decimals, '0');

        if ($amountMinor <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('مبلغ التحصيل يجب أن يكون أكبر من صفر.'),
            ]);
        }

        $transferProof = null;
        $transferProofPath = null;
        $uploadedProof = $request->file('transfer_proof');

        if ($uploadedProof) {
            $facilityUser = $request->user('facility');
            abort_unless($facilityUser instanceof FacilityUser, 403);
            $transferProofPath = $uploadedProof->store(
                "facility-collections/{$facilityUser->facility_id}/transfer-proofs",
                'local',
            );
            abort_unless(is_string($transferProofPath), 500, __('تعذر حفظ صورة الحوالة.'));
            $transferProof = [
                'path' => $transferProofPath,
                'original_name' => $uploadedProof->getClientOriginalName(),
                'mime_type' => $uploadedProof->getMimeType(),
                'size' => $uploadedProof->getSize(),
                'checksum' => hash_file('sha256', $uploadedProof->getRealPath()),
            ];
        }

        try {
            $payment = $this->collectionService->record(
                $doctorAppointment,
                $amountMinor,
                $request->validated('method'),
                null,
                $request->validated('reason'),
                (int) $request->validated('revision'),
                $request->validated('request_key'),
                $request->user('facility'),
                $transferProof,
            );
        } catch (Throwable $exception) {
            if ($transferProofPath) {
                Storage::disk('local')->delete($transferProofPath);
            }

            throw $exception;
        }

        if ($transferProofPath && data_get($payment->transfer_proof, 'path') !== $transferProofPath) {
            Storage::disk('local')->delete($transferProofPath);
        }

        return $this->respond($request, $doctorAppointment, $payment, false);
    }

    public function reverse(
        ReverseFacilityCollectionRequest $request,
        DoctorPayment $doctorPayment,
    ): JsonResponse|RedirectResponse {
        $payment = $this->collectionService->reverse(
            $doctorPayment,
            $request->validated('reason'),
            (int) $request->validated('revision'),
            $request->validated('request_key'),
            $request->user('facility'),
        );

        return $this->respond($request, $doctorPayment->doctorAppointment, $payment, true);
    }

    public function receipt(Request $request, DoctorPayment $doctorPayment): View
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        abort_unless(
            $doctorPayment->doctorAppointment->doctorFacility()->where('facility_id', $facilityUser->facility_id)->exists(),
            404,
        );
        $doctorPayment->load(['doctor:id,name', 'facilityUser:id,name', 'original', 'reversal']);

        return view('facility.collections.receipt', [
            'payment' => $doctorPayment,
            'facility' => $facilityUser->facility,
        ]);
    }

    public function transferProof(Request $request, DoctorPayment $doctorPayment): StreamedResponse
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        abort_unless(
            $doctorPayment->doctorAppointment->doctorFacility()->where('facility_id', $facilityUser->facility_id)->exists(),
            404,
        );

        $proof = $doctorPayment->transfer_proof;
        $path = is_array($proof) ? ($proof['path'] ?? null) : null;
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        $mimeType = Storage::disk('local')->mimeType($path);
        abort_unless(in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return Storage::disk('local')->response(
            $path,
            is_array($proof) ? ($proof['original_name'] ?? null) : null,
            [
                'Content-Type' => $mimeType,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    private function respond(
        Request $request,
        DoctorAppointment $appointment,
        DoctorPayment $payment,
        bool $reversed,
    ): JsonResponse|RedirectResponse {
        $message = $reversed
            ? __('حُفظ قيد عكسي مستقل مع السبب، دون حذف الإيصال الأصلي.')
            : __('تم تسجيل التحصيل وإصدار الإيصال وتحديث المتبقي.');
        $date = $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString();
        $url = route('facility.collections.index', [
            'from' => $date,
            'to' => $date,
            'appointment' => $appointment->id,
        ]);

        return $request->expectsJson()
            ? response()->json([
                'message' => $message,
                'refresh' => true,
                'url' => $url,
                'receipt_url' => route('facility.collections.receipt', $payment),
            ])
            : redirect()->to($url)->with('status', $message);
    }
}
