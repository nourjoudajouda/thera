<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Reception\CallFacilityPatientRequest;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\FacilityUser;
use App\Notifications\FacilityAppointmentChanged;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacilityReceptionQueueController extends Controller
{
    public function store(
        CallFacilityPatientRequest $request,
        DoctorAppointment $doctorAppointment,
    ): JsonResponse|RedirectResponse {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $appointment = DB::transaction(function () use ($request, $doctorAppointment, $facilityUser): DoctorAppointment {
            $appointment = DoctorAppointment::query()->lockForUpdate()->findOrFail($doctorAppointment->id);
            $appointment->load([
                'doctor',
                'doctorFacility.facility',
                'queueEntry',
                'visit',
            ])->loadSum('payments as paid_minor', 'amount_minor');
            abort_unless(
                $appointment->doctorFacility->facility_id === $facilityUser->facility_id
                && $facilityUser->canAccessDoctorAppointments($appointment->doctorFacility, 'manage_waiting_queue'),
                404,
            );

            if ($appointment->revision !== $request->integer('revision')) {
                throw ValidationException::withMessages(['revision' => 'تغيّرت بيانات الموعد. حدّث قائمة الانتظار قبل الاستدعاء.']);
            }

            $today = CarbonImmutable::today(config('thera.schedule_timezone'));
            if (! $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->isSameDay($today)
                || $appointment->doctorFacility->membership_status !== DoctorFacility::STATUS_ACTIVE
                || ! $appointment->doctorFacility->facility->is_active
                || $appointment->queueState() !== 'ready') {
                throw ValidationException::withMessages([
                    'revision' => 'الاستدعاء متاح لموعد اليوم بعد تسجيل الوصول واستكمال شروط الجاهزية فقط.',
                ]);
            }

            $entry = $appointment->queueEntry()->create([
                'doctor_id' => $appointment->doctor_id,
                'called_at' => CarbonImmutable::now('UTC'),
            ]);
            $appointment->update(['revision' => $appointment->revision + 1]);
            $appointment->events()->create([
                'doctor_id' => $appointment->doctor_id,
                'actor_facility_user_id' => $facilityUser->id,
                'action' => 'patient_called',
                'after' => [
                    'queue_entry_id' => $entry->id,
                    'called_at' => $entry->called_at->toIso8601String(),
                    'revision' => $appointment->revision,
                ],
            ]);

            return $appointment;
        }, 3);

        $appointment->loadMissing(['doctor', 'doctorFacility.facility']);
        $appointment->doctor->notify(new FacilityAppointmentChanged($appointment, $facilityUser, 'patient_called'));
        $url = route('facility.reception.index', [
            'date' => $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString(),
        ]);
        $message = 'تم تسجيل استدعاء المريض وإشعار الطبيب. لم تبدأ زيارة طبية.';

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
