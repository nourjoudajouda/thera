<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FacilitySearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('facility');
        abort_unless($user instanceof FacilityUser, 403);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim($data['q'] ?? '');
        $items = [];
        if (mb_strlen($search) >= 2) {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $appointmentId = ltrim($search, '#');
            $appointments = DoctorAppointment::query()
                ->whereIn('doctor_facility_id', $user->accessibleDoctorFacilityIds('view_appointments'))
                ->where('is_test', false)
                ->where(function (Builder $query) use ($pattern, $appointmentId): void {
                    $query->whereRaw("patient_name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("patient_phone LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("service_name LIKE ? ESCAPE '!'", [$pattern])
                        ->when(ctype_digit($appointmentId), fn (Builder $idQuery): Builder => $idQuery->orWhereKey((int) $appointmentId));
                })
                ->with('doctor:id,name')
                ->orderByDesc('starts_at')
                ->orderByDesc('id')
                ->limit(20)
                ->get(['id', 'doctor_id', 'doctor_patient_id', 'patient_name', 'patient_phone', 'service_name', 'starts_at']);

            $items = $appointments->take(5)->map(fn (DoctorAppointment $appointment): array => [
                'kind' => 'appointment',
                'label' => __('facility.navigation.appointments').' #'.$appointment->id,
                'title' => $appointment->patient_name,
                'subtitle' => $appointment->doctor->name.' · '.$appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i').' · '.$appointment->service_name,
                'url' => route('facility.appointments.index', ['date' => $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString(), 'search' => '#'.$appointment->id]),
            ])->all();
            $patients = $appointments->unique(fn (DoctorAppointment $appointment): string => $appointment->patient_phone ?: $appointment->patient_name)->take(5)
                ->map(fn (DoctorAppointment $appointment): array => [
                    'kind' => 'patient',
                    'label' => __('facility.navigation.patients'),
                    'title' => $appointment->patient_name,
                    'subtitle' => $appointment->patient_phone,
                    'url' => route('facility.patients.index', ['patient' => $appointment->id]),
                ])->all();
            $items = [...$items, ...$patients];
        }

        return response()->json(['items' => $items])->header('Cache-Control', 'private, no-store');
    }
}
