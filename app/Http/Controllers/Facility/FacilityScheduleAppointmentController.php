<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Doctors\ResolveScheduleAppointmentRequest;
use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Notifications\FacilityAppointmentChanged;
use App\Services\Scheduling\DoctorScheduleImpact;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityScheduleAppointmentController extends Controller
{
    public function __invoke(ResolveScheduleAppointmentRequest $request, DoctorFacility $doctorFacility, DoctorAppointment $doctorAppointment, DoctorScheduleImpact $impact): JsonResponse|RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $data, $doctorFacility, $doctorAppointment, $impact): void {
            Doctor::query()->lockForUpdate()->findOrFail($doctorFacility->doctor_id);
            $schedule = $doctorFacility->schedule()->lockForUpdate()->firstOrFail();
            $appointment = DoctorAppointment::query()->lockForUpdate()->findOrFail($doctorAppointment->id);
            if ($schedule->revision !== (int) $data['schedule_revision'] || $appointment->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => __('تغيّر الجدول أو الموعد؛ حدّث الصفحة قبل المعالجة.')]);
            }
            abort_unless($appointment->doctor_facility_id === $doctorFacility->id, 404);
            if ($appointment->arrived_at || $appointment->visit()->exists() || $appointment->starts_at->lessThanOrEqualTo(now('UTC'))) {
                throw ValidationException::withMessages(['action' => __('الموعد بدأ أو سُجل حضور المريض؛ يلزم التعامل معه من مسار الاستقبال.')]);
            }
            if (! $impact->appointments($doctorFacility)->contains(fn (array $item): bool => $item['appointment']->id === $appointment->id)) {
                throw ValidationException::withMessages(['action' => __('هذا الموعد لم يعد ضمن الحجوزات المتأثرة. حدّث الصفحة.')]);
            }
            $appointment->loadSum('payments as paid_minor', 'amount_minor');
            $before = [...$appointment->auditSnapshot(), 'paid_minor' => $appointment->paidMinor()];
            $changes = ['revision' => $appointment->revision + 1];
            if ($data['action'] === 'rescheduled') {
                $service = $appointment->doctorService()->with('doctorFacility.facility', 'doctorFacility.doctor')->firstOrFail();
                $service->duration_minutes = $appointment->duration_minutes;
                $preview = $schedule->load('exceptions')->preview(CarbonImmutable::parse($data['date'], config('thera.schedule_timezone')), $service, $appointment->id);
                if (! in_array($data['time'], $preview['slots'], true)) {
                    throw ValidationException::withMessages(['time' => __('الوقت الجديد غير متاح وفق الجدول الحالي. اختر وقتًا آخر.')]);
                }
                $start = CarbonImmutable::parse($data['date'].' '.$data['time'], config('thera.schedule_timezone'))->utc();
                $changes += ['starts_at' => $start, 'ends_at' => $start->addMinutes($appointment->duration_minutes)];
            } else {
                $changes['status'] = 'cancelled';
            }
            $appointment->update($changes);
            $appointment->events()->create([
                'doctor_id' => $appointment->doctor_id,
                'actor_facility_user_id' => $request->user('facility')->id,
                'action' => $data['action'],
                'reason' => $data['reason'],
                'before' => $before,
                'after' => [...$appointment->auditSnapshot(), 'paid_minor' => $appointment->paidMinor(),
                    'schedule_revision' => $schedule->revision,
                    'financial_review_minor' => $data['action'] === 'cancelled' && ! $appointment->is_test ? max(0, $appointment->paidMinor()) : 0],
            ]);
        }, 3);
        $doctorAppointment->refresh()->load('doctorFacility.facility', 'doctor');
        $doctorAppointment->doctor->notify(new FacilityAppointmentChanged($doctorAppointment, $request->user('facility'), $data['action']));
        $url = route('facility.doctors.show', ['doctorFacility' => $doctorFacility, 'tab' => 'schedule']);
        $message = __('تمت معالجة الموعد وحفظ السبب والإشعارات والسجل المالي.');

        return $request->expectsJson() ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
