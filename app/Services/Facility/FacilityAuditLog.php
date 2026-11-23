<?php

namespace App\Services\Facility;

use App\Models\DoctorAppointmentEvent;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class FacilityAuditLog
{
    public const SOURCES = [
        'appointment' => 'المواعيد والانتظار والتحصيل',
        'staff_account' => 'حسابات الموظفين',
        'doctor_authorization' => 'تخويلات الأطباء',
        'document_access' => 'معاينة المستندات والطباعة',
        'administrative' => 'التغييرات الإدارية',
    ];

    /**
     * @param  array{source?: string, actor_id?: int, from?: string, to?: string, search?: string}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(int $facilityId, array $filters): LengthAwarePaginator
    {
        $query = DB::query()->fromSub($this->unifiedQuery($facilityId), 'facility_audit_events');

        $query
            ->when(isset($filters['source']), fn (Builder $builder): Builder => $builder->where('source', $filters['source']))
            ->when(isset($filters['actor_id']), fn (Builder $builder): Builder => $builder->where('actor_id', $filters['actor_id']))
            ->when(isset($filters['from']), function (Builder $builder) use ($filters): Builder {
                $from = CarbonImmutable::parse($filters['from'], config('thera.schedule_timezone'))->startOfDay()->utc();

                return $builder->where('created_at', '>=', $from);
            })
            ->when(isset($filters['to']), function (Builder $builder) use ($filters): Builder {
                $to = CarbonImmutable::parse($filters['to'], config('thera.schedule_timezone'))->addDay()->startOfDay()->utc();

                return $builder->where('created_at', '<', $to);
            })
            ->when(isset($filters['search']), function (Builder $builder) use ($filters): Builder {
                $search = '%'.str_replace(['%', '_'], '', $filters['search']).'%';

                return $builder->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('subject_label', 'like', $search)
                        ->orWhere('actor_name', 'like', $search)
                        ->orWhere('reason', 'like', $search);
                });
            });

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('event_id')
            ->paginate(20)
            ->withQueryString();
        $paginator->getCollection()->transform(fn (object $event): array => $this->present($event));

        return $paginator;
    }

    private function unifiedQuery(int $facilityId): Builder
    {
        $appointmentEvents = DB::table('doctor_appointment_events as event')
            ->join('doctor_appointments as appointment', 'appointment.id', '=', 'event.doctor_appointment_id')
            ->join('doctor_facilities as membership', 'membership.id', '=', 'appointment.doctor_facility_id')
            ->leftJoin('facility_users as actor', 'actor.id', '=', 'event.actor_facility_user_id')
            ->leftJoin('doctors as doctor_actor', 'doctor_actor.id', '=', DB::raw("COALESCE(event.actor_doctor_id, CASE WHEN event.action IN ('visit_started', 'visit_completed', 'patient_called') THEN event.doctor_id END)"))
            ->where('membership.facility_id', $facilityId)
            ->select([
                DB::raw("'appointment' as source"),
                'event.id as event_id',
                'event.action as event_type',
                'appointment.id as subject_id',
                'appointment.patient_name as subject_label',
                DB::raw('NULL as context_label'),
                DB::raw('NULL as detail_type'),
                DB::raw('NULL as detail_reference'),
                'actor.id as actor_id',
                DB::raw('COALESCE(actor.name, doctor_actor.name) as actor_name'),
                DB::raw("CASE WHEN actor.id IS NOT NULL THEN actor.role WHEN doctor_actor.id IS NOT NULL THEN 'doctor' END as actor_role"),
                'event.reason',
                'event.before as before_payload',
                'event.after as after_payload',
                DB::raw('NULL as before_role'),
                DB::raw('NULL as after_role'),
                DB::raw('NULL as before_status'),
                DB::raw('NULL as after_status'),
                DB::raw('NULL as before_permissions'),
                DB::raw('NULL as after_permissions'),
                DB::raw('NULL as before_active'),
                DB::raw('NULL as after_active'),
                'event.created_at',
            ]);

        $staffAccountEvents = DB::table('facility_user_events as event')
            ->join('facility_users as subject', 'subject.id', '=', 'event.facility_user_id')
            ->leftJoin('facility_users as actor', 'actor.id', '=', 'event.actor_facility_user_id')
            ->where('subject.facility_id', $facilityId)
            ->select([
                DB::raw("'staff_account' as source"),
                'event.id as event_id',
                'event.event_type',
                'subject.id as subject_id',
                'subject.name as subject_label',
                DB::raw('NULL as context_label'),
                DB::raw('NULL as detail_type'),
                DB::raw('NULL as detail_reference'),
                'actor.id as actor_id',
                'actor.name as actor_name',
                'actor.role as actor_role',
                DB::raw('NULL as reason'),
                DB::raw('NULL as before_payload'),
                DB::raw('NULL as after_payload'),
                'event.before_role',
                'event.after_role',
                'event.before_status',
                'event.after_status',
                DB::raw('NULL as before_permissions'),
                DB::raw('NULL as after_permissions'),
                DB::raw('NULL as before_active'),
                DB::raw('NULL as after_active'),
                'event.created_at',
            ]);

        $authorizationEvents = DB::table('doctor_facility_staff_authorization_events as event')
            ->join('doctor_facility_staff_authorizations as authorization', 'authorization.id', '=', 'event.doctor_facility_staff_authorization_id')
            ->join('doctor_facilities as membership', 'membership.id', '=', 'authorization.doctor_facility_id')
            ->join('doctors as doctor', 'doctor.id', '=', 'membership.doctor_id')
            ->join('facility_users as subject', 'subject.id', '=', 'authorization.facility_user_id')
            ->leftJoin('facility_users as actor', 'actor.id', '=', 'event.actor_facility_user_id')
            ->where('membership.facility_id', $facilityId)
            ->select([
                DB::raw("'doctor_authorization' as source"),
                'event.id as event_id',
                'event.event_type',
                'authorization.id as subject_id',
                'subject.name as subject_label',
                'doctor.name as context_label',
                DB::raw('NULL as detail_type'),
                DB::raw('NULL as detail_reference'),
                'actor.id as actor_id',
                'actor.name as actor_name',
                'actor.role as actor_role',
                DB::raw('NULL as reason'),
                DB::raw('NULL as before_payload'),
                DB::raw('NULL as after_payload'),
                DB::raw('NULL as before_role'),
                DB::raw('NULL as after_role'),
                DB::raw('NULL as before_status'),
                DB::raw('NULL as after_status'),
                'event.before_permissions',
                'event.after_permissions',
                'event.before_active',
                'event.after_active',
                'event.created_at',
            ]);

        $documentEvents = DB::table('facility_document_prints as event')
            ->leftJoin('facility_users as actor', 'actor.id', '=', 'event.facility_user_id')
            ->where('event.facility_id', $facilityId)
            ->select([
                DB::raw("'document_access' as source"),
                'event.id as event_id',
                'event.action as event_type',
                'event.document_id as subject_id',
                'event.patient_name as subject_label',
                'event.document_reference as context_label',
                'event.document_type as detail_type',
                'event.document_reference as detail_reference',
                'actor.id as actor_id',
                DB::raw('COALESCE(actor.name, event.actor_name) as actor_name'),
                'actor.role as actor_role',
                DB::raw('NULL as reason'),
                DB::raw('NULL as before_payload'),
                DB::raw('NULL as after_payload'),
                DB::raw('NULL as before_role'),
                DB::raw('NULL as after_role'),
                DB::raw('NULL as before_status'),
                DB::raw('NULL as after_status'),
                DB::raw('NULL as before_permissions'),
                DB::raw('NULL as after_permissions'),
                DB::raw('NULL as before_active'),
                DB::raw('NULL as after_active'),
                'event.occurred_at as created_at',
            ]);

        $administrativeEvents = DB::table('facility_administrative_events as event')
            ->leftJoin('facility_users as actor', 'actor.id', '=', 'event.actor_facility_user_id')
            ->where('event.facility_id', $facilityId)
            ->select([
                DB::raw("'administrative' as source"),
                'event.id as event_id',
                'event.action as event_type',
                'event.subject_id',
                'event.subject_label',
                'event.context_label',
                'event.subject_type as detail_type',
                DB::raw('NULL as detail_reference'),
                'actor.id as actor_id',
                'actor.name as actor_name',
                'actor.role as actor_role',
                'event.reason',
                'event.before as before_payload',
                'event.after as after_payload',
                DB::raw('NULL as before_role'),
                DB::raw('NULL as after_role'),
                DB::raw('NULL as before_status'),
                DB::raw('NULL as after_status'),
                DB::raw('NULL as before_permissions'),
                DB::raw('NULL as after_permissions'),
                DB::raw('NULL as before_active'),
                DB::raw('NULL as after_active'),
                'event.occurred_at as created_at',
            ]);

        return $appointmentEvents
            ->unionAll($staffAccountEvents)
            ->unionAll($authorizationEvents)
            ->unionAll($documentEvents)
            ->unionAll($administrativeEvents);
    }

    /** @return array<string, mixed> */
    private function present(object $event): array
    {
        [$before, $after] = match ($event->source) {
            'appointment' => [$this->decode($event->before_payload), $this->decode($event->after_payload)],
            'staff_account' => [
                array_filter(['role' => $event->before_role, 'status' => $event->before_status], fn (mixed $value): bool => $value !== null),
                array_filter(['role' => $event->after_role, 'status' => $event->after_status], fn (mixed $value): bool => $value !== null),
            ],
            'doctor_authorization' => [
                array_filter(['permissions' => $this->decode($event->before_permissions), 'active' => $event->before_active], fn (mixed $value): bool => $value !== null),
                array_filter(['permissions' => $this->decode($event->after_permissions), 'active' => $event->after_active], fn (mixed $value): bool => $value !== null),
            ],
            'document_access' => [[], [
                'document_type' => $event->detail_type,
                'document_reference' => $event->detail_reference,
                'access_action' => $event->event_type,
            ]],
            'administrative' => [$this->decode($event->before_payload), $this->decode($event->after_payload)],
        };

        return [
            'event_key' => $event->source.'-'.$event->event_id,
            'source' => $event->source,
            'source_label' => __(self::SOURCES[$event->source]),
            'action_label' => $this->actionLabel($event->source, $event->event_type),
            'subject_label' => $event->subject_label,
            'subject_reference' => match ($event->source) {
                'appointment' => '#'.$event->subject_id,
                'document_access' => $event->detail_reference,
                default => $event->subject_id ? '#'.$event->subject_id : null,
            },
            'context_label' => $event->context_label,
            'actor_name' => $event->actor_name ?? __('النظام'),
            'actor_role' => $event->actor_role ? ($event->actor_role === 'doctor' ? __('طبيب') : __(FacilityUser::ROLES[$event->actor_role] ?? $event->actor_role)) : null,
            'reason' => $event->reason,
            'before' => $this->formatSnapshot($before, $event->source),
            'after' => $this->formatSnapshot($after, $event->source),
            'occurred_at' => CarbonImmutable::parse($event->created_at)->setTimezone(config('thera.schedule_timezone')),
        ];
    }

    /** @return array<string, mixed> */
    private function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, mixed> $snapshot
     * @return list<array{label: string, value: string}>
     */
    private function formatSnapshot(array $snapshot, string $source): array
    {
        $labels = [
            'queue_order' => __('ترتيب الانتظار'), 'queue_status' => __('حالة الانتظار'), 'status' => $source === 'staff_account' ? __('حالة الحساب') : __('حالة الموعد'),
            'arrived_at' => __('وقت الوصول'), 'starts_at' => __('بداية الموعد'), 'ends_at' => __('نهاية الموعد'),
            'service_name' => __('الخدمة'), 'price_minor' => __('القيمة'), 'currency' => __('العملة'),
            'role' => __('الدور'), 'active' => __('التخويل نشط'), 'permissions' => __('الصلاحيات'), 'revision' => __('رقم النسخة'),
            'document_type' => __('نوع المستند'), 'document_reference' => __('مرجع المستند'), 'access_action' => __('الإجراء'),
            'name' => __('الاسم'), 'phone' => __('الهاتف'), 'email' => __('البريد الإلكتروني'), 'city' => __('المدينة'),
            'area' => __('المنطقة'), 'address' => __('العنوان'), 'duration_minutes' => __('مدة الخدمة'), 'notes' => __('ملاحظات'),
            'membership_status' => __('حالة العضوية'), 'termination_effective_on' => __('تاريخ الإنهاء'), 'specialty_id' => __('التخصص'),
            'paid_minor' => __('إجمالي التحصيل بوحدة العملة الصغرى'), 'financial_review_minor' => __('مبلغ المراجعة المالية بوحدة العملة الصغرى'), 'schedule_revision' => __('نسخة الجدول عند المعالجة'),
        ];

        return collect($snapshot)
            ->reject(fn (mixed $value, string $key): bool => in_array($key, ['doctor_facility_id', 'doctor_service_id'], true))
            ->map(fn (mixed $value, string $key): array => [
                'label' => $labels[$key] ?? __('بيان إضافي'),
                'value' => $this->formatValue($key, $value),
            ])
            ->values()
            ->all();
    }

    private function formatValue(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($key === 'permissions' && is_array($value)) {
            return collect($value)->map(fn (string $permission): string => __(DoctorFacilityStaffAuthorization::PERMISSIONS[$permission] ?? $permission))->join(__('، '));
        }

        if ($key === 'role') {
            return __(FacilityUser::ROLES[$value] ?? (string) $value);
        }

        if ($key === 'access_action') {
            return $value === FacilityDocumentPrint::ACTION_PREVIEWED ? __('معاينة') : __('طلب طباعة');
        }

        if ($key === 'document_type') {
            return ['visit_summary' => __('ملخص زيارة'), 'prescription' => __('وصفة طبية'), 'lab_order' => __('طلب مختبر'), 'radiology_order' => __('طلب أشعة')][$value] ?? (string) $value;
        }

        if (in_array($key, ['active'], true)) {
            return filter_var($value, FILTER_VALIDATE_BOOL) ? __('نعم') : __('لا');
        }

        $states = ['late' => __('متأخر'), 'departed' => __('غادر'), 'ready' => __('جاهز'), 'called' => __('تم الاستدعاء'), 'active' => __('نشط'), 'inactive' => __('معطل'), 'confirmed' => __('مؤكد'), 'cancelled' => __('ملغى'), 'no_show' => __('لم يحضر')];
        if (is_string($value) && isset($states[$value])) {
            return $states[$value];
        }

        if (is_bool($value)) {
            return $value ? __('نعم') : __('لا');
        }

        if (is_array($value)) {
            return collect($value)->map(fn (mixed $item): string => is_scalar($item) ? (string) $item : json_encode($item, JSON_UNESCAPED_UNICODE))->join(__('، '));
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T/', $value)) {
            return CarbonImmutable::parse($value)->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i');
        }

        return (string) $value;
    }

    private function actionLabel(string $source, string $eventType): string
    {
        return match ($source) {
            'appointment' => __(DoctorAppointmentEvent::ACTIONS[$eventType] ?? 'إجراء على الموعد'),
            'staff_account' => ['created' => __('إنشاء حساب موظف'), 'updated' => __('تعديل حساب موظف'), 'deactivated' => __('تعطيل حساب موظف'), 'reactivated' => __('إعادة تفعيل حساب موظف'), 'password_changed' => __('تغيير كلمة المرور')][$eventType] ?? __('إجراء على حساب موظف'),
            'doctor_authorization' => ['granted' => __('منح تخويل طبيب'), 'updated' => __('تعديل تخويل طبيب'), 'revoked' => __('إلغاء تخويل طبيب')][$eventType] ?? __('إجراء على تخويل طبيب'),
            'document_access' => $eventType === FacilityDocumentPrint::ACTION_PREVIEWED ? __('معاينة مستند') : __('طلب طباعة مستند'),
            'administrative' => [
                'facility_profile_updated' => __('تعديل بيانات المركز'),
                'facility_specialty_added' => __('إضافة تخصص للمركز'),
                'facility_specialty_removed' => __('حذف تخصص من المركز'),
                'facility_service_created' => __('إضافة خدمة للمركز'),
                'facility_service_updated' => __('تعديل خدمة المركز'),
                'facility_service_deleted' => __('حذف خدمة من المركز'),
                'doctor_membership_updated' => __('تعديل عضوية طبيب'),
                'doctor_membership_rejected' => __('رفض عضوية طبيب'),
                'doctor_invitation_created' => __('إنشاء دعوة طبيب'),
                'doctor_invitation_cancelled' => __('إلغاء دعوة طبيب'),
                'doctor_termination_scheduled' => __('جدولة إنهاء علاقة طبيب'),
                'doctor_termination_completed' => __('إنهاء علاقة طبيب'),
            ][$eventType] ?? __('تغيير إداري'),
        };
    }
}
