<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\StoreFacilityDoctorServiceRequest;
use App\Http\Requests\Facility\Doctors\UpdateFacilityDoctorServiceRequest;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\FacilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityDoctorServiceController extends Controller
{
    public function store(
        StoreFacilityDoctorServiceRequest $request,
        DoctorFacility $doctorFacility,
    ): JsonResponse|RedirectResponse {
        DB::transaction(function () use ($request, $doctorFacility): void {
            $membership = DoctorFacility::query()
                ->with(['doctor.primarySpecialtyAssignment', 'facility'])
                ->lockForUpdate()
                ->findOrFail($doctorFacility->id);
            $this->ensureConfigurableMembership($membership);

            $catalogService = FacilityService::query()
                ->where('facility_id', $membership->facility_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($request->integer('facility_service_id'));
            $this->ensureMatchingSpecialty($membership, $catalogService);
            $this->ensureCanActivate($membership, $request->boolean('is_active'));

            $membership->services()->create([
                'facility_service_id' => $catalogService->id,
                'name' => $catalogService->name,
                'description' => $catalogService->notes,
                'price_minor' => DoctorService::priceToMinor((string) $request->validated('price'), $catalogService->currency),
                'currency' => $catalogService->currency,
                'duration_minutes' => $request->integer('duration_minutes'),
                'instructions' => $request->validated('instructions') ?: null,
                'is_active' => $request->boolean('is_active'),
            ]);
        });

        return $this->respond($request, $doctorFacility, 'تم ربط الخدمة بالطبيب وحفظ سعرها.');
    }

    public function update(
        UpdateFacilityDoctorServiceRequest $request,
        DoctorFacility $doctorFacility,
        DoctorService $doctorService,
    ): JsonResponse|RedirectResponse {
        DB::transaction(function () use ($request, $doctorFacility, $doctorService): void {
            $membership = DoctorFacility::query()
                ->with(['doctor', 'facility'])
                ->lockForUpdate()
                ->findOrFail($doctorFacility->id);
            $service = DoctorService::query()
                ->where('doctor_facility_id', $membership->id)
                ->lockForUpdate()
                ->findOrFail($doctorService->id);
            $this->ensureConfigurableMembership($membership);
            $this->ensureCanActivate($membership, $request->boolean('is_active'));

            $service->update([
                'price_minor' => DoctorService::priceToMinor((string) $request->validated('price'), $service->currency),
                'duration_minutes' => $request->integer('duration_minutes'),
                'instructions' => $request->validated('instructions') ?: null,
                'is_active' => $request->boolean('is_active'),
            ]);
        });

        return $this->respond($request, $doctorFacility, 'تم تحديث سعر الخدمة وإعداداتها.');
    }

    public function destroy(
        Request $request,
        DoctorFacility $doctorFacility,
        DoctorService $doctorService,
    ): JsonResponse|RedirectResponse {
        $this->ensureOwnedService($request, $doctorFacility, $doctorService);

        if (DoctorAppointment::query()->where('doctor_service_id', $doctorService->id)->exists()
            || $this->isUsedInSchedule($doctorService)) {
            throw ValidationException::withMessages([
                'service' => 'لا يمكن إزالة خدمة مرتبطة بمواعيد أو فترات دوام. أوقفها مؤقتًا للحفاظ على السجل.',
            ]);
        }

        $doctorService->delete();

        return $this->respond($request, $doctorFacility, 'تمت إزالة الخدمة من عضوية الطبيب.');
    }

    private function ensureConfigurableMembership(DoctorFacility $membership): void
    {
        if (! in_array($membership->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true)) {
            throw ValidationException::withMessages([
                'membership' => 'يمكن إعداد الخدمات بعد قبول الطبيب للدعوة فقط.',
            ]);
        }
    }

    private function ensureMatchingSpecialty(DoctorFacility $membership, FacilityService $catalogService): void
    {
        $specialtyId = $membership->specialty_id
            ?? $membership->doctor->primarySpecialtyAssignment?->specialty_id;

        if (! $specialtyId || $catalogService->specialty_id !== $specialtyId) {
            throw ValidationException::withMessages([
                'facility_service_id' => 'اختر خدمة من تخصص الطبيب المعتمد في هذه العضوية.',
            ]);
        }
    }

    private function ensureCanActivate(DoctorFacility $membership, bool $activate): void
    {
        if (! $activate) {
            return;
        }

        if ($membership->membership_status !== DoctorFacility::STATUS_ACTIVE
            || $membership->doctor->verification_status !== 'verified'
            || ! $membership->facility->is_active
            || ! $membership->facility->bookings_enabled) {
            throw ValidationException::withMessages([
                'is_active' => 'تفعيل الخدمة يتطلب عضوية نشطة وطبيبًا موثقًا وتفعيل حجوزات المركز. يمكنك حفظها متوقفة مؤقتًا.',
            ]);
        }
    }

    private function ensureOwnedService(
        Request $request,
        DoctorFacility $membership,
        DoctorService $service,
    ): void {
        abort_unless(
            $membership->facility_id === $request->user('facility')?->facility_id
            && $service->doctor_facility_id === $membership->id,
            404,
        );
    }

    private function isUsedInSchedule(DoctorService $service): bool
    {
        $schedules = DoctorSchedule::query()
            ->where('doctor_facility_id', $service->doctor_facility_id)
            ->with('exceptions')
            ->get();

        foreach ($schedules as $schedule) {
            $periods = [
                ...$schedule->periods,
                ...$schedule->exceptions->flatMap(fn ($exception) => $exception->periods ?? [])->all(),
            ];

            foreach ($periods as $period) {
                if (in_array($service->id, $period['service_ids'] ?? [], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function respond(
        Request $request,
        DoctorFacility $membership,
        string $message,
    ): JsonResponse|RedirectResponse {
        $url = route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
