<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorPatient;
use App\Models\DoctorPrescription;
use App\Models\DoctorService;
use App\Models\DoctorVisit;
use App\Models\Patient;
use App\Models\PatientDelegation;
use App\Models\PatientDoctorConsent;
use App\Models\PatientFavorite;
use App\Models\PatientNotification;
use App\Models\PatientReminder;
use App\Models\User;
use App\Services\PatientNotificationPublisher;
use App\Services\PatientSmsRecipientResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PatientAccountDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Patient demo data is restricted to local and testing environments.');
        }

        $user = User::query()->where('email', 'patient.demo@thera.test')->firstOrFail();
        $patient = Patient::query()->whereBelongsTo($user)->where('is_active', true)->sole();
        $service = DoctorService::query()->bookingEnabled()->whereHas('doctorFacility.doctor', fn ($query) => $query->where('email', 'doctor@thera.test'))
            ->with(['doctorFacility.doctor', 'doctorFacility.facility', 'doctorFacility.schedule.exceptions'])->orderBy('id')->firstOrFail();

        $publisher = app(PatientNotificationPublisher::class);
        app()->instance(PatientNotificationPublisher::class, new class(app(PatientSmsRecipientResolver::class)) extends PatientNotificationPublisher
        {
            /** Demo fixtures supply in-app notifications without triggering delivery. */
            public function publish(Patient $patient, string $kind, string $targetType, int $targetId, string $eventKey, ?int $facilityId = null): void {}
        });
        try {
            DB::transaction(function () use ($user, $patient, $service): void {
                Doctor::query()->lockForUpdate()->findOrFail($service->doctorFacility->doctor_id);
                Patient::query()->lockForUpdate()->findOrFail($patient->id);
                $this->profile($patient);
                $child = $this->family($user, $patient);
                $doctorId = $service->doctorFacility->doctor_id;
                PatientFavorite::query()->firstOrCreate(['user_id' => $user->id, 'doctor_id' => $doctorId]);
                PatientDoctorConsent::query()->firstOrCreate(['patient_id' => $patient->id, 'doctor_id' => $doctorId], [
                    'granted_by' => $user->id, 'expires_at' => now()->addDays(30), 'revoked_at' => null,
                ]);

                $confirmed = $this->appointment($service, $patient, 1, 'confirmed', 1);
                $pending = $this->appointment($service, $patient, 2, 'pending_payment', 2);
                $completed = $this->appointment($service, $patient, 3, 'completed', -7);
                $this->appointment($service, $patient, 4, 'cancelled', -14);
                $childAppointment = $this->appointment($service, $child, 5, 'confirmed', 3);
                $prescription = $this->document($completed);

                foreach ([$confirmed, $pending, $childAppointment] as $index => $appointment) {
                    $owner = $index === 2 ? $child : $patient;
                    PatientNotification::query()->firstOrCreate(['user_id' => $user->id, 'event_key' => 'patient-account-demo:appointment:'.$appointment->id], [
                        'patient_id' => $owner->id, 'kind' => 'appointment_updated', 'target_type' => 'appointment',
                        'target_id' => $appointment->id, 'push_state' => 'skipped', 'read_at' => $index === 1 ? now() : null,
                    ]);
                }
                PatientNotification::query()->firstOrCreate(['user_id' => $user->id, 'event_key' => 'patient-account-demo:document:'.$prescription->id], [
                    'patient_id' => $patient->id, 'kind' => 'medical_document', 'target_type' => 'prescription',
                    'target_id' => $prescription->id, 'push_state' => 'skipped',
                ]);
                foreach ([['مراجعة الموعد — تذكير تجريبي', '08:00', true], ['متابعة المستندات — تذكير تجريبي', '18:30', false]] as [$title, $time, $enabled]) {
                    PatientReminder::query()->firstOrCreate(['patient_id' => $patient->id, 'created_by' => $user->id, 'title' => $title], [
                        'time' => $time, 'timezone' => 'Asia/Hebron', 'enabled' => $enabled,
                    ]);
                }
                foreach (['متصفح آخر — جلسة عرض منتهية', 'هاتف آخر — جلسة عرض منتهية'] as $name) {
                    $user->tokens()->firstOrCreate(['name' => $name], [
                        'token' => hash('sha256', Str::random(64)), 'abilities' => [],
                        'last_used_at' => now()->subDays(2), 'expires_at' => now()->subDay(),
                    ]);
                }
            });
        } finally {
            app()->instance(PatientNotificationPublisher::class, $publisher);
        }

        $this->command?->info('Patient account demo data is ready. Existing credentials, phone verification and user edits were preserved.');
    }

    private function profile(Patient $patient): void
    {
        $patient->fill([
            'birth_date' => $patient->birth_date ?? '1993-04-12',
            'gender' => $patient->gender ?: 'male',
            'address' => $patient->address ?: 'نابلس، رفيديا — عنوان تجريبي',
            'personal_information' => array_replace([
                'governorate' => 'نابلس', 'town' => 'رفيديا', 'marital_status' => 'متزوج', 'alternative_phone' => '+970599000002',
            ], array_filter($patient->personal_information ?? [], fn (mixed $value): bool => filled($value))),
            'health_information' => array_replace([
                'blood_group' => 'A+', 'allergies' => 'حساسية موسمية — مثال تجريبي للعرض',
                'medications' => 'مثال لبيانات الأدوية الشخصية، للعرض فقط وليس وصفة علاجية.',
                'family_history' => 'مثال تجريبي لتاريخ عائلي مسجل بواسطة المريض.',
                'emergency_contact' => 'سامر سالم — +970599000003 (بيانات تجريبية)',
            ], array_filter($patient->health_information ?? [], fn (mixed $value): bool => filled($value))),
        ])->save();
    }

    private function family(User $user, Patient $owner): Patient
    {
        $child = $this->familyPatient(801, 'ليان سالم — تجريبي', 6);
        $pending = $this->familyPatient(802, 'عمر سالم — تجريبي', 10);
        $revoked = $this->familyPatient(803, 'ريم سالم — تجريبي', 8);
        foreach ([[$child, 'approved', 'ابنة'], [$pending, 'pending', 'ابن'], [$revoked, 'revoked', 'ابنة']] as [$patient, $status, $relationship]) {
            PatientDelegation::query()->firstOrCreate(['patient_id' => $patient->id, 'user_id' => $user->id], [
                'kind' => 'guardian', 'status' => $status, 'relationship' => $relationship,
                'expires_at' => $status === 'pending' ? null : now()->addDays(30),
                'review_reason' => 'بيانات عرض تجريبية وليست عملية توثيق حقيقية.',
            ]);
        }

        if ($owner->phone_verified_at && ! $child->phone_verified_at && $child->delegations()->where('user_id', $user->id)->where('status', 'approved')->where('expires_at', '>', now())->exists()) {
            $child->update(['phone_verified_at' => $owner->phone_verified_at]);
        }

        $requester = User::query()->firstOrCreate(['email' => 'patient.relative.demo@thera.test'], [
            'name' => 'ليلى سالم — مقدمة طلب تجريبية', 'password' => Str::random(64),
        ]);
        Patient::query()->firstOrCreate(['user_id' => $requester->id], [
            'name' => $requester->name, 'phone' => '+970599000020', 'birth_date' => '1990-02-18', 'is_active' => true,
        ]);
        PatientDelegation::query()->firstOrCreate(['patient_id' => $owner->id, 'user_id' => $requester->id], [
            'kind' => 'adult', 'status' => 'pending', 'relationship' => 'أخت — طلب تجريبي وارد',
        ]);

        return $child;
    }

    private function familyPatient(int $index, string $name, int $age): Patient
    {
        $publicId = '01K'.str_pad((string) $index, 23, '0', STR_PAD_LEFT);
        $patient = Patient::query()->where('public_id', $publicId)->first();
        if ($patient) {
            if ($patient->user_id !== null || $patient->name !== $name) {
                throw new RuntimeException('The demo family identifier belongs to another record.');
            }

            return $patient;
        }
        $patient = new Patient([
            'name' => $name, 'phone' => '+970599000010', 'birth_date' => now()->subYears($age)->toDateString(),
            'is_active' => true, 'booking_enabled' => $index === 801, 'gender' => $index === 802 ? 'male' : 'female',
            'health_information' => ['blood_group' => 'O+', 'allergies' => 'مثال تجريبي — لا توجد معلومات مؤكدة طبيًا.'],
        ]);
        $patient->public_id = $publicId;
        $patient->save();

        return $patient;
    }

    private function appointment(DoctorService $service, Patient $patient, int $index, string $status, int $offset): DoctorAppointment
    {
        $key = '82d417a0-2026-4260-8260-'.str_pad((string) $index, 12, '0', STR_PAD_LEFT);
        $existing = DoctorAppointment::query()->where('doctor_id', $service->doctorFacility->doctor_id)->where('request_key', $key)->first();
        if ($existing) {
            if ($existing->patient?->patient_id !== $patient->id || ! $existing->is_test) {
                throw new RuntimeException('The demo appointment identifier belongs to another record.');
            }

            return $existing;
        }
        $start = $offset > 0 ? $this->availableStart($service, $offset) : CarbonImmutable::today(config('thera.schedule_timezone'))->addDays($offset)->setTime(10, 0)->utc();
        $file = DoctorPatient::query()->firstOrCreate(['doctor_id' => $service->doctorFacility->doctor_id, 'patient_id' => $patient->id], ['name' => $patient->name, 'phone' => $patient->phone]);
        $appointment = new DoctorAppointment([
            'doctor_id' => $file->doctor_id, 'doctor_patient_id' => $file->id, 'doctor_facility_id' => $service->doctor_facility_id,
            'doctor_service_id' => $service->id, 'patient_name' => $patient->name, 'patient_phone' => $patient->phone,
            'service_name' => $service->name, 'price_minor' => $service->price_minor, 'currency' => $service->currency,
            'duration_minutes' => $service->duration_minutes, 'starts_at' => $start, 'ends_at' => $start->addMinutes($service->duration_minutes),
            'status' => $status === 'completed' ? 'confirmed' : $status, 'source' => DoctorAppointment::SOURCE_PATIENT_APP,
            'arrived_at' => $status === 'completed' ? $start->subMinutes(10) : null,
            'notes' => 'patient-account-demo: بيانات تجريبية لعرض تطبيق المريض، دون تحصيل مالي حقيقي.',
            'revision' => 1, 'request_key' => $key, 'request_fingerprint' => hash('sha256', 'patient-account-demo:'.$index),
        ]);
        $appointment->is_test = true;
        $appointment->payment_policy_snapshot = ['type' => 'full', 'deposit_percent' => 100, 'collection_before_visit' => true];
        $appointment->test_paid_minor = in_array($status, ['confirmed', 'completed'], true) ? $service->price_minor : 0;
        $appointment->hold_expires_at = $status === 'pending_payment' ? now()->addMinutes(30) : null;
        $appointment->save();
        $appointment->events()->createQuietly(['doctor_id' => $file->doctor_id, 'action' => 'created', 'after' => $appointment->auditSnapshot() + ['fixture' => 'patient-account-demo']]);
        if ($status === 'completed') {
            $visit = DoctorVisit::query()->create([
                'doctor_appointment_id' => $appointment->id, 'doctor_id' => $file->doctor_id, 'doctor_facility_id' => $service->doctor_facility_id,
                'status' => 'completed', 'started_at' => $start, 'closed_at' => $start->addMinutes($service->duration_minutes),
                'content' => ['assessment' => 'ملخص زيارة تجريبية لعرض التصميم، لا يمثل تشخيصًا طبيًا.', 'notes' => 'بيانات مصطنعة للاختبار فقط.'], 'revision' => 1,
            ]);
            $visit->revisions()->create(['doctor_id' => $file->doctor_id, 'action' => 'closed', 'revision' => 1, 'snapshot' => ['fixture' => 'patient-account-demo', 'content' => $visit->content]]);
            $appointment->update(['status' => 'completed']);
        }

        return $appointment;
    }

    private function availableStart(DoctorService $service, int $offset): CarbonImmutable
    {
        $schedule = $service->doctorFacility->schedule;
        for ($day = $offset; $day < $offset + 21; $day++) {
            $date = CarbonImmutable::today(config('thera.schedule_timezone'))->addDays($day);
            $slots = $schedule?->preview($date, $service)['slots'] ?? [];
            if ($slots !== []) {
                return CarbonImmutable::parse($date->toDateString().' '.$slots[0], config('thera.schedule_timezone'))->utc();
            }
        }

        throw new RuntimeException('No available demo slot was found. No existing schedules were changed.');
    }

    private function document(DoctorAppointment $appointment): DoctorPrescription
    {
        $visit = $appointment->visit()->firstOrFail();

        return DoctorPrescription::query()->firstOrCreate(['doctor_visit_id' => $visit->id, 'doctor_id' => $appointment->doctor_id], [
            'status' => 'approved', 'approved_at' => $visit->closed_at, 'document_version' => 1, 'revision' => 1,
            'content' => ['instructions' => 'مستند تجريبي لعرض الوصفة في السجل. لا يُستخدم للعلاج أو صرف الأدوية.'],
            'issued_snapshot' => [
                'patient_name' => $appointment->patient_name, 'doctor_name' => $appointment->doctor->name,
                'facility_name' => $appointment->doctorFacility->facility->name, 'fixture' => 'patient-account-demo',
                'content' => ['instructions' => 'مستند تجريبي للعرض فقط، دون أدوية أو جرعات علاجية.'],
            ],
        ]);
    }
}
