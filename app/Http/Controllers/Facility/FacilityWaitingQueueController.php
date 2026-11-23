<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Reception\ManageFacilityWaitingQueueRequest;
use App\Models\DoctorAppointment;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityWaitingQueueController extends Controller
{
    public function update(
        ManageFacilityWaitingQueueRequest $request,
        DoctorAppointment $doctorAppointment,
    ): JsonResponse|RedirectResponse {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        $data = $request->validated();

        DB::transaction(function () use ($doctorAppointment, $facilityUser, $data): void {
            $appointment = DoctorAppointment::query()->lockForUpdate()->findOrFail($doctorAppointment->id);
            $appointment->load(['doctorFacility.facility', 'visit']);
            abort_unless(
                $appointment->doctorFacility->facility_id === $facilityUser->facility_id
                && $facilityUser->canAccessDoctorAppointments($appointment->doctorFacility, 'manage_waiting_queue'),
                404,
            );

            if ($appointment->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => __('facility.reception.backend.stale_queue')]);
            }

            $this->ensureManageable($appointment, $data['operation']);

            if (in_array($data['operation'], ['move_up', 'move_down'], true)) {
                $this->reorder($appointment, $facilityUser, $data['operation'], $data['reason']);

                return;
            }

            $this->changeStatus($appointment, $facilityUser, $data['operation'], $data['reason']);
        }, 3);

        $url = route('facility.reception.index', [
            'date' => $doctorAppointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString(),
        ]);
        $message = __('facility.reception.backend.saved');

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }

    private function ensureManageable(DoctorAppointment $appointment, string $operation): void
    {
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $isToday = $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->isSameDay($today);

        $requiresArrival = in_array($operation, ['move_up', 'move_down', 'mark_departed'], true);
        if (! $isToday || $appointment->status !== 'confirmed' || ($requiresArrival && ! $appointment->arrived_at) || $appointment->visit || ! $appointment->doctorFacility->facility->is_active) {
            throw ValidationException::withMessages([
                'operation' => __('facility.reception.backend.operation_unavailable'),
            ]);
        }

        if ($operation === 'mark_late' && ! $appointment->arrived_at && $appointment->starts_at->isFuture()) {
            throw ValidationException::withMessages(['operation' => __('facility.reception.backend.late_before_time')]);
        }
    }

    private function reorder(DoctorAppointment $appointment, FacilityUser $facilityUser, string $operation, string $reason): void
    {
        if ($appointment->queue_status === 'departed') {
            throw ValidationException::withMessages(['operation' => __('facility.reception.backend.restore_before_move')]);
        }

        $queue = $this->queueFor($appointment);
        $currentIndex = $queue->search(fn (DoctorAppointment $item): bool => $item->is($appointment));
        $targetIndex = $operation === 'move_up' ? $currentIndex - 1 : $currentIndex + 1;

        if ($currentIndex === false || ! $queue->has($targetIndex)) {
            throw ValidationException::withMessages(['operation' => __('facility.reception.backend.queue_edge')]);
        }

        $beforeOrder = $currentIndex + 1;
        $items = $queue->all();
        [$items[$currentIndex], $items[$targetIndex]] = [$items[$targetIndex], $items[$currentIndex]];

        foreach ($items as $index => $item) {
            $item->updateQuietly(['queue_order' => $index + 1]);
        }

        $appointment->updateQuietly(['revision' => $appointment->revision + 1]);
        $appointment->events()->create([
            'doctor_id' => $appointment->doctor_id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'queue_reordered',
            'reason' => $reason,
            'before' => ['queue_order' => $beforeOrder],
            'after' => ['queue_order' => $targetIndex + 1, 'revision' => $appointment->revision],
        ]);
    }

    private function changeStatus(DoctorAppointment $appointment, FacilityUser $facilityUser, string $operation, string $reason): void
    {
        $queueStatus = match ($operation) {
            'mark_late' => 'late',
            'mark_departed' => 'departed',
            'restore' => null,
        };

        if ($appointment->queue_status === $queueStatus) {
            throw ValidationException::withMessages(['operation' => __('facility.reception.backend.state_exists')]);
        }

        $before = ['queue_status' => $appointment->queue_status, 'queue_order' => $appointment->queue_order];
        $appointment->update([
            'queue_status' => $queueStatus,
            'queue_order' => $queueStatus === 'departed' ? null : $appointment->queue_order,
            'revision' => $appointment->revision + 1,
        ]);
        $appointment->events()->create([
            'doctor_id' => $appointment->doctor_id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'queue_status_changed',
            'reason' => $reason,
            'before' => $before,
            'after' => ['queue_status' => $queueStatus, 'queue_order' => $appointment->queue_order, 'revision' => $appointment->revision],
        ]);
    }

    /** @return Collection<int, DoctorAppointment> */
    private function queueFor(DoctorAppointment $appointment): Collection
    {
        $day = $appointment->starts_at->setTimezone(config('thera.schedule_timezone'));

        return DoctorAppointment::query()
            ->where('doctor_facility_id', $appointment->doctor_facility_id)
            ->where('status', 'confirmed')
            ->whereNotNull('arrived_at')
            ->where(fn ($query) => $query->whereNull('queue_status')->orWhere('queue_status', '!=', 'departed'))
            ->whereDoesntHave('visit')
            ->where('starts_at', '>=', $day->startOfDay()->utc())
            ->where('starts_at', '<', $day->addDay()->startOfDay()->utc())
            ->lockForUpdate()
            ->orderByRaw('case when queue_order is null then 1 else 0 end')
            ->orderBy('queue_order')
            ->orderBy('arrived_at')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }
}
