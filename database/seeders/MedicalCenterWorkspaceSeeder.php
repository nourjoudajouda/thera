<?php

namespace Database\Seeders;

use App\Models\DoctorAppointment;
use App\Models\DoctorDiagnosticOrder;
use App\Models\DoctorFacility;
use App\Models\DoctorPatient;
use App\Models\DoctorPayment;
use App\Models\DoctorPrescription;
use App\Models\DoctorReferral;
use App\Models\DoctorSchedule;
use App\Models\DoctorScheduleException;
use App\Models\DoctorService;
use App\Models\DoctorVisit;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use App\Services\Facility\FacilityAuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class MedicalCenterWorkspaceSeeder extends Seeder
{
    public function assertReady(int $facilityId): void
    {
        if (! app()->environment(['local', 'testing']) || ! extension_loaded('gd')) {
            throw new RuntimeException('Local demo seeding requires the local/testing environment and GD.');
        }
        $membership = $this->membership($facilityId);
        if (! $membership->facility->is_active || ! $membership->facility->bookings_enabled || ! $membership->schedule?->is_active || ! $membership->services()->where('is_active', true)->where('price_minor', '>', 0)->exists()) {
            throw new RuntimeException('An active schedule and service for a verified center doctor are required.');
        }
    }

    public function run(int $facilityId, string $date): void
    {
        $this->assertReady($facilityId);
        $membership = $this->membership($facilityId);
        $owner = FacilityUser::query()->where('facility_id', $facilityId)->where('role', 'owner')->firstOrFail();
        $service = $membership->services()->where('is_active', true)->where('price_minor', '>', 0)->orderBy('id')->firstOrFail();
        $today = CarbonImmutable::parse($date, config('thera.schedule_timezone'))->startOfDay();
        $schedule = $membership->schedule;
        $before = $schedule->only(['periods', 'daily_capacity', 'revision']);
        if ($schedule->daily_capacity < 20) {
            $schedule->update(['daily_capacity' => 20, 'revision' => $schedule->revision + 1]);
            app(FacilityAuditRecorder::class)->record($facilityId, $owner, 'schedule_updated', DoctorSchedule::class, $schedule->id, $membership->doctor->name, $before, $schedule->only(array_keys($before)), 'رفع السعة لاستيعاب حالات بيانات العرض التجريبية مع إبقاء فترات الدوام الأسبوعية.');
        }
        $exception = DoctorScheduleException::query()->where('doctor_schedule_id', $schedule->id)->whereDate('date', $date)->first()
            ?? new DoctorScheduleException(['doctor_schedule_id' => $schedule->id, 'date' => $date]);
        $exception->fill([
            'type' => DoctorScheduleException::TYPE_SPECIAL,
            'periods' => [['start' => '08:00', 'end' => '22:00', 'breaks' => [], 'service_ids' => $membership->services()->where('is_active', true)->pluck('id')->all()]],
            'note' => 'دوام خاص لعرض دورة العمل كاملة ببيانات تجريبية واضحة.',
        ])->save();
        $names = ['ليان منصور', 'محمد خليل', 'سارة ناصر', 'أحمد سالم', 'نور محمود', 'رامي عادل', 'هدى علي', 'يوسف حسن', 'هبة درويش', 'مريم أحمد', 'عمر إبراهيم', 'سلمى خالد', 'ريم صبري'];
        $states = ['not_arrived', 'waiting_payment', 'partial', 'ready', 'called', 'late', 'departed', 'in_visit', 'pending_results', 'completed', 'cancelled', 'no_show', 'credit'];
        foreach ($states as $index => $state) {
            $patient = DoctorPatient::query()->firstOrCreate(['doctor_id' => $membership->doctor_id, 'phone' => '+970599990'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)], ['name' => $names[$index]]);
            $start = $this->freeStart($membership, $service, $today);
            $appointment = $this->appointment($membership, $service, $patient, $owner, $start, $state);
            $this->stage($appointment, $owner, $state);
        }
        foreach ([1, 3, 7, 14] as $index => $offset) {
            $patient = DoctorPatient::query()->where('doctor_id', $membership->doctor_id)->where('phone', '+970599990'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT))->firstOrFail();
            $appointment = $this->appointment($membership, $service, $patient, $owner, $this->freeStart($membership, $service, $today->subDays($offset)), 'completed');
            $this->stage($appointment, $owner, 'completed');
        }
        $schedule->load('exceptions');
        for ($offset = 1; $offset <= 14; $offset++) {
            $day = $today->addDays($offset);
            for ($slot = 0; $slot < 2; $slot++) {
                $preview = $schedule->preview($day, $service);
                if ($preview['slots'] === []) {
                    break;
                }
                $patient = DoctorPatient::query()->where('doctor_id', $membership->doctor_id)->where('phone', '+970599990'.str_pad((string) (($offset + $slot) % 13 + 1), 3, '0', STR_PAD_LEFT))->firstOrFail();
                $start = CarbonImmutable::parse($day->toDateString().' '.$preview['slots'][0], config('thera.schedule_timezone'))->utc();
                $this->appointment($membership, $service, $patient, $owner, $start, 'upcoming');
            }
        }
    }

    private function membership(int $facilityId): DoctorFacility
    {
        return DoctorFacility::query()->where('facility_id', $facilityId)->where('membership_status', DoctorFacility::STATUS_ACTIVE)
            ->whereHas('doctor', fn ($query) => $query->where('verification_status', 'verified'))
            ->with(['doctor', 'facility', 'schedule', 'specialty'])->orderBy('id')->firstOrFail();
    }

    private function freeStart(DoctorFacility $membership, DoctorService $service, CarbonImmutable $day): CarbonImmutable
    {
        for ($minutes = 8 * 60; $minutes + $service->duration_minutes <= 22 * 60; $minutes += $service->duration_minutes) {
            $start = $day->startOfDay()->addMinutes($minutes)->utc();
            $conflict = DoctorAppointment::query()->where('doctor_id', $membership->doctor_id)->whereIn('status', ['confirmed', 'completed', 'pending_payment'])
                ->where('starts_at', '<', $start->addMinutes($service->duration_minutes))->where('ends_at', '>', $start)->exists();
            if (! $conflict) {
                return $start;
            }
        }
        throw new RuntimeException('There are not enough free slots for the demo; the refresh was rolled back.');
    }

    private function appointment(DoctorFacility $membership, DoctorService $service, DoctorPatient $patient, FacilityUser $owner, CarbonImmutable $start, string $state): DoctorAppointment
    {
        $appointment = DoctorAppointment::query()->create([
            'doctor_id' => $membership->doctor_id, 'doctor_facility_id' => $membership->id, 'doctor_service_id' => $service->id,
            'doctor_patient_id' => $patient->id, 'patient_name' => $patient->name, 'patient_phone' => $patient->phone,
            'service_name' => $service->name, 'price_minor' => $service->price_minor, 'currency' => $service->currency,
            'duration_minutes' => $service->duration_minutes, 'starts_at' => $start, 'ends_at' => $start->addMinutes($service->duration_minutes),
            'status' => 'confirmed', 'source' => 'facility', 'revision' => 1, 'request_key' => (string) Str::uuid(), 'request_fingerprint' => hash('sha256', $patient->id.$start->toIso8601String().$state),
            'notes' => 'بيانات عرض تجريبية — سيناريو '.$state.'. لا تمثل سجلاً طبياً أو تحويلاً مصرفياً حقيقياً.',
        ]);
        $this->event($appointment, $owner, 'created', [], $appointment->auditSnapshot(), $start->subDay()->min(CarbonImmutable::now()));

        return $appointment;
    }

    private function stage(DoctorAppointment $appointment, FacilityUser $owner, string $state): void
    {
        $time = $appointment->starts_at;
        if (in_array($state, ['not_arrived', 'upcoming'], true)) {
            return;
        }
        if (in_array($state, ['cancelled', 'no_show', 'late'], true)) {
            $attributes = $state === 'late' ? ['queue_status' => 'late'] : ['status' => $state];
            $this->change($appointment, $owner, $attributes, $state === 'late' ? 'queue_status_changed' : $state, $time->addMinutes(20));

            return;
        }
        if ($state !== 'credit') {
            $this->change($appointment, $owner, ['arrived_at' => $time->subMinutes(10)], 'arrived', $time->subMinutes(10));
        }
        if ($state !== 'waiting_payment') {
            $amount = $state === 'partial' ? max(1, intdiv($appointment->price_minor, 2)) : $appointment->price_minor;
            $payment = $this->payment($appointment, $owner, $amount);
            if ($state === 'ready') {
                $this->payment($appointment, $owner, -$amount, $payment);
                $this->payment($appointment, $owner, $amount, null, true);
            }
        }
        if ($state === 'credit') {
            $this->change($appointment, $owner, ['status' => 'cancelled'], 'cancelled', $time);
        } elseif ($state === 'departed') {
            $this->change($appointment, $owner, ['queue_status' => 'departed'], 'queue_status_changed', $time->addMinutes(15));
        } elseif (in_array($state, ['called', 'in_visit', 'pending_results', 'completed'], true)) {
            $appointment->queueEntry()->create(['doctor_id' => $appointment->doctor_id, 'called_at' => $time]);
            $this->event($appointment, $owner, 'patient_called', [], ['called_at' => $time->toIso8601String()], $time);
            if ($state !== 'called') {
                $this->visit($appointment, $owner, $state);
            }
        }
    }

    private function payment(DoctorAppointment $appointment, FacilityUser $owner, int $amount, ?DoctorPayment $original = null, bool $transfer = false): DoctorPayment
    {
        $proof = null;
        if ($transfer) {
            $path = 'facility-demo/transfer-'.Str::uuid().'.png';
            $this->image($path, ['THERA - DEMO TRANSFER RECEIPT', 'Appointment #'.$appointment->id, 'Amount: '.DoctorAppointment::formatMoney($amount, $appointment->currency).' '.$appointment->currency, 'Display fixture only - no banking transaction.']);
            $proof = ['path' => $path, 'original_name' => 'demo-transfer.png', 'mime_type' => 'image/png', 'size' => Storage::disk('local')->size($path), 'checksum' => hash('sha256', Storage::disk('local')->get($path))];
        }
        $payment = new DoctorPayment([
            'doctor_id' => $appointment->doctor_id, 'doctor_appointment_id' => $appointment->id, 'facility_user_id' => $owner->id,
            'kind' => $original ? 'reversal' : 'payment', 'amount_minor' => $amount, 'currency' => $appointment->currency,
            'method' => $transfer ? 'bank_transfer' : 'cash', 'reversal_of_id' => $original?->id, 'transfer_proof' => $proof,
            'reason' => $original ? 'تصحيح طريقة التحصيل التجريبية مع إبقاء الإيصال الأصلي.' : 'قيد عرض تجريبي فقط.',
            'request_key' => (string) Str::uuid(), 'request_fingerprint' => hash('sha256', (string) Str::uuid()),
            'receipt_snapshot' => ['patient_name' => $appointment->patient_name, 'service_name' => $appointment->service_name, 'facility_name' => $owner->facility->name, 'starts_at' => $appointment->starts_at->toIso8601String(), 'price_minor' => $appointment->price_minor, 'currency' => $appointment->currency],
        ]);
        $payment->forceFill(['created_at' => $appointment->starts_at->subMinutes(5), 'updated_at' => $appointment->starts_at->subMinutes(5)])->save();
        $this->event($appointment, $owner, $original ? 'payment_reversed' : 'payment_recorded', [], ['payment_id' => $payment->id, 'amount_minor' => $amount], $appointment->starts_at->subMinutes(5));

        return $payment;
    }

    private function visit(DoctorAppointment $appointment, FacilityUser $owner, string $state): void
    {
        $visit = DoctorVisit::query()->create(['doctor_appointment_id' => $appointment->id, 'doctor_id' => $appointment->doctor_id, 'doctor_facility_id' => $appointment->doctor_facility_id, 'status' => 'initial', 'revision' => 1, 'started_at' => $appointment->starts_at->addMinutes(2),
            'content' => ['complaint' => 'مراجعة توضيحية للحالة العامة.', 'assessment' => 'تقييم تجريبي لعرض سير الزيارة دون استخدامه للرعاية الطبية.', 'physical_exam' => 'فحص توضيحي مدوّن.', 'treatment_plan' => 'تعليمات توضيحية للمتابعة.', 'followup_plan' => 'مراجعة النتائج في الموعد التالي.']]);
        $visit->revisions()->create(['doctor_id' => $visit->doctor_id, 'action' => 'started', 'revision' => 1, 'snapshot' => ['content' => $visit->content, 'status' => $visit->status]]);
        $this->event($appointment, $owner, 'visit_started', [], ['visit_id' => $visit->id], $visit->started_at, true);
        $snapshot = ['doctor_name' => $appointment->doctor->name, 'professional_title' => $appointment->doctor->professional_title, 'patient_name' => $appointment->patient_name, 'patient_phone' => $appointment->patient_phone, 'facility_name' => $owner->facility->name, 'specialty' => $appointment->doctorFacility->specialty?->name_ar ?? '', 'visit_date' => $visit->started_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i'), 'stamp_data_uri' => null, 'logo_data_uri' => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/doctor/thera-logo.png'))), 'fixture' => 'center-workspace-demo'];
        $approved = $state !== 'in_visit';
        $prescription = DoctorPrescription::query()->create(['doctor_id' => $appointment->doctor_id, 'doctor_visit_id' => $visit->id, 'revision' => 1, 'status' => 'draft', 'content' => ['items' => [['source' => 'custom', 'name' => 'مستحضر توضيحي للعرض', 'strength' => 'تركيز توضيحي', 'dosage_form' => 'شكل توضيحي', 'dose' => 'حسب تعليمات المثال', 'frequency' => 'تكرار توضيحي', 'duration' => 'مدة توضيحية', 'quantity' => 'عبوة عرض', 'instructions' => 'بيانات تجريبية لا تستخدم كوصفة علاجية.']]]]);
        if ($approved) {
            $prescription->update(['status' => 'approved', 'approved_at' => $visit->started_at, 'issued_snapshot' => $snapshot, 'revision' => 2]);
        }
        $prescription->revisions()->create(['doctor_id' => $visit->doctor_id, 'action' => $approved ? 'approved' : 'created', 'revision' => $prescription->revision, 'snapshot' => ['content' => $prescription->content, 'issued_snapshot' => $prescription->issued_snapshot]]);
        foreach (['lab', 'radiology'] as $kind) {
            $order = DoctorDiagnosticOrder::query()->create(['doctor_id' => $appointment->doctor_id, 'doctor_visit_id' => $visit->id, 'kind' => $kind, 'status' => 'draft', 'priority' => 'normal', 'revision' => 1, 'request_key' => (string) Str::uuid(), 'content' => ['clinical_context' => 'طلب تجريبي لعرض دورة المستندات.', 'items' => [['id' => (string) Str::uuid(), 'source' => 'custom', 'name' => $kind === 'lab' ? 'صورة دم كاملة (مثال)' : 'صورة أشعة توضيحية', 'body_area' => 'موضع توضيحي', 'instructions' => 'للعرض فقط.']]]]);
            if ($approved) {
                $order->update(['status' => 'approved', 'approved_at' => $visit->started_at, 'issued_snapshot' => $snapshot, 'revision' => 2]);
            }
            $order->revisions()->create(['doctor_id' => $visit->doctor_id, 'action' => $approved ? 'approved' : 'created', 'revision' => $order->revision, 'snapshot' => ['content' => $order->content, 'issued_snapshot' => $order->issued_snapshot]]);
            if ($approved && $kind === 'lab') {
                $path = 'facility-demo/report-'.Str::uuid().'.png';
                $this->image($path, ['THERA DEMO - EXTERNAL LAB REPORT', 'Appointment #'.$appointment->id, 'Sample result for interface review only.', 'Not a clinical report or medical advice.']);
                $order->externalReports()->create(['doctor_id' => $appointment->doctor_id, 'title' => 'نتيجة مختبر توضيحية', 'source_name' => 'مختبر تجريبي', 'report_date' => $appointment->starts_at->toDateString(), 'file_path' => $path, 'file_mime' => 'image/png', 'file_size' => Storage::disk('local')->size($path), 'file_sha256' => hash('sha256', Storage::disk('local')->get($path)), 'request_key' => (string) Str::uuid(), 'reviewed_at' => $state === 'completed' ? $visit->started_at->addMinutes(5) : null, 'review_note' => $state === 'completed' ? 'تمت مراجعة نتيجة العرض.' : null]);
            }
        }
        DoctorReferral::query()->create(['doctor_id' => $appointment->doctor_id, 'doctor_visit_id' => $visit->id, 'kind' => 'followup', 'status' => 'draft', 'priority' => 'normal', 'revision' => 1, 'request_key' => (string) Str::uuid(), 'content' => ['title' => 'متابعة توضيحية', 'reason' => 'مراجعة النتائج.', 'due_date' => $appointment->starts_at->addWeek()->toDateString(), 'followup_kind' => 'after_result', 'time_window' => 'morning']]);
        if ($state === 'completed') {
            $visit->update(['status' => 'completed', 'closed_at' => $appointment->ends_at, 'revision' => 2]);
            $visit->revisions()->create(['doctor_id' => $visit->doctor_id, 'action' => 'completed', 'revision' => 2, 'snapshot' => ['content' => $visit->content, 'status' => 'completed']]);
            $this->change($appointment, $owner, ['status' => 'completed'], 'visit_completed', $appointment->ends_at, true);
            foreach ([FacilityDocumentPrint::ACTION_PREVIEWED, FacilityDocumentPrint::ACTION_PRINT_REQUESTED] as $action) {
                FacilityDocumentPrint::query()->create(['facility_id' => $owner->facility_id, 'facility_user_id' => $owner->id, 'doctor_appointment_id' => $appointment->id, 'document_type' => 'visit_summary', 'document_id' => $visit->id, 'document_reference' => 'VIS-'.$visit->id, 'action' => $action, 'patient_name' => $appointment->patient_name, 'actor_name' => $owner->name, 'ip_address' => '127.0.0.1', 'user_agent' => 'THERA demo fixture', 'occurred_at' => $appointment->ends_at->addMinutes(2)]);
            }
        } else {
            $visit->synchronizeWorkflowStatus();
        }
    }

    /** @param array<string, mixed> $attributes */
    private function change(DoctorAppointment $appointment, FacilityUser $owner, array $attributes, string $action, CarbonImmutable $time, bool $doctor = false): void
    {
        $before = $appointment->auditSnapshot();
        $appointment->update([...$attributes, 'revision' => $appointment->revision + 1]);
        $this->event($appointment, $owner, $action, $before, $appointment->auditSnapshot(), $time, $doctor);
    }

    /** @param array<string, mixed> $before
     * @param  array<string, mixed>  $after
     */
    private function event(DoctorAppointment $appointment, FacilityUser $owner, string $action, array $before, array $after, CarbonImmutable $time, bool $doctor = false): void
    {
        $event = $appointment->events()->make(['doctor_id' => $appointment->doctor_id, 'actor_doctor_id' => $doctor ? $appointment->doctor_id : null, 'actor_facility_user_id' => $doctor ? null : $owner->id, 'action' => $action, 'reason' => 'تهيئة سيناريو عرض تجريبي موثّق.', 'before' => $before, 'after' => $after]);
        $event->forceFill(['created_at' => $time, 'updated_at' => $time])->save();
    }

    /** @param list<string> $lines */
    private function image(string $path, array $lines): void
    {
        $image = imagecreatetruecolor(1000, 480);
        $background = imagecolorallocate($image, 247, 250, 254);
        $ink = imagecolorallocate($image, 25, 49, 78);
        imagefill($image, 0, 0, $background);
        foreach ($lines as $index => $line) {
            imagestring($image, 5, 35, 50 + $index * 70, $line, $ink);
        }
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        if (! is_string($bytes) || ! Storage::disk('local')->put($path, $bytes)) {
            throw new RuntimeException('Could not save demo attachment; refresh rolled back.');
        }
    }
}
