<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\OperationalDepartment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PatientDiagnosticDepartmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:laboratory,radiology'],
            'city' => ['nullable', 'string', 'max:80'],
            'facility_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $available = OperationalDepartment::availableForDiagnostics()
            ->where('type', $data['type'])
            ->when($data['facility_id'] ?? null, fn (Builder $query, int $id) => $query->where('facility_id', $id));

        $cities = Facility::query()->whereIn('id', (clone $available)->select('facility_id'))
            ->whereNotNull('city')->where('city', '!=', '')->distinct()->orderBy('city')->pluck('city');
        $departments = $available
            ->when($data['city'] ?? null, fn (Builder $query, string $city) => $query
                ->whereHas('facility', fn (Builder $facility) => $facility->where('city', $city)))
            ->with('facility:id,name,city,photo_path')
            ->orderBy('name')->orderBy('id')->paginate(20);

        return response()->json([
            'data' => $departments->getCollection()->map(fn (OperationalDepartment $department): array => [
                ...$department->only('id', 'name', 'type', 'phone', 'address'),
                'facility' => $department->facility->only('id', 'name', 'city'),
                'photo_url' => $department->facility->photoUrl(),
            ]),
            'meta' => [
                'cities' => $cities,
                'current_page' => $departments->currentPage(),
                'last_page' => $departments->lastPage(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function examinations(int $department): JsonResponse
    {
        $provider = OperationalDepartment::availableForDiagnostics()->findOrFail($department);
        $examinations = $provider->examinations()->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'instructions', 'requires_order']);

        return response()->json([
            'data' => $examinations,
            'meta' => ['accepts_internal_orders' => $provider->accepts_internal_orders],
        ])->header('Cache-Control', 'private, no-store');
    }
}
