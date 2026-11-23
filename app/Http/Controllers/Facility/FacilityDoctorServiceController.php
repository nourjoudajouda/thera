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

        return $this->respond($request, $doctorFacility, __('facility_doctors.the_service_was_linked_to_the_doctor'));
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

        return $this->respond($request, $doctorFacility, __('facility_doctors.the_service_price_and_settings_were_updated'));
    }

    public function destroy(
        Request $request,
        DoctorFacility $doctorFacility,
        DoctorService $doctorService,
    ): JsonResponse|RedirectResponse {
        abort_unless($request->user('facility')?->canManageFacilityServices(), 403);
        $this->ensureOwnedService($request, $doctorFacility, $doctorService);

        if (DoctorAppointment::query()->where('doctor_service_id', $doctorService->id)->exists()
            || $this->isUsedInSchedule($doctorService)) {
            throw ValidationException::withMessages([
                'service' => __('facility_doctors.a_service_linked_to_appointments_or_working'),
            ]);
        }

        $doctorService->delete();

        return $this->respond($request, $doctorFacility, __('facility_doctors.the_service_was_removed_from_the_doctor'));
    }

    private function ensureConfigurableMembership(DoctorFacility $membership): void
    {
        if (! in_array($membership->membership_status, [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED], true)) {
            throw ValidationException::withMessages([
                'membership' => __('facility_doctors.services_can_be_configured_after_the_doctor'),
            ]);
        }
    }

    private function ensureMatchingSpecialty(DoctorFacility $membership, FacilityService $catalogService): void
    {
        $specialtyId = $membership->specialty_id
            ?? $membership->doctor->primarySpecialtyAssignment?->specialty_id;

        if (! $specialtyId || $catalogService->specialty_id !== $specialtyId) {
            throw ValidationException::withMessages([
                'facility_service_id' => __('facility_doctors.choose_a_service_matching_the_approved_specialty'),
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
                'is_active' => __('facility_doctors.activating_the_service_requires_an_active_membership'),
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
        if ($request->input('return_to') === 'services') {
            $url = route('facility.services.index', ['view' => 'doctors']);
        }

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
