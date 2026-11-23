<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\FacilityUser;
use App\Services\Facility\FacilityAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class FacilityAuditLogController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, FacilityAuditLog $auditLog): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser && $facilityUser->canViewFacilityAuditLog(), 403);
        $filters = $request->validate([
            'source' => ['nullable', Rule::in(array_keys(FacilityAuditLog::SOURCES))],
            'actor_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $events = $auditLog->paginate($facilityUser->facility_id, $filters);
        $actors = FacilityUser::query()
            ->where('facility_id', $facilityUser->facility_id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->view('facility.audit-log.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
            'events' => $events,
            'actors' => $actors,
            'filters' => $filters,
            'sources' => FacilityAuditLog::SOURCES,
        ])->header('Cache-Control', 'private, no-store');
    }
}
