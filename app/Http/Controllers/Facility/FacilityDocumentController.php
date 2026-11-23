<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use App\Services\FacilityDocumentCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class FacilityDocumentController extends Controller
{
    public function __invoke(Request $request, FacilityDocumentCatalog $catalog): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(array_keys(FacilityDocumentCatalog::TYPES))],
            'doctor_facility_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $filters = collect($filters)
            ->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)
            ->filter(fn (mixed $value): bool => $value !== null && $value !== '')
            ->all();
        $memberships = $catalog->accessibleMemberships($facilityUser);
        $records = $catalog->records($facilityUser, $filters);
        $page = max(1, $request->integer('page', 1));
        $documents = new LengthAwarePaginator(
            $records->forPage($page, 20)->values(),
            $records->count(),
            20,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
        $counts = collect(array_keys(FacilityDocumentCatalog::TYPES))
            ->mapWithKeys(fn (string $type): array => [$type => $records->where('type', $type)->count()])
            ->all();
        $printableMembershipIds = $facilityUser->canManageAllFacilityAppointments()
            ? $memberships->modelKeys()
            : $facilityUser->doctorStaffAuthorizations()
                ->whereIn('doctor_facility_id', $memberships->modelKeys())
                ->where('is_active', true)
                ->whereJsonContains('permissions', 'print_documents')
                ->pluck('doctor_facility_id')
                ->all();
        $recentPrints = FacilityDocumentPrint::query()
            ->where('facility_id', $facilityUser->facility_id)
            ->whereHas('doctorAppointment', fn (Builder $query): Builder => $query->whereIn('doctor_facility_id', $memberships->modelKeys()))
            ->where('action', FacilityDocumentPrint::ACTION_PRINT_REQUESTED)
            ->latest('occurred_at')
            ->latest('id')
            ->limit(6)
            ->get();

        return response()->view('facility.documents.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
            'documents' => $documents,
            'memberships' => $memberships,
            'types' => FacilityDocumentCatalog::TYPES,
            'counts' => $counts,
            'filters' => $filters,
            'printableMembershipIds' => $printableMembershipIds,
            'recentPrints' => $recentPrints,
        ])->header('Cache-Control', 'private, no-store');
    }
}
