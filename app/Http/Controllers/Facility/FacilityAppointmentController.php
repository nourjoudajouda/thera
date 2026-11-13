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
use App\Notifications\FacilityAppointmentChanged;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacilityAppointmentController extends Controller
{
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
        ) ?? ['status' => 'غير متاح', 'slots' => [], 'capacity' => 0, 'note' => 'احفظ جدول الطبيب أولًا من صفحة عضويته.'];

        return response()->json($preview)->header('Cache-Control', 'private, no-store');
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
            'message' => $patient
                ? 'تم العثور على ملف مسجل لدى الطبيب. تحقق من الاسم قبل متابعة الحجز.'
                : 'لا يوجد ملف بهذا الرقم لدى الطبيب. سيُنشأ ملف حجز جديد عند التأكيد.',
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
                    throw ValidationException::withMessages(['request_key' => 'استُخدم مفتاح الحجز لبيانات مختلفة. افتح نموذج حجز جديد.']);
                }

                return $existing;
            }

            $patient = DoctorPatient::query()
                ->whereBelongsTo($doctor)
                ->where('phone', $request->validated('patient_phone'))
                ->lockForUpdate()
                ->first();

            if ($patient && $patient->name !== $request->validated('patient_name')) {
                throw ValidationException::withMessages([
                    'patient_phone' => 'رقم الهاتف مرتبط بملف مريض باسم مختلف. تحقق من الهوية قبل الحجز.',
                ]);
            }

            $patient ??= DoctorPatient::query()->create([
                'doctor_id' => $doctor->id,
                'name' => $request->validated('patient_name'),
                'phone' => $request->validated('patient_phone'),
            ]);
            $start = $this->availableStart($service, $request->validated('date'), $request->validated('time'));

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
                throw ValidationException::withMessages(['time' => 'تم حجز هذا الموعد بالتزامن. حدّث الأوقات واختر فترة أخرى.']);
            }

            $this->record($appointment, $facilityUser, 'created');
            $patient->events()->create([
                'doctor_id' => $doctor->id,
                'doctor_appointment_id' => $appointment->id,
                'action' => $patient->wasRecentlyCreated ? 'created_with_facility_booking' : 'facility_appointment_added',
                'snapshot' => ['appointment_id' => $appointment->id, 'facility_user_id' => $facilityUser->id],
            ]);

            return $appointment;
        });

        $this->notifyDoctor($appointment, $facilityUser, 'created');

        return $this->saved($request, $appointment, 'تم إنشاء الموعد وإشعار الطبيب. لم يُسجل أي تحصيل.');
    }

    public function update(
        SaveFacilityAppointmentRequest $request,
        DoctorAppointment $doctorAppointment,
    ): JsonResponse|RedirectResponse {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser instanceof FacilityUser, 403);

        DB::transaction(function () use ($request, $doctorAppointment, $facilityUser): void {
            $doctorAppointment->refresh();
            $this->ensureAppointmentAccess($facilityUser, $doctorAppointment, 'update_appointments');
            $this->editable($doctorAppointment, $request->integer('revision'));

            if ($doctorAppointment->starts_at->lessThanOrEqualTo(CarbonImmutable::now('UTC')) || $doctorAppointment->arrived_at) {
                throw ValidationException::withMessages(['revision' => 'لا يمكن إعادة جدولة موعد بدأ وقته أو سُجل حضور المريض له.']);
            }

            $service = $this->accessibleService($facilityUser, $request->integer('doctor_service_id'), 'update_appointments');
            if ($service->doctorFacility->doctor_id !== $doctorAppointment->doctor_id) {
                throw ValidationException::withMessages([
                    'doctor_service_id' => 'إعادة الجدولة يجب أن تبقى مع الطبيب نفسه. أنشئ موعدًا جديدًا عند تغيير الطبيب.',
                ]);
            }
            $sameService = $doctorAppointment->doctor_service_id === $service->id;

            if (! $sameService && $doctorAppointment->payments()->exists()) {
                throw ValidationException::withMessages(['doctor_service_id' => 'لا يمكن تغيير الخدمة لموعد له قيود مالية.']);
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

        return $this->saved($request, $doctorAppointment, 'تمت إعادة الجدولة وحُفظ السبب وإشعار الطبيب.');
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
                throw ValidationException::withMessages(['action' => 'تعديل الموعد يتطلب عضوية نشطة في مركز نشط.']);
            }

            $now = CarbonImmutable::now('UTC');
            $action = $data['action'];
            if ($action === 'arrived' && ($doctorAppointment->arrived_at || ! $doctorAppointment->starts_at->setTimezone(config('thera.schedule_timezone'))->isSameDay($now->setTimezone(config('thera.schedule_timezone'))))) {
                throw ValidationException::withMessages(['action' => 'يسجل الحضور مرة واحدة، وفي يوم الموعد فقط.']);
            }
            if ($action === 'no_show' && ($doctorAppointment->ends_at->greaterThan($now) || $doctorAppointment->arrived_at)) {
                throw ValidationException::withMessages(['action' => 'لا يسجل عدم الحضور قبل نهاية الموعد أو لمريض سُجل حضوره.']);
            }

            $before = $doctorAppointment->auditSnapshot();
            $doctorAppointment->update([
                ...($action === 'arrived' ? ['arrived_at' => $now] : ['status' => $action]),
                'revision' => $doctorAppointment->revision + 1,
            ]);
            $this->record($doctorAppointment, $facilityUser, $action, $before, $data['reason'] ?? null);
        });

        $this->notifyDoctor($doctorAppointment, $facilityUser, $data['action']);

        return $this->saved($request, $doctorAppointment, 'تم تحديث الموعد وإشعار الطبيب.');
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
            throw ValidationException::withMessages([
                'time' => 'الوقت المختار غير متاح. حدّث الأوقات واختر فترة أخرى. '.($preview['note'] ?? 'لا يوجد جدول محفوظ للطبيب.'),
            ]);
        }

        $start = CarbonImmutable::parse($date.' '.$time, config('thera.schedule_timezone'));
        if ($start->format('Y-m-d H:i') !== $date.' '.$time) {
            throw ValidationException::withMessages(['time' => 'هذا الوقت غير صالح في المنطقة الزمنية للجدول.']);
        }

        return $start->utc();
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
            throw ValidationException::withMessages(['revision' => 'تغيّر الموعد أو أُغلق. حدّث الصفحة قبل تنفيذ عملية جديدة.']);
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
