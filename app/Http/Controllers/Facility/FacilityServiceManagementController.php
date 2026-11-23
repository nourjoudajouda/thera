<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorFacility;
use App\Models\DoctorService;
use App\Models\FacilityService;
use App\Models\FacilityUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class FacilityServiceManagementController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $filters = $request->validate([
            'view' => ['nullable', Rule::in(['catalog', 'doctors'])],
            'search' => ['nullable', 'string', 'max:100'],
            'specialty_id' => [
                'nullable',
                'integer',
                Rule::exists('facility_specialties', 'specialty_id')->where('facility_id', $facilityUser->facility_id),
            ],
            'state' => ['nullable', Rule::in(['active', 'inactive'])],
            'doctor_facility_id' => [
                'nullable',
                'integer',
                Rule::exists('doctor_facilities', 'id')->where('facility_id', $facilityUser->facility_id),
            ],
        ]);
        $filters = collect($filters)
            ->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)
            ->filter(fn (mixed $value): bool => $value !== null && $value !== '')
            ->all();
        $view = $filters['view'] ?? 'catalog';
        $facility = $facilityUser->facility;

        $catalogBase = FacilityService::query()->whereBelongsTo($facility);
        $doctorServicesBase = DoctorService::query()
            ->whereHas('doctorFacility', fn (Builder $query): Builder => $query->whereBelongsTo($facility));

        $counts = [
            'catalog' => (clone $catalogBase)->count(),
            'active_catalog' => (clone $catalogBase)->where('is_active', true)->count(),
            'doctor_services' => (clone $doctorServicesBase)->count(),
            'booking_enabled' => (clone $doctorServicesBase)->bookingEnabled()->count(),
        ];

        if ($view === 'doctors') {
            $records = $doctorServicesBase
                ->with([
                    'doctorFacility.doctor:id,name,verification_status',
                    'doctorFacility.facility:id,name,is_active,bookings_enabled',
                    'doctorFacility.specialty:id,name_ar,name_en',
                    'facilityService.specialty:id,name_ar,name_en',
                ])
                ->when($filters['search'] ?? null, fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhereHas('doctorFacility.doctor', fn (Builder $query): Builder => $query->where('name', 'like', '%'.$search.'%'))))
                ->when($filters['specialty_id'] ?? null, fn (Builder $query, int $specialtyId): Builder => $query->whereHas('doctorFacility', fn (Builder $query): Builder => $query->where('specialty_id', $specialtyId)))
                ->when($filters['doctor_facility_id'] ?? null, fn (Builder $query, int $membershipId): Builder => $query->where('doctor_facility_id', $membershipId))
                ->when(($filters['state'] ?? null) === 'active', fn (Builder $query): Builder => $query->where('is_active', true))
                ->when(($filters['state'] ?? null) === 'inactive', fn (Builder $query): Builder => $query->where('is_active', false))
                ->latest('updated_at')
                ->latest('id')
                ->paginate(15)
                ->withQueryString();
        } else {
            $records = $catalogBase
                ->with('specialty:id,name_ar,name_en')
                ->withCount([
                    'doctorServices',
                    'doctorServices as active_doctor_services_count' => fn (Builder $query): Builder => $query->where('is_active', true),
                ])
                ->when($filters['search'] ?? null, fn (Builder $query, string $search): Builder => $query->where(fn (Builder $query): Builder => $query
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('notes', 'like', '%'.$search.'%')))
                ->when($filters['specialty_id'] ?? null, fn (Builder $query, int $specialtyId): Builder => $query->where('specialty_id', $specialtyId))
                ->when(($filters['state'] ?? null) === 'active', fn (Builder $query): Builder => $query->where('is_active', true))
                ->when(($filters['state'] ?? null) === 'inactive', fn (Builder $query): Builder => $query->where('is_active', false))
                ->latest('updated_at')
                ->latest('id')
                ->paginate(15)
                ->withQueryString();
        }

        $specialties = $facility->specialtyAssignments()
            ->with('specialty:id,name_ar,name_en')
            ->get()
            ->pluck('specialty')
            ->sortBy('name_ar')
            ->values();
        $memberships = $facility->doctorMemberships()
            ->whereIn('membership_status', [DoctorFacility::STATUS_ACTIVE, DoctorFacility::STATUS_SUSPENDED])
            ->with(['doctor:id,name,verification_status', 'specialty:id,name_ar,name_en'])
            ->get()
            ->sortBy('doctor.name')
            ->values();
        $catalogOptions = $facility->services()
            ->where('is_active', true)
            ->with('specialty:id,name_ar,name_en')
            ->orderBy('name')
            ->get();

        return response()->view('facility.services.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facility,
            'records' => $records,
            'view' => $view,
            'filters' => $filters,
            'counts' => $counts,
            'specialties' => $specialties,
            'memberships' => $memberships,
            'catalogOptions' => $catalogOptions,
            'canManage' => $facilityUser->canManageFacilityServices(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
