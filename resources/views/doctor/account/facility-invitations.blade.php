<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>دعوات المراكز - THERA</title>
    @include('doctor.partials.workspace-assets')
    <link rel="stylesheet" href="{{ asset('css/doctor-management-template.css') }}">
    <link rel="stylesheet" href="{{ asset('css/doctor-facility-invitations.css') }}">
    <script src="{{ asset('js/doctor-facility-invitations.js') }}" defer></script>
</head>
<body>
@include('doctor.partials.workspace-sidebar')
@include('doctor.partials.workspace-topbar')

<main id="main-content-layout" class="management-template facility-invitations-template">
    <header class="template-heading">
        <div>
            <nav aria-label="مسار الصفحة">الإدارة <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span> <span class="current">دعوات المراكز</span></nav>
            <h1>دعوات المراكز الطبية</h1>
            <p>راجع الدعوات المرسلة من المراكز، ثم اقبل العضوية أو ارفضها من حسابك.</p>
        </div>
        <a class="btn btn-primary px-4 py-2 d-inline-flex align-items-center justify-content-center gap-2" href="{{ route('doctor.account.professional-profile', ['tab' => 'facilities']) }}">
            <span class="material-symbols-outlined" aria-hidden="true">account_tree</span>
            المنشآت المرتبطة
        </a>
    </header>

    <aside class="template-note doctor-invitations-policy" role="note">
        <span class="material-symbols-outlined" aria-hidden="true">shield_person</span>
        <span><strong>العضوية منفصلة عن التحقق المهني:</strong> قبول الدعوة يربط حسابك بالمركز فقط، ولا يغيّر حالة التحقق المهني أو يمنح موظفي المركز صلاحيات سريرية.</span>
    </aside>

    <section class="template-table-card" aria-labelledby="doctor-invitations-list-title">
        <header class="doctor-invitations-table-header">
            <div>
                <h2 id="doctor-invitations-list-title">سجل الدعوات</h2>
                <p>تُحفظ حالات القبول والرفض والإلغاء ضمن السجل.</p>
            </div>
            <div class="doctor-invitation-counts" aria-label="ملخص الدعوات">
                <span class="is-pending"><strong data-invitation-count="pending">{{ $counts['pending'] }}</strong> بانتظار الرد</span>
                <span class="is-accepted"><strong data-invitation-count="accepted">{{ $counts['accepted'] }}</strong> مقبولة</span>
                <span class="is-rejected"><strong data-invitation-count="rejected">{{ $counts['rejected'] }}</strong> مرفوضة</span>
            </div>
        </header>

        @php
            $statusLabels = [
                App\Models\FacilityDoctorInvitation::STATUS_PENDING => 'بانتظار ردك',
                App\Models\FacilityDoctorInvitation::STATUS_ACCEPTED => 'تم القبول',
                App\Models\FacilityDoctorInvitation::STATUS_REJECTED => 'تم الرفض',
                App\Models\FacilityDoctorInvitation::STATUS_CANCELLED => 'ألغاه المركز',
            ];
        @endphp
        <div class="table-responsive doctor-invitations-table-wrap">
            <table class="template-table doctor-invitations-table">
                <thead>
                    <tr>
                        <th scope="col">المركز الطبي</th>
                        <th scope="col">التخصص</th>
                        <th scope="col">الدور</th>
                        <th scope="col">تاريخ الدعوة</th>
                        <th scope="col">اعتماد المركز</th>
                        <th scope="col">حالة الدعوة</th>
                        <th scope="col">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invitations as $invitation)
                        <tr class="is-{{ $invitation->status }}" data-invitation-row="{{ $invitation->id }}" data-status="{{ $invitation->status }}">
                            <td>
                                <div class="doctor-invitation-facility">
                                    <span class="material-symbols-outlined" aria-hidden="true">local_hospital</span>
                                    <div><strong>{{ $invitation->facility->name }}</strong><small>{{ $invitation->facility->city ?: 'مركز طبي مسجّل في ثيرا' }}</small></div>
                                </div>
                            </td>
                            <td><strong>{{ $invitation->specialty->name_ar }}</strong></td>
                            <td>{{ $invitation->role }}</td>
                            <td class="font-num text-nowrap" dir="ltr">{{ $invitation->created_at->format('Y/m/d') }}</td>
                            <td><span class="doctor-invitation-verification"><span class="material-symbols-outlined" aria-hidden="true">{{ $invitation->facility->verification_status === 'verified' ? 'verified' : 'domain' }}</span>{{ $invitation->facility->verification_status === 'verified' ? 'مركز معتمد' : 'مسجّل في ثيرا' }}</span></td>
                            <td><span class="doctor-invitation-status" data-invitation-status>{{ $statusLabels[$invitation->status] ?? $invitation->status }}</span></td>
                            <td data-invitation-actions-cell>
                                @if ($invitation->status === App\Models\FacilityDoctorInvitation::STATUS_PENDING)
                                    <div class="doctor-invitation-actions" data-invitation-actions>
                                        <form method="POST" action="{{ route('doctor.account.facility-invitations.accept', $invitation) }}" data-doctor-invitation-response data-response="accepted" data-confirm-title="قبول دعوة المركز؟" data-confirm-text="سيتم إنشاء عضوية فعّالة تربط حسابك بـ {{ $invitation->facility->name }}.">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-primary btn-sm"><span class="material-symbols-outlined" aria-hidden="true">check</span>قبول</button>
                                        </form>
                                        <form method="POST" action="{{ route('doctor.account.facility-invitations.reject', $invitation) }}" data-doctor-invitation-response data-response="rejected" data-confirm-title="رفض دعوة المركز؟" data-confirm-text="سيبقى الرفض محفوظًا في السجل ولن تُنشأ عضوية لهذا المركز.">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-light border btn-sm text-danger"><span class="material-symbols-outlined" aria-hidden="true">close</span>رفض</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="doctor-invitation-result" data-invitation-result>{{ $invitation->status === App\Models\FacilityDoctorInvitation::STATUS_ACCEPTED ? 'تم إنشاء العضوية' : ($invitation->status === App\Models\FacilityDoctorInvitation::STATUS_REJECTED ? 'لم تُنشأ عضوية' : 'انتهت الدعوة') }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="doctor-invitations-empty"><span class="material-symbols-outlined" aria-hidden="true">mark_email_read</span><strong>لا توجد دعوات مراكز حتى الآن</strong><small>عند إرسال مركز طبي دعوة إلى حسابك ستظهر هنا وفي قائمة الإشعارات.</small></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>
