<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Appointments\SaveFacilityAppointmentRequest;
use App\Http\Requests\Facility\Appointments\UpdateFacilityAppointmentStatusRequest;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorPatient;
use App\Models\DoctorService;
use App\Models\FacilityUser;
use App\Models\Patient;
use App\Models\PatientDirectoryEvent;
use App\Notifications\FacilityAppointmentChanged;
use App\Services\PatientAccountRegistrationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacilityAppointmentController extends Controller
{
    public function __construct(private PatientAccountRegistrationService $patientRegistration) {}

    public function index(Request $request): Response
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'doctor_facility_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in([...array_keys(DoctorAppointment::STATUSES), 'rescheduled'])],
            'arrival' => ['nullable', Rule::in(['arrived', 'not_arrived'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $day = CarbonImmutable::parse($filters['date'] ?? $today->toDateString(), config('thera.schedule_timezone'));
        $visibleMemberships = $this->accessibleMemberships($facilityUser, 'view_appointments');
        $visibleMembershipIds = $visibleMemberships->modelKeys();
        $visibleAppointments = DoctorAppointment::query()->whereIn('doctor_facility_id', $visibleMembershipIds);
        $now = CarbonImmutable::now('UTC');
        $summary = [
            'total' => (clone $visibleAppointments)->count(),
            'reschedulable' => (clone $visibleAppointments)->where('status', 'confirmed')->whereNull('arrived_at')->where('starts_at', '>', $now)->count(),
            'rescheduled' => (clone $visibleAppointments)->whereHas('events', fn (Builder $query): Builder => $query->where('action', 'rescheduled'))->count(),
            'arrived_or_completed' => (clone $visibleAppointments)->where(fn (Builder $query): Builder => $query->whereNotNull('arrived_at')->orWhere('status', 'completed'))->count(),
            'today' => (clone $visibleAppointments)->where('starts_at', '>=', $today->startOfDay()->utc())->where('starts_at', '<', $today->addDay()->startOfDay()->utc())->count(),
        ];
        $appointments = $visibleAppointments
            ->when(isset($filters['date']), fn (Builder $query): Builder => $query
                ->where('starts_at', '>=', $day->startOfDay()->utc())
                ->where('starts_at', '<', $day->addDay()->startOfDay()->utc()))
            ->with([
                'doctor:id,name',
                'doctorFacility:id,facility_id,doctor_id',
                'doctorService:id,name',
                'queueEntry:id,doctor_appointment_id,called_at',
                'visit:id,doctor_appointment_id,closed_at',
            ])
            ->withExists(['events as was_rescheduled' => fn (Builder $query): Builder => $query->where('action', 'rescheduled')])
            ->withSum('payments as paid_minor', 'amount_minor')
            ->when(isset($filters['doctor_facility_id']), fn (Builder $query): Builder => $query->where('doctor_facility_id', $filters['doctor_facility_id']))
            ->when(isset($filters['status']), fn (Builder $query): Builder => $filters['status'] === 'rescheduled'
                ? $query->whereHas('events', fn (Builder $eventQuery): Builder => $eventQuery->where('action', 'rescheduled'))
                : $query->where('status', $filters['status']))
            ->when(isset($filters['arrival']), fn (Builder $query): Builder => $filters['arrival'] === 'arrived' ? $query->whereNotNull('arrived_at') : $query->whereNull('arrived_at'))
            ->when(isset($filters['search']), function (Builder $query) use ($filters): Builder {
                $search = trim($filters['search']);
                $appointmentId = ltrim($search, '#');

                return $query->where(function (Builder $searchQuery) use ($search, $appointmentId): void {
                    $searchQuery
                        ->where('patient_name', 'like', '%'.$search.'%')
                        ->orWhere('patient_phone', 'like', '%'.$search.'%')
                        ->orWhere('service_name', 'like', '%'.$search.'%')
                        ->when(ctype_digit($appointmentId), fn (Builder $idQuery): Builder => $idQuery->orWhereKey((int) $appointmentId));
                });
            })
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate(20)
            ->appends($request->query());
        $createMemberships = $this->accessibleMemberships($facilityUser, 'create_appointments')
            ->where('membership_status', DoctorFacility::STATUS_ACTIVE);
        $updateMemberships = $this->accessibleMemberships($facilityUser, 'update_appointments')
            ->where('membership_status', DoctorFacility::STATUS_ACTIVE);
        $bookableServices = $this->bookableServices($createMemberships->modelKeys());
        $editableServices = $this->bookableServices($updateMemberships->modelKeys());
        $permissions = $this->permissionMap($facilityUser, $visibleMemberships);

        return response()->view('facility.appointments.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
            'appointments' => $appointments,
            'memberships' => $visibleMemberships,
            'bookableServices' => $bookableServices,
            'editableServices' => $editableServices,
            'permissions' => $permissions,
            'summary' => $summary,
            'filters' => $filters,
            'day' => $day,
            'today' => $today->toDateString(),
            'maxDate' => $today->addYear()->toDateString(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function availability(Request $request): JsonResponse
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        $today = CarbonImmutable::today(config('thera.schedule_timezone'));
        $data = $request->validate([
            'doctor_service_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addYear()->toDateString()],
            'appointment' => ['nullable', 'integer', 'min:1'],
        ]);
        $appointment = null;
        $permission = 'create_appointments';

        if (isset($data['appointment'])) {
            $appointment = DoctorAppointment::query()->with('doctorFacility')->findOrFail($data['appointment']);
            $this->ensureAppointmentAccess($facilityUser, $appointment, 'update_appointments');
            $permission = 'update_appointments';
        }

        $service = $this->accessibleService($facilityUser, (int) $data['doctor_service_id'], $permission);
        if ($appointment?->doctor_service_id === $service->id) {
            $service->duration_minutes = $appointment->duration_minutes;
        }
        $preview = $service->doctorFacility->schedule?->preview(
            CarbonImmutable::parse($data['date'], config('thera.schedule_timezone')),
            $service,
            $appointment?->id,
        ) ?? ['status' => __('facility.appointments.row.unavailable'), 'slots' => [], 'capacity' => 0, 'note' => __('facility.appointments.backend.no_schedule')];

        return response()->json($this->localizedAvailabilityPreview($preview))->header('Cache-Control', 'private, no-store');
    }

    public function patientLookup(Request $request): JsonResponse
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        $data = $request->validate([
            'doctor_service_id' => ['required', 'integer', 'min:1'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/'],
        ]);
        $service = $this->accessibleService($facilityUser, (int) $data['doctor_service_id'], 'create_appointments');
        $patient = DoctorPatient::query()
            ->where('doctor_id', $service->doctorFacility->doctor_id)
            ->where('phone', $data['phone'])
            ->first(['id', 'name', 'phone']);

        return response()->json([
            'exists' => $patient !== null,
            'name' => $patient?->name,
            'requires_email' => $patient === null,
            'message' => $patient
                ? __('facility.appointments.backend.lookup_found')
                : __('facility.appointments.backend.lookup_new'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function theraPatients(Request $request): JsonResponse
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        $data = $request->validate([
            'doctor_service_id' => ['required', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $service = $this->accessibleService($facilityUser, (int) $data['doctor_service_id'], 'create_appointments');
        $search = Str::of($data['q'] ?? '')->replace(['%', '_'], '')->trim()->limit(100)->toString();
        $publicId = Str::of($search)->upper()->whenStartsWith('TH-', fn ($value) => $value->after('TH-'))->toString();
        $patients = Patient::query()
            ->where('is_active', true)
            ->whereNotNull('user_id')
            ->when($search !== '', function (Builder $query) use ($search, $publicId): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('public_id', 'like', $publicId.'%')
                    ->orWhereHas('user', fn (Builder $userQuery): Builder => $userQuery->where('email', 'like', '%'.$search.'%'));
            })
            ->with('user:id,email')
            ->select(['id', 'public_id', 'user_id', 'name', 'phone'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(20)
            ->get();

        foreach ($patients as $patient) {
            PatientDirectoryEvent::query()->create([
                'doctor_id' => $service->doctorFacility->doctor_id,
                'patient_id' => $patient->id,
                'action' => 'facility_booking_lookup',
            ]);
        }

        return response()->json([
            'results' => $patients->map(fn (Patient $patient): array => [
                'id' => $patient->public_id,
                'text' => $patient->name.' — '.$patient->phone.' — '.$patient->user->email.' · '.$patient->reference(),
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(SaveFacilityAppointmentRequest $request): JsonResponse|RedirectResponse
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        $appointment = DB::transaction(function () use ($request, $facilityUser): DoctorAppointment {
            $service = $this->accessibleService($facilityUser, $request->integer('doctor_service_id'), 'create_appointments');
            $doctor = $service->doctorFacility->doctor()->lockForUpdate()->firstOrFail();
            $fingerprint = hash('sha256', json_encode($request->safe()->except('request_key'), JSON_THROW_ON_ERROR));
            $existing = DoctorAppointment::query()
                ->whereBelongsTo($doctor)
                ->where('request_key', $request->validated('request_key'))
                ->first();

            if ($existing) {
                if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('facility.appointments.backend.request_key_reused')]);
                }

                return $existing;
            }

            $start = $this->availableStart($service, $request->validated('date'), $request->validated('time'));
            if ($request->validated('patient_mode') === 'thera') {
                $theraPatient = Patient::query()
                    ->where('public_id', $request->validated('thera_patient_id'))
                    ->where('is_active', true)
                    ->whereNotNull('user_id')
                    ->lockForUpdate()
                    ->first();
                if (! $theraPatient) {
                    throw ValidationException::withMessages([
                        'thera_patient_id' => __('facility.appointments.backend.patient_unavailable'),
                    ]);
                }
                $patient = DoctorPatient::query()->firstOrCreate(
                    ['doctor_id' => $doctor->id, 'patient_id' => $theraPatient->id],
                    ['name' => $theraPatient->name, 'phone' => $theraPatient->phone],
                );
            } else {
                $patient = DoctorPatient::query()
                    ->whereBelongsTo($doctor)
                    ->where('phone', $request->validated('patient_phone'))
                    ->lockForUpdate()
                    ->first();

                if ($patient && $patient->name !== $request->validated('patient_name')) {
                    throw ValidationException::withMessages([
                        'patient_phone' => __('facility.appointments.backend.phone_name_mismatch'),
                    ]);
                }

                if (! $patient) {
                    $email = $request->validated('patient_email');
                    if (! is_string($email) || $email === '') {
                        throw ValidationException::withMessages([
                            'patient_email' => __('facility.appointments.backend.email_required'),
                        ]);
                    }

                    $theraPatient = $this->patientRegistration->register(
                        doctor: $doctor,
                        name: $request->validated('patient_name'),
                        phone: $request->validated('patient_phone'),
                        email: $email,
                        rateLimitKey: 'facility-network-patient:'.$facilityUser->facility_id,
                        createdBy: __('facility.appointments.backend.created_by', ['facility' => $service->doctorFacility->facility->name]),
                    );
                    $patient = DoctorPatient::query()->create([
                        'doctor_id' => $doctor->id,
                        'patient_id' => $theraPatient->id,
                        'name' => $theraPatient->name,
                        'phone' => $theraPatient->phone,
                    ]);
                }
            }

            try {
                $appointment = DoctorAppointment::query()->create([
                    ...$request->safe()->only(['notes', 'request_key']),
                    'doctor_id' => $doctor->id,
                    'doctor_patient_id' => $patient->id,
                    'patient_name' => $patient->name,
                    'patient_phone' => $patient->phone,
                    ...$this->serviceSnapshot($service),
                    'starts_at' => $start,
                    'ends_at' => $start->addMinutes($service->duration_minutes),
                    'status' => 'confirmed',
                    'source' => DoctorAppointment::SOURCE_FACILITY,
                    'revision' => 1,
                    'request_fingerprint' => $fingerprint,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['time' => __('facility.appointments.backend.concurrent_booking')]);
            }

            $this->record($appointment, $facilityUser, 'created');
            $patient->events()->create([
                'doctor_id' => $doctor->id,
                'doctor_appointment_id' => $appointment->id,
                'action' => $patient->wasRecentlyCreated ? 'created_with_facility_booking' : 'facility_appointment_added',
                'snapshot' => ['appointment_id' => $appointment->id, 'facility_user_id' => $facilityUser->id],
            ]);
            if ($patient->patient_id) {
                PatientDirectoryEvent::query()->create([
                    'doctor_id' => $doctor->id,
                    'patient_id' => $patient->patient_id,
                    'doctor_appointment_id' => $appointment->id,
                    'action' => 'appointment_booked',
                ]);
            }

            return $appointment;
        });

        $this->notifyDoctor($appointment, $facilityUser, 'created');

        return $this->saved($request, $appointment, __('facility.appointments.backend.created'));
    }

    public function update(
        SaveFacilityAppointmentRequest $request,
        DoctorAppointment $doctorAppointment,
    ): JsonResponse|RedirectResponse {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        DB::transaction(function () use ($request, $doctorAppointment, $facilityUser): void {
            Doctor::query()->lockForUpdate()->findOrFail($doctorAppointment->doctor_id);
            $doctorAppointment->refresh();
            $this->ensureAppointmentAccess($facilityUser, $doctorAppointment, 'update_appointments');
            $this->editable($doctorAppointment, $request->integer('revision'));

            if ($doctorAppointment->starts_at->lessThanOrEqualTo(CarbonImmutable::now('UTC')) || $doctorAppointment->arrived_at) {
                throw ValidationException::withMessages(['revision' => __('facility.appointments.backend.reschedule_started')]);
            }

            $service = $this->accessibleService($facilityUser, $request->integer('doctor_service_id'), 'update_appointments');
            if ($service->doctorFacility->doctor_id !== $doctorAppointment->doctor_id) {
                throw ValidationException::withMessages([
                    'doctor_service_id' => __('facility.appointments.backend.same_doctor'),
                ]);
            }
            $sameService = $doctorAppointment->doctor_service_id === $service->id;

            if (! $sameService && $doctorAppointment->payments()->exists()) {
                throw ValidationException::withMessages(['doctor_service_id' => __('facility.appointments.backend.financial_restriction')]);
            }

            if ($sameService) {
                $service->duration_minutes = $doctorAppointment->duration_minutes;
            }

            $start = $this->availableStart($service, $request->validated('date'), $request->validated('time'), $doctorAppointment->id);
            $before = $doctorAppointment->auditSnapshot();
            $doctorAppointment->update([
                ...($sameService ? [] : $this->serviceSnapshot($service)),
                'starts_at' => $start,
                'ends_at' => $start->addMinutes($service->duration_minutes),
                'notes' => $request->validated('notes'),
                'revision' => $doctorAppointment->revision + 1,
            ]);
            $this->record($doctorAppointment, $facilityUser, 'rescheduled', $before, $request->validated('reason'));
        });

        $this->notifyDoctor($doctorAppointment, $facilityUser, 'rescheduled');

        return $this->saved($request, $doctorAppointment, __('facility.appointments.backend.rescheduled'));
    }

    public function status(
        UpdateFacilityAppointmentStatusRequest $request,
        DoctorAppointment $doctorAppointment,
    ): JsonResponse|RedirectResponse {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);
        $data = $request->validated();

        DB::transaction(function () use ($doctorAppointment, $facilityUser, $data): void {
            $doctorAppointment->refresh();
            $this->editable($doctorAppointment, (int) $data['revision']);
            $membership = $doctorAppointment->doctorFacility;

            if ($membership->membership_status !== DoctorFacility::STATUS_ACTIVE || ! $membership->facility->is_active) {
                throw ValidationException::withMessages(['action' => __('facility.appointments.backend.active_membership_required')]);
            }

            $now = CarbonImmutable::now('UTC');
            $action = $data['action'];
            if ($action === 'arrived' && ($doctorAppointment->arrived_at || ! $doctorAppointment->starts_at->setTimezone(config('thera.schedule_timezone'))->isSameDay($now->setTimezone(config('thera.schedule_timezone'))))) {
                throw ValidationException::withMessages(['action' => __('facility.appointments.backend.arrival_once')]);
            }
            if ($action === 'no_show' && ($doctorAppointment->ends_at->greaterThan($now) || $doctorAppointment->arrived_at)) {
                throw ValidationException::withMessages(['action' => __('facility.appointments.backend.no_show_timing')]);
            }

            $before = $doctorAppointment->auditSnapshot();
            $doctorAppointment->update([
                ...($action === 'arrived' ? ['arrived_at' => $now] : ['status' => $action]),
                'revision' => $doctorAppointment->revision + 1,
            ]);
            $this->record($doctorAppointment, $facilityUser, $action, $before, $data['reason'] ?? null);
        });

        $this->notifyDoctor($doctorAppointment, $facilityUser, $data['action']);

        return $this->saved($request, $doctorAppointment, __('facility.appointments.backend.updated'));
    }

    /** @return Collection<int, DoctorFacility> */
    private function accessibleMemberships(FacilityUser $facilityUser, string $permission): Collection
    {
        return DoctorFacility::query()
            ->where('facility_id', $facilityUser->facility_id)
            ->when(! $facilityUser->canManageAllFacilityAppointments(), fn (Builder $query): Builder => $query->whereHas(
                'staffAuthorizations',
                fn (Builder $authorizationQuery): Builder => $authorizationQuery
                    ->where('facility_user_id', $facilityUser->id)
                    ->where('is_active', true)
                    ->whereJsonContains('permissions', $permission),
            ))
            ->with(['doctor:id,name,verification_status', 'schedule:id,doctor_facility_id,is_active'])
            ->orderBy('id')
            ->get();
    }

    /** @param list<int> $membershipIds
     * @return Collection<int, DoctorService>
     */
    private function bookableServices(array $membershipIds): Collection
    {
        return DoctorService::query()
            ->whereIn('doctor_facility_id', $membershipIds)
            ->where('is_active', true)
            ->whereHas('doctorFacility', fn (Builder $query): Builder => $query
                ->where('membership_status', DoctorFacility::STATUS_ACTIVE)
                ->whereHas('doctor', fn (Builder $doctorQuery): Builder => $doctorQuery->where('verification_status', 'verified'))
                ->whereHas('facility', fn (Builder $facilityQuery): Builder => $facilityQuery->where('is_active', true)->where('bookings_enabled', true)))
            ->with(['doctorFacility.doctor:id,name', 'doctorFacility.facility:id,name', 'doctorFacility.schedule:id,doctor_facility_id,is_active'])
            ->orderBy('name')
            ->get();
    }

    /** @return array<int, list<string>> */
    private function permissionMap(FacilityUser $facilityUser, Collection $memberships): array
    {
        if ($facilityUser->canManageAllFacilityAppointments()) {
            return $memberships->mapWithKeys(fn (DoctorFacility $membership): array => [
                $membership->id => ['view_appointments', 'create_appointments', 'update_appointments', 'cancel_appointments', 'check_in_patients'],
            ])->all();
        }

        return $facilityUser->doctorStaffAuthorizations()
            ->whereIn('doctor_facility_id', $memberships->modelKeys())
            ->where('is_active', true)
            ->get(['doctor_facility_id', 'permissions'])
            ->mapWithKeys(fn ($authorization): array => [$authorization->doctor_facility_id => $authorization->permissions])
            ->all();
    }

    private function accessibleService(FacilityUser $facilityUser, int $serviceId, string $permission): DoctorService
    {
        $service = DoctorService::query()
            ->with(['doctorFacility.doctor', 'doctorFacility.facility', 'doctorFacility.schedule.exceptions'])
            ->findOrFail($serviceId);
        abort_unless($service->is_active && $facilityUser->canAccessDoctorAppointments($service->doctorFacility, $permission), 404);

        return $service;
    }

    private function ensureAppointmentAccess(FacilityUser $facilityUser, DoctorAppointment $appointment, string $permission): void
    {
        $appointment->loadMissing('doctorFacility');
        abort_unless($facilityUser->canAccessDoctorAppointments($appointment->doctorFacility, $permission), 404);
    }

    private function availableStart(DoctorService $service, string $date, string $time, ?int $ignoreAppointmentId = null): CarbonImmutable
    {
        $day = CarbonImmutable::parse($date, config('thera.schedule_timezone'));
        $preview = $service->doctorFacility->schedule?->preview($day, $service, $ignoreAppointmentId);
        if (! $preview || ! in_array($time, $preview['slots'], true)) {
            $localizedPreview = $preview ? $this->localizedAvailabilityPreview($preview) : null;

            throw ValidationException::withMessages([
                'time' => __('facility.appointments.backend.invalid_time', ['note' => $localizedPreview['note'] ?? __('facility.appointments.backend.no_schedule')]),
            ]);
        }

        $start = CarbonImmutable::parse($date.' '.$time, config('thera.schedule_timezone'));
        if ($start->format('Y-m-d H:i') !== $date.' '.$time) {
            throw ValidationException::withMessages(['time' => __('facility.appointments.backend.invalid_timezone_time')]);
        }

        return $start->utc();
    }

    /**
     * @param  array{status: string, slots: list<string>, capacity: int, note: string}  $preview
     * @return array{status: string, slots: list<string>, capacity: int, note: string}
     */
    private function localizedAvailabilityPreview(array $preview): array
    {
        if (! app()->isLocale('en')) {
            return $preview;
        }

        $statusKeys = [
            'غير متاح' => 'unavailable',
            'عطلة' => 'closed',
            'ممتلئ' => 'full',
            'محدود' => 'limited',
            'متاح' => 'available',
        ];
        $noteKeys = [
            'فعّل الجدول ثم اضغط حفظ الجدول.' => 'activate_schedule',
            'أدخل سعة يومية أكبر من صفر ثم احفظ الجدول.' => 'daily_capacity',
            'فعّل الخدمة من صفحة الخدمات والأسعار.' => 'activate_service',
            'أكمل التحقق المهني للطبيب أولًا.' => 'verify_doctor',
            'عضوية الطبيب والمنشأة يجب أن تكونا نشطتين.' => 'active_membership',
            'عضوية الطبيب لا تقبل حجوزات جديدة.' => 'membership_bookings',
            'حجوزات المنشأة غير مفعّلة؛ راجع إدارة المنشأة.' => 'facility_bookings',
            'اختر خدمة تابعة لمنشأة الجدول.' => 'service_membership',
            'لا يوجد دوام في هذا التاريخ، أو توجد إجازة أو فترة إغلاق. اختر يوم عمل آخر أو راجع الاستثناءات.' => 'closed_day',
            'تُخصم المواعيد المسجلة من الأوقات والسعة اليومية. اختيار الوقت لا يثبته؛ يُفحص التوفر مجددًا عند حفظ الموعد.' => 'capacity_rule',
            'الخدمة المختارة غير مرتبطة بفترات هذا اليوم. عدّل الفترة وأضف الخدمة، أو اختر خدمة مرتبطة بهذا اليوم.' => 'unlinked_service',
            'مدة الخدمة أطول من الوقت المتصل المتاح بعد الاستراحات. وسّع الفترة أو اختر خدمة أقصر.' => 'duration',
            'انتهت أوقات هذه الخدمة في التاريخ المختار. اختر تاريخًا لاحقًا أو أضف فترة عمل لاحقة.' => 'times_ended',
            'لا توجد أوقات متاحة بعد استبعاد المواعيد المسجلة. اختر تاريخًا آخر.' => 'booked_times',
            'اكتملت سعة الحجز اليومية لهذه المنشأة. اختر يومًا آخر.' => 'capacity_full',
        ];

        $preview['status'] = isset($statusKeys[$preview['status']])
            ? __("facility.appointments.availability.statuses.{$statusKeys[$preview['status']]}")
            : $preview['status'];
        $preview['note'] = preg_replace_callback(
            '/تنتهي علاقة الطبيب بالمركز في ([0-9\/]+)، ولا يمكن إنشاء حجز في هذا التاريخ\./u',
            fn (array $matches): string => __('facility.appointments.availability.notes.termination', ['date' => $matches[1]]),
            $preview['note'],
        ) ?? $preview['note'];

        foreach ($noteKeys as $arabic => $key) {
            $preview['note'] = str_replace($arabic, __("facility.appointments.availability.notes.{$key}"), $preview['note']);
        }

        return $preview;
    }

    /** @return array<string, mixed> */
    private function serviceSnapshot(DoctorService $service): array
    {
        return [
            'doctor_service_id' => $service->id,
            'doctor_facility_id' => $service->doctor_facility_id,
            'service_name' => $service->name,
            'price_minor' => $service->price_minor,
            'currency' => $service->currency,
            'duration_minutes' => $service->duration_minutes,
        ];
    }

    private function editable(DoctorAppointment $appointment, int $revision): void
    {
        if ($appointment->revision !== $revision || $appointment->status !== 'confirmed' || $appointment->visit()->exists()) {
            throw ValidationException::withMessages(['revision' => __('facility.appointments.backend.stale_revision')]);
        }
    }

    /** @param array<string, mixed>|null $before */
    private function record(
        DoctorAppointment $appointment,
        FacilityUser $actor,
        string $action,
        ?array $before = null,
        ?string $reason = null,
    ): void {
        $appointment->events()->create([
            'doctor_id' => $appointment->doctor_id,
            'actor_facility_user_id' => $actor->id,
            'action' => $action,
            'reason' => $reason,
            'before' => $before,
            'after' => $appointment->auditSnapshot(),
        ]);
    }

    private function notifyDoctor(DoctorAppointment $appointment, FacilityUser $actor, string $action): void
    {
        $appointment->loadMissing(['doctor', 'doctorFacility.facility']);
        $appointment->doctor->notify(new FacilityAppointmentChanged($appointment, $actor, $action));
    }

    private function saved(Request $request, DoctorAppointment $appointment, string $message): JsonResponse|RedirectResponse
    {
        $date = $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString();
        $url = $request->input('return_to') === 'reception'
            ? route('facility.reception.index', ['date' => $date])
            : route('facility.appointments.index', ['date' => $date]);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
