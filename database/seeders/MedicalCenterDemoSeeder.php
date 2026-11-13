<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use App\Models\DoctorPatient;
use App\Models\DoctorPayment;
use App\Models\DoctorQueueEntry;
use App\Models\DoctorSchedule;
use App\Models\DoctorScheduleException;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityService;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MedicalCenterDemoSeeder extends Seeder
{
    private const DOCTOR_EMAIL = 'doctor@thera.test';

    private const CENTER_EMAIL = 'center@thera.test';

    private const TIMEZONE = 'Asia/Hebron';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Medical-center demo data can only be seeded locally or while testing.');
        }

        DB::transaction(function (): void {
            $doctor = Doctor::query()->where('email', self::DOCTOR_EMAIL)->firstOrFail();
            $owner = FacilityUser::query()->where('email', self::CENTER_EMAIL)->with('facility')->firstOrFail();
            $facility = $owner->facility;

            if (! $facility instanceof Facility) {
                throw new RuntimeException('The medical-center account is not linked to a facility.');
            }

            $facility->update([
                'bookings_enabled' => true,
                'is_active' => true,
                'verification_status' => 'verified',
                'profile_completed_at' => $facility->profile_completed_at ?? now(),
            ]);

            $membership = DoctorFacility::query()->updateOrCreate(
                ['doctor_id' => $doctor->id, 'facility_id' => $facility->id],
                [
                    'specialty_id' => $this->familyMedicineSpecialtyId($facility),
                    'role' => 'طبيب معالج',
                    'membership_status' => DoctorFacility::STATUS_ACTIVE,
                    'rejection_reason' => null,
                    'is_public' => true,
                ],
            );

            $services = $this->doctorServices($membership, $facility);
            $schedule = $this->schedule($membership, $services);
            $staff = $this->staff($facility, $owner);
            $this->authorizeReceptionist($membership, $staff['receptionist'], $owner);
            $patients = $this->patients($doctor);
            $createdAppointments = $this->appointments($doctor, $membership, $services, $patients, $staff['receptionist']);
            $createdAppointments += $this->todayReceptionAppointments(
                $doctor,
                $membership,
                $schedule,
                $services,
                $patients,
                $staff['receptionist'],
            );

            $this->command?->info(sprintf(
                'Medical-center demo ready: %d linked appointments, %d patients, %d active services. No messages were sent.',
                $createdAppointments,
                count($patients),
                count($services),
            ));
        });
    }

    private function familyMedicineSpecialtyId(Facility $facility): int
    {
        $specialtyId = $facility->specialtyAssignments()
            ->whereHas('specialty', fn ($query) => $query->where('name_ar', 'طب الأسرة'))
            ->value('specialty_id');

        if (! $specialtyId) {
            throw new RuntimeException('The center must have the family-medicine specialty before demo appointments are seeded.');
        }

        return (int) $specialtyId;
    }

    /** @return list<DoctorService> */
    private function doctorServices(DoctorFacility $membership, Facility $facility): array
    {
        $serviceDefinitions = [
            ['name' => 'استشارة طب الأسرة', 'price_minor' => 15000, 'duration_minutes' => 30, 'description' => 'تقييم شامل للحالة ووضع خطة علاج ومتابعة واضحة.'],
            ['name' => 'متابعة طب الأسرة', 'price_minor' => 10000, 'duration_minutes' => 20, 'description' => 'متابعة الاستجابة للعلاج ومراجعة النتائج والأدوية.'],
            ['name' => 'فحص طبي عام', 'price_minor' => 12000, 'duration_minutes' => 30, 'description' => 'فحص عام وقراءة المؤشرات الحيوية والتاريخ الصحي.'],
        ];

        return collect($serviceDefinitions)->map(function (array $definition) use ($membership, $facility): DoctorService {
            $facilityService = FacilityService::query()
                ->where('facility_id', $facility->id)
                ->where('name', $definition['name'])
                ->firstOrFail();

            return DoctorService::query()->updateOrCreate(
                ['doctor_facility_id' => $membership->id, 'facility_service_id' => $facilityService->id],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'price_minor' => $definition['price_minor'],
                    'currency' => 'JOD',
                    'duration_minutes' => $definition['duration_minutes'],
                    'instructions' => 'يرجى الحضور قبل الموعد بعشر دقائق وإحضار التقارير والأدوية الحالية.',
                    'is_active' => true,
                ],
            );
        })->values()->all();
    }

    /** @param list<DoctorService> $services */
    private function schedule(DoctorFacility $membership, array $services): DoctorSchedule
    {
        $periods = collect([1, 3, 6])->map(fn (int $weekday): array => [
            'weekday' => $weekday,
            'start' => '17:30',
            'end' => '20:30',
            'breaks' => [['start' => '19:00', 'end' => '19:30']],
            'service_ids' => collect($services)->pluck('id')->all(),
        ])->all();

        $schedule = DoctorSchedule::query()->firstOrNew(['doctor_facility_id' => $membership->id]);
        $changed = $schedule->periods !== $periods
            || $schedule->daily_capacity !== 8
            || ! $schedule->is_active;

        $schedule->fill([
            'periods' => $periods,
            'daily_capacity' => 8,
            'is_active' => true,
            'revision' => $schedule->exists && $changed ? $schedule->revision + 1 : ($schedule->revision ?: 1),
        ])->save();

        return $schedule;
    }

    /** @return array{receptionist: FacilityUser, manager: FacilityUser, finance: FacilityUser} */
    private function staff(Facility $facility, FacilityUser $owner): array
    {
        $definitions = [
            'receptionist' => ['name' => 'سارة محمود', 'email' => 'reception@thera.test', 'phone' => '+970599000011', 'role' => 'receptionist'],
            'manager' => ['name' => 'لينا خالد', 'email' => 'manager@thera.test', 'phone' => '+970599000012', 'role' => 'manager'],
            'finance' => ['name' => 'رامي يوسف', 'email' => 'finance@thera.test', 'phone' => '+970599000013', 'role' => 'finance'],
        ];

        return collect($definitions)->mapWithKeys(function (array $definition, string $key) use ($facility, $owner): array {
            $staffMember = FacilityUser::query()->firstOrCreate(
                ['email' => $definition['email']],
                [
                    'facility_id' => $facility->id,
                    'name' => $definition['name'],
                    'phone' => $definition['phone'],
                    'password' => 'password',
                    'role' => $definition['role'],
                    'status' => FacilityUser::STATUS_ACTIVE,
                    'terms_accepted_at' => now(),
                ],
            );

            if ($staffMember->facility_id !== $facility->id) {
                throw new RuntimeException("The demo staff account {$definition['email']} belongs to another facility.");
            }

            if ($staffMember->wasRecentlyCreated) {
                $staffMember->accountEvents()->create([
                    'actor_facility_user_id' => $owner->id,
                    'event_type' => 'created',
                    'after_role' => $staffMember->role,
                    'after_status' => $staffMember->status,
                    'created_at' => now(),
                ]);
            }

            return [$key => $staffMember];
        })->all();
    }

    private function authorizeReceptionist(DoctorFacility $membership, FacilityUser $receptionist, FacilityUser $owner): void
    {
        $permissions = array_keys(DoctorFacilityStaffAuthorization::PERMISSIONS);
        $authorization = DoctorFacilityStaffAuthorization::query()->firstOrNew([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $receptionist->id,
        ]);
        $beforePermissions = $authorization->permissions ?? [];
        $beforeActive = $authorization->exists ? $authorization->is_active : null;
        $changed = ! $authorization->exists
            || $beforePermissions !== $permissions
            || ! $authorization->is_active;

        $authorization->fill([
            'granted_by_id' => $owner->id,
            'permissions' => $permissions,
            'is_active' => true,
        ])->save();

        if ($changed) {
            DoctorFacilityStaffAuthorizationEvent::query()->create([
                'doctor_facility_staff_authorization_id' => $authorization->id,
                'actor_facility_user_id' => $owner->id,
                'event_type' => $beforeActive === null
                    ? DoctorFacilityStaffAuthorizationEvent::TYPE_GRANTED
                    : DoctorFacilityStaffAuthorizationEvent::TYPE_UPDATED,
                'before_permissions' => $beforePermissions,
                'after_permissions' => $permissions,
                'before_active' => $beforeActive,
                'after_active' => true,
                'created_at' => now(),
            ]);
        }
    }

    /** @return list<DoctorPatient> */
    private function patients(Doctor $doctor): array
    {
        $patients = [
            ['name' => 'أحمد منصور', 'phone' => '+970599110101'],
            ['name' => 'سلمى ناصر', 'phone' => '+970599110102'],
            ['name' => 'محمد درويش', 'phone' => '+970599110103'],
            ['name' => 'ريم الحسن', 'phone' => '+970599110104'],
            ['name' => 'يوسف عوض', 'phone' => '+970599110105'],
            ['name' => 'ليان خليل', 'phone' => '+970599110106'],
            ['name' => 'عمر عبد الله', 'phone' => '+970599110107'],
            ['name' => 'نور شاهين', 'phone' => '+970599110108'],
            ['name' => 'محمود صبري', 'phone' => '+970599110109'],
            ['name' => 'هبة عيسى', 'phone' => '+970599110110'],
        ];

        return collect($patients)->map(function (array $data) use ($doctor): DoctorPatient {
            $patient = DoctorPatient::query()->firstOrCreate(
                ['doctor_id' => $doctor->id, 'phone' => $data['phone']],
                ['name' => $data['name']],
            );

            if ($patient->wasRecentlyCreated) {
                $patient->events()->create([
                    'doctor_id' => $doctor->id,
                    'action' => 'created',
                    'request_key' => $this->deterministicUuid("patient:{$patient->phone}"),
                    'snapshot' => ['name' => $patient->name, 'phone' => $patient->phone, 'source' => 'facility'],
                ]);
            }

            return $patient;
        })->values()->all();
    }

    /**
     * @param  list<DoctorService>  $services
     * @param  list<DoctorPatient>  $patients
     */
    private function appointments(
        Doctor $doctor,
        DoctorFacility $membership,
        array $services,
        array $patients,
        FacilityUser $receptionist,
    ): int {
        $today = CarbonImmutable::today(self::TIMEZONE);
        $dates = collect(range(-16, 35))
            ->map(fn (int $offset): CarbonImmutable => $today->addDays($offset))
            ->filter(fn (CarbonImmutable $date): bool => in_array($date->dayOfWeek, [1, 3, 6], true))
            ->values();
        $slots = ['17:30', '18:00', '18:30', '19:30'];
        $count = 0;

        foreach ($dates as $dateIndex => $date) {
            $slotsForDate = $date->isBefore($today) ? array_slice($slots, 0, 2) : $slots;

            foreach ($slotsForDate as $slotIndex => $time) {
                $service = $services[($dateIndex + $slotIndex) % count($services)];
                $patient = $patients[(($dateIndex * 3) + $slotIndex) % count($patients)];
                $start = CarbonImmutable::parse("{$date->toDateString()} {$time}", self::TIMEZONE)->utc();
                $end = $start->addMinutes($service->duration_minutes);
                $status = $this->appointmentStatus($date, $today, $dateIndex, $slotIndex);
                $requestKey = $this->deterministicUuid("appointment:{$membership->id}:{$start->toIso8601String()}:{$slotIndex}");
                $appointment = DoctorAppointment::query()->firstOrNew([
                    'doctor_id' => $doctor->id,
                    'request_key' => $requestKey,
                ]);

                if ($this->hasAppointmentConflict($doctor, $start, $end, $status, $appointment->exists ? $appointment->id : null)) {
                    continue;
                }

                $appointment->fill([
                    'doctor_patient_id' => $patient->id,
                    'doctor_facility_id' => $membership->id,
                    'doctor_service_id' => $service->id,
                    'patient_name' => $patient->name,
                    'patient_phone' => $patient->phone,
                    'service_name' => $service->name,
                    'price_minor' => $service->price_minor,
                    'currency' => $service->currency,
                    'duration_minutes' => $service->duration_minutes,
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'status' => $status,
                    'source' => 'facility',
                    'arrived_at' => null,
                    'notes' => $slotIndex % 2 === 0 ? 'حجز تجريبي من استقبال مركز ثيرا الطبي.' : 'يرجى إحضار نتائج الفحوصات والأدوية الحالية.',
                    'revision' => $appointment->revision ?: 1,
                    'request_fingerprint' => hash('sha256', $requestKey),
                ]);
                $wasNew = ! $appointment->exists;
                $appointment->save();

                if ($wasNew) {
                    $appointment->events()->create([
                        'doctor_id' => $doctor->id,
                        'actor_facility_user_id' => $receptionist->id,
                        'action' => 'created',
                        'after' => $appointment->auditSnapshot(),
                    ]);
                    $patient->events()->create([
                        'doctor_id' => $doctor->id,
                        'doctor_appointment_id' => $appointment->id,
                        'action' => 'appointment_linked',
                        'snapshot' => ['appointment_id' => $appointment->id, 'facility_id' => $membership->facility_id],
                    ]);
                    $this->appointmentStateEvent($appointment, $doctor, $receptionist);
                }

                if ($date->isAfter($today) && $dateIndex % 4 === 0 && $slotIndex === 0 && $status === 'confirmed') {
                    $this->rescheduledEvent($appointment, $doctor, $receptionist);
                }

                $count++;
            }
        }

        return $count;
    }

    private function appointmentStatus(
        CarbonImmutable $date,
        CarbonImmutable $today,
        int $dateIndex,
        int $slotIndex,
    ): string {
        if ($date->isBefore($today)) {
            return ($dateIndex + $slotIndex) % 3 === 0 ? 'cancelled' : 'no_show';
        }

        return $dateIndex % 5 === 0 && $slotIndex === 3 ? 'cancelled' : 'confirmed';
    }

    /**
     * Seed a coherent same-day reception queue without overlapping the doctor's
     * other appointments. The operational states deliberately cover the main
     * check-in flow: not arrived, waiting for collection, ready, and called.
     *
     * @param  list<DoctorService>  $services
     * @param  list<DoctorPatient>  $patients
     */
    private function todayReceptionAppointments(
        Doctor $doctor,
        DoctorFacility $membership,
        DoctorSchedule $schedule,
        array $services,
        array $patients,
        FacilityUser $receptionist,
    ): int {
        $today = CarbonImmutable::today(self::TIMEZONE);
        $slots = [
            ['time' => '13:00', 'patient' => 0, 'service' => 0, 'state' => 'waiting_payment'],
            ['time' => '13:30', 'patient' => 1, 'service' => 1, 'state' => 'ready'],
            ['time' => '14:00', 'patient' => 2, 'service' => 2, 'state' => 'called'],
            ['time' => '14:30', 'patient' => 3, 'service' => 0, 'state' => 'not_arrived'],
        ];

        DoctorScheduleException::query()->updateOrCreate(
            ['doctor_schedule_id' => $schedule->id, 'date' => $today->toDateString()],
            [
                'type' => DoctorScheduleException::TYPE_SPECIAL,
                'periods' => [[
                    'start' => '13:00',
                    'end' => '15:00',
                    'breaks' => [],
                    'service_ids' => collect($services)->pluck('id')->all(),
                ]],
                'note' => 'ساعات تشغيل خاصة لبيانات تجربة الاستقبال وقائمة الانتظار.',
            ],
        );

        $count = 0;
        foreach ($slots as $slotIndex => $definition) {
            $service = $services[$definition['service']];
            $patient = $patients[$definition['patient']];
            $start = CarbonImmutable::parse("{$today->toDateString()} {$definition['time']}", self::TIMEZONE)->utc();
            $end = $start->addMinutes($service->duration_minutes);
            $requestKey = $this->deterministicUuid("reception:{$membership->id}:{$start->toIso8601String()}");
            $appointment = DoctorAppointment::query()->firstOrNew([
                'doctor_id' => $doctor->id,
                'request_key' => $requestKey,
            ]);

            if ($this->hasAppointmentConflict($doctor, $start, $end, 'confirmed', $appointment->exists ? $appointment->id : null)) {
                continue;
            }

            $wasNew = ! $appointment->exists;
            $arrival = $definition['state'] === 'not_arrived' ? null : $start->subMinutes(10);
            $appointment->fill([
                'doctor_patient_id' => $patient->id,
                'doctor_facility_id' => $membership->id,
                'doctor_service_id' => $service->id,
                'patient_name' => $patient->name,
                'patient_phone' => $patient->phone,
                'service_name' => $service->name,
                'price_minor' => $service->price_minor,
                'currency' => $service->currency,
                'duration_minutes' => $service->duration_minutes,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => 'confirmed',
                'source' => 'facility',
                'arrived_at' => $arrival,
                'notes' => 'بيانات تجربة تشغيلية مترابطة بين لوحة المركز ولوحة الطبيب.',
                'revision' => max(1, $appointment->revision ?: 1),
                'request_fingerprint' => hash('sha256', $requestKey),
            ])->save();

            if ($wasNew) {
                $appointment->events()->create([
                    'doctor_id' => $doctor->id,
                    'actor_facility_user_id' => $receptionist->id,
                    'action' => 'created',
                    'after' => $appointment->auditSnapshot(),
                ]);
            }

            if ($arrival) {
                $appointment->events()->firstOrCreate(
                    ['action' => 'arrived'],
                    [
                        'doctor_id' => $doctor->id,
                        'actor_facility_user_id' => $receptionist->id,
                        'after' => $appointment->auditSnapshot(),
                    ],
                );
            }

            if (in_array($definition['state'], ['ready', 'called'], true)) {
                $paymentRequestKey = $this->deterministicUuid("reception-payment:{$appointment->id}");
                DoctorPayment::query()->firstOrCreate(
                    ['doctor_id' => $doctor->id, 'request_key' => $paymentRequestKey],
                    [
                        'doctor_appointment_id' => $appointment->id,
                        'kind' => 'payment',
                        'amount_minor' => $appointment->price_minor,
                        'currency' => $appointment->currency,
                        'method' => 'cash',
                        'reference' => 'DEMO-'.str_pad((string) $appointment->id, 6, '0', STR_PAD_LEFT),
                        'request_fingerprint' => hash('sha256', $paymentRequestKey),
                        'receipt_snapshot' => [
                            'patient_name' => $appointment->patient_name,
                            'service_name' => $appointment->service_name,
                            'facility_name' => $membership->facility->name,
                            'price_minor' => $appointment->price_minor,
                            'currency' => $appointment->currency,
                        ],
                    ],
                );
            }

            if ($definition['state'] === 'called') {
                $entry = DoctorQueueEntry::query()->firstOrCreate(
                    ['doctor_appointment_id' => $appointment->id],
                    ['doctor_id' => $doctor->id, 'called_at' => $start->addMinutes(3)],
                );
                $appointment->events()->firstOrCreate(
                    ['action' => 'patient_called'],
                    [
                        'doctor_id' => $doctor->id,
                        'actor_facility_user_id' => $receptionist->id,
                        'after' => [
                            'queue_entry_id' => $entry->id,
                            'called_at' => $entry->called_at->toIso8601String(),
                            'revision' => $appointment->revision,
                        ],
                    ],
                );
            }

            $count++;
        }

        return $count;
    }

    private function hasAppointmentConflict(
        Doctor $doctor,
        CarbonImmutable $start,
        CarbonImmutable $end,
        string $status,
        ?int $ignoredAppointmentId,
    ): bool {
        if ($status === 'cancelled') {
            return false;
        }

        return DoctorAppointment::query()
            ->where('doctor_id', $doctor->id)
            ->where('status', '!=', 'cancelled')
            ->when($ignoredAppointmentId, fn ($query) => $query->whereKeyNot($ignoredAppointmentId))
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->exists();
    }

    private function appointmentStateEvent(
        DoctorAppointment $appointment,
        Doctor $doctor,
        FacilityUser $receptionist,
    ): void {
        if ($appointment->status === 'confirmed') {
            return;
        }

        $action = $appointment->status === 'cancelled' ? 'cancelled' : 'no_show';
        $reason = $appointment->status === 'cancelled'
            ? 'اعتذر المريض عن الموعد قبل موعده.'
            : 'لم يحضر المريض بعد انتهاء وقت الموعد.';

        $appointment->events()->create([
            'doctor_id' => $doctor->id,
            'actor_facility_user_id' => $receptionist->id,
            'action' => $action,
            'reason' => $reason,
            'after' => $appointment->auditSnapshot(),
        ]);
    }

    private function rescheduledEvent(
        DoctorAppointment $appointment,
        Doctor $doctor,
        FacilityUser $receptionist,
    ): void {
        $before = $appointment->auditSnapshot();
        $before['starts_at'] = $appointment->starts_at->subDays(2);
        $before['ends_at'] = $appointment->ends_at->subDays(2);

        $appointment->events()->firstOrCreate(
            [
                'action' => 'rescheduled',
                'reason' => 'تم تغيير الموعد بطلب المريض.',
            ],
            [
                'doctor_id' => $doctor->id,
                'actor_facility_user_id' => $receptionist->id,
                'before' => $before,
                'after' => $appointment->auditSnapshot(),
            ],
        );
    }

    private function deterministicUuid(string $value): string
    {
        $hash = hash('sha256', "thera-medical-center-demo:{$value}");

        return sprintf(
            '%s-%s-5%s-a%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }
}
