<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>أطباء المركز - THERA</title>
    @include('facility.partials.assets')
    <script src="{{ asset('js/facility-doctors.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-doctors-page">
    <nav class="facility-breadcrumb" aria-label="مسار الصفحة">
        <a href="{{ route('facility.dashboard') }}">الرئيسية</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>الأطباء</strong>
    </nav>

    <section class="facility-doctors-heading">
        <div>
            <span class="facility-doctors-eyebrow">إدارة المركز</span>
            <h1>الأطباء داخل المركز</h1>
            <p>إدارة عضويات الأطباء والدعوات والحالة التشغيلية المرتبطة بالمركز.</p>
        </div>
        <button type="button" class="facility-primary-button" data-facility-modal-open="doctor-invitation-modal">
            <span class="material-symbols-outlined">person_add</span>
            دعوة طبيب
        </button>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="facility-alert facility-alert-error" role="alert">
            <span class="material-symbols-outlined">error</span>
            <div><strong>تعذّر إكمال العملية</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        </div>
    @endif

    <section class="facility-doctor-metrics" aria-label="ملخص أطباء المركز">
        <article class="facility-doctor-metric is-total">
            <span class="material-symbols-outlined">groups</span>
            <div><strong>{{ $counts['total'] }}</strong><span>إجمالي السجلات</span><small>عضويات ودعوات حالية</small></div>
        </article>
        <article class="facility-doctor-metric is-active">
            <span class="material-symbols-outlined">verified_user</span>
            <div><strong>{{ $counts['active'] }}</strong><span>عضويات نشطة</span><small>مرتبطة بالمركز الآن</small></div>
        </article>
        <article class="facility-doctor-metric is-pending">
            <span class="material-symbols-outlined">mark_email_unread</span>
            <div><strong>{{ $counts['pending'] }}</strong><span>بانتظار الرد</span><small>دعوات أو طلبات عضوية</small></div>
        </article>
        <article class="facility-doctor-metric is-suspended">
            <span class="material-symbols-outlined">pause_circle</span>
            <div><strong>{{ $counts['suspended'] }}</strong><span>متوقفة مؤقتًا</span><small>لا تقبل حجوزات جديدة</small></div>
        </article>
    </section>

    <section class="facility-panel facility-doctors-panel">
        <header class="facility-doctors-panel-head">
            <div>
                <h2>قائمة الأطباء</h2>
                <p>ابحث عن الطبيب أو راجع حالة عضويته وإعداداته التشغيلية.</p>
            </div>
            <span><span class="material-symbols-outlined">stethoscope</span><b id="facility-doctors-visible-count">{{ $counts['total'] }} أطباء</b></span>
        </header>

        <div class="facility-doctors-filters" role="search" aria-label="البحث وتصفية الأطباء">
            <label class="facility-doctors-search" for="facility-doctor-search">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                <input id="facility-doctor-search" type="search" autocomplete="off" placeholder="ابحث بالاسم أو البريد أو التخصص...">
            </label>
            <select id="facility-doctor-specialty-filter" aria-label="التصفية حسب التخصص">
                <option value="all">كل التخصصات</option>
                @foreach ($facilitySpecialties as $specialty)
                    <option value="{{ $specialty->id }}">{{ $specialty->name_ar }}</option>
                @endforeach
            </select>
            <select id="facility-doctor-status-filter" aria-label="التصفية حسب حالة العضوية">
                <option value="all">جميع الحالات</option>
                <option value="active">عضوية نشطة</option>
                <option value="pending">بانتظار الرد</option>
                <option value="suspended">متوقفة مؤقتًا</option>
                <option value="rejected">رفضها الطبيب</option>
                <option value="cancelled">ملغاة من المركز</option>
            </select>
            <button id="facility-doctor-reset-filters" class="facility-doctors-reset" type="button" aria-label="إعادة ضبط البحث والفلاتر" title="إعادة ضبط البحث والفلاتر">
                <span class="material-symbols-outlined">restart_alt</span>
            </button>
        </div>

        <div class="facility-doctors-table-wrap">
            <table class="facility-doctors-table">
                <thead>
                <tr><th>الطبيب</th><th>التخصص</th><th>الدور</th><th>الخدمات</th><th>السعة اليومية</th><th>الحالة</th><th>الإجراءات</th></tr>
                </thead>
                <tbody>
                @foreach ($memberships as $membership)
                    @php
                        $doctorSpecialty = $membership->doctor->primarySpecialtyAssignment?->specialty;
                        $statusLabel = match ($membership->membership_status) {
                            'active' => 'عضوية نشطة',
                            'suspended' => 'متوقفة مؤقتًا',
                            default => 'طلب عضوية معلّق',
                        };
                    @endphp
                    <tr data-doctor-record data-search="{{ $membership->doctor->name }} {{ $membership->doctor->email }} {{ $doctorSpecialty?->name_ar }}" data-specialty="{{ $doctorSpecialty?->id ?: 'none' }}" data-status="{{ $membership->membership_status }}">
                        <td>
                            <div class="facility-doctor-identity">
                                <span>{{ mb_substr($membership->doctor->name, 0, 1) }}</span>
                                <div><strong>{{ $membership->doctor->name }}</strong><small dir="ltr">{{ $membership->doctor->email }}</small></div>
                            </div>
                        </td>
                        <td><strong>{{ $doctorSpecialty?->name_ar ?: 'غير محدد' }}</strong><small>{{ $membership->doctor->verification_status === 'verified' ? 'ملف مهني موثق' : 'التحقق المهني غير مكتمل' }}</small></td>
                        <td>{{ $membership->role }}</td>
                        <td>{{ $membership->active_services_count }} نشطة</td>
                        <td>{{ $membership->schedule?->is_active ? $membership->schedule->daily_capacity.' موعد' : 'غير محددة' }}</td>
                        <td><span class="facility-doctor-status is-{{ $membership->membership_status }}">{{ $statusLabel }}</span></td>
                        <td>
                            <div class="facility-doctor-actions">
                                <a href="{{ route('facility.doctors.show', $membership) }}" aria-label="عرض تفاصيل عضوية {{ $membership->doctor->name }}" title="تفاصيل العضوية"><span class="material-symbols-outlined">manage_accounts</span></a>
                                <button type="button" data-doctor-membership-edit data-facility-modal-open="doctor-membership-modal" data-action="{{ route('facility.doctors.update', $membership) }}" data-name="{{ $membership->doctor->name }}" data-role="{{ $membership->role }}" data-status="{{ $membership->membership_status === 'pending' ? 'active' : $membership->membership_status }}" aria-label="تعديل عضوية {{ $membership->doctor->name }}" title="تعديل العضوية"><span class="material-symbols-outlined">settings</span></button>
                                @if ($membership->membership_status === 'pending')
                                    <form method="POST" action="{{ route('facility.doctors.destroy', $membership) }}" data-facility-ajax data-facility-confirm="رفض طلب العضوية؟" data-facility-confirm-text="سيتم رفض طلب ارتباط {{ $membership->doctor->name }} مع الاحتفاظ بسجل الطلب.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="is-danger" aria-label="رفض طلب {{ $membership->doctor->name }}" title="رفض الطلب"><span class="material-symbols-outlined">person_remove</span></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach

                @foreach ($invitations as $invitation)
                    @php
                        $invitationStatusLabel = match ($invitation->status) {
                            App\Models\FacilityDoctorInvitation::STATUS_REJECTED => 'رفضها الطبيب',
                            App\Models\FacilityDoctorInvitation::STATUS_CANCELLED => 'ملغاة من المركز',
                            default => 'دعوة معلّقة',
                        };
                    @endphp
                    <tr data-doctor-record data-search="{{ $invitation->name }} {{ $invitation->email }} {{ $invitation->specialty->name_ar }}" data-specialty="{{ $invitation->specialty_id }}" data-status="{{ $invitation->status }}">
                        <td>
                            <div class="facility-doctor-identity is-invited">
                                <span>{{ mb_substr($invitation->name, 0, 1) }}</span>
                                <div><strong>{{ $invitation->name }}</strong><small dir="ltr">{{ $invitation->email }}</small></div>
                            </div>
                        </td>
                        <td><strong>{{ $invitation->specialty->name_ar }}</strong><small>{{ $invitation->doctor_id ? 'طبيب مسجّل في ثيرا' : 'بانتظار إنشاء أو ربط الحساب' }}</small></td>
                        <td>{{ $invitation->role }}</td>
                        <td>—</td>
                        <td>—</td>
                        <td><span class="facility-doctor-status is-{{ $invitation->status }}">{{ $invitationStatusLabel }}</span>@if($invitation->responded_at)<small>{{ $invitation->responded_at->format('Y/m/d H:i') }}</small>@endif</td>
                        <td>
                            <div class="facility-doctor-actions">
                                @if ($invitation->status === App\Models\FacilityDoctorInvitation::STATUS_PENDING)
                                    <form method="POST" action="{{ route('facility.doctor-invitations.destroy', $invitation) }}" data-facility-ajax data-facility-confirm="إلغاء دعوة الطبيب؟" data-facility-confirm-text="سيتم إلغاء دعوة {{ $invitation->name }} ولن يمكن قبولها بعد ذلك.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="is-danger" aria-label="إلغاء دعوة {{ $invitation->name }}" title="إلغاء الدعوة"><span class="material-symbols-outlined">mail_lock</span></button>
                                    </form>
                                @else
                                    <span class="facility-invitation-history-label"><span class="material-symbols-outlined">history</span>محفوظة في السجل</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="facility-doctors-mobile">
            @foreach ($memberships as $membership)
                @php
                    $doctorSpecialty = $membership->doctor->primarySpecialtyAssignment?->specialty;
                    $statusLabel = match ($membership->membership_status) { 'active' => 'عضوية نشطة', 'suspended' => 'متوقفة مؤقتًا', default => 'طلب معلّق' };
                @endphp
                <article data-doctor-record data-search="{{ $membership->doctor->name }} {{ $membership->doctor->email }} {{ $doctorSpecialty?->name_ar }}" data-specialty="{{ $doctorSpecialty?->id ?: 'none' }}" data-status="{{ $membership->membership_status }}">
                    <header><div class="facility-doctor-identity"><span>{{ mb_substr($membership->doctor->name, 0, 1) }}</span><div><strong>{{ $membership->doctor->name }}</strong><small dir="ltr">{{ $membership->doctor->email }}</small></div></div><span class="facility-doctor-status is-{{ $membership->membership_status }}">{{ $statusLabel }}</span></header>
                    <dl><div><dt>التخصص</dt><dd>{{ $doctorSpecialty?->name_ar ?: 'غير محدد' }}</dd></div><div><dt>الدور</dt><dd>{{ $membership->role }}</dd></div><div><dt>الخدمات النشطة</dt><dd>{{ $membership->active_services_count }}</dd></div><div><dt>سعة THERA</dt><dd>{{ $membership->schedule?->is_active ? $membership->schedule->daily_capacity.' موعد' : 'غير محددة' }}</dd></div></dl>
                    <footer>
                        <a href="{{ route('facility.doctors.show', $membership) }}" class="facility-secondary-button"><span class="material-symbols-outlined">manage_accounts</span>تفاصيل العضوية</a>
                        <button type="button" class="facility-secondary-button" data-doctor-membership-edit data-facility-modal-open="doctor-membership-modal" data-action="{{ route('facility.doctors.update', $membership) }}" data-name="{{ $membership->doctor->name }}" data-role="{{ $membership->role }}" data-status="{{ $membership->membership_status === 'pending' ? 'active' : $membership->membership_status }}"><span class="material-symbols-outlined">settings</span>تعديل العضوية</button>
                    </footer>
                </article>
            @endforeach
            @foreach ($invitations as $invitation)
                @php
                    $invitationStatusLabel = match ($invitation->status) {
                        App\Models\FacilityDoctorInvitation::STATUS_REJECTED => 'رفضها الطبيب',
                        App\Models\FacilityDoctorInvitation::STATUS_CANCELLED => 'ملغاة من المركز',
                        default => 'دعوة معلّقة',
                    };
                @endphp
                <article data-doctor-record data-search="{{ $invitation->name }} {{ $invitation->email }} {{ $invitation->specialty->name_ar }}" data-specialty="{{ $invitation->specialty_id }}" data-status="{{ $invitation->status }}">
                    <header><div class="facility-doctor-identity is-invited"><span>{{ mb_substr($invitation->name, 0, 1) }}</span><div><strong>{{ $invitation->name }}</strong><small dir="ltr">{{ $invitation->email }}</small></div></div><span class="facility-doctor-status is-{{ $invitation->status }}">{{ $invitationStatusLabel }}</span></header>
                    <dl><div><dt>التخصص</dt><dd>{{ $invitation->specialty->name_ar }}</dd></div><div><dt>الدور</dt><dd>{{ $invitation->role }}</dd></div><div><dt>الخدمات</dt><dd>—</dd></div><div><dt>سعة THERA</dt><dd>—</dd></div></dl>
                    <footer>@if($invitation->status === App\Models\FacilityDoctorInvitation::STATUS_PENDING)<form method="POST" action="{{ route('facility.doctor-invitations.destroy', $invitation) }}" data-facility-ajax data-facility-confirm="إلغاء دعوة الطبيب؟" data-facility-confirm-text="سيتم إلغاء دعوة {{ $invitation->name }} ولن يمكن قبولها بعد ذلك.">@csrf @method('DELETE')<button type="submit" class="facility-secondary-button is-danger"><span class="material-symbols-outlined">mail_lock</span>إلغاء الدعوة</button></form>@else<span class="facility-invitation-history-label"><span class="material-symbols-outlined">history</span>محفوظة في سجل الدعوات</span>@endif</footer>
                </article>
            @endforeach
        </div>

        <div id="facility-doctors-empty" class="facility-doctors-empty" @if ($counts['total'] > 0) hidden @endif>
            <span class="material-symbols-outlined">person_search</span>
            <strong>لا توجد نتائج مطابقة</strong>
            <p>جرّب تعديل البحث أو إعادة ضبط الفلاتر، أو ابدأ بدعوة طبيب جديد.</p>
        </div>
    </section>
</main>

<div id="doctor-invitation-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-invitation-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-invitation-title">دعوة طبيب للانضمام</h2><p>اختر طبيبًا مسجّلًا أو أدخل بيانات طبيب جديد. لا تُفعّل العضوية قبل موافقته.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-doctor-invitation-form" method="POST" action="{{ route('facility.doctor-invitations.store') }}" data-facility-ajax>
            @csrf
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full">
                    <label for="invitation-doctor-id">البحث عن طبيب مسجّل في ثيرا</label>
                    <select id="invitation-doctor-id" name="doctor_id" data-placeholder="ابحث بالاسم أو البريد الإلكتروني">
                        <option value="">إدخال طبيب غير مسجّل</option>
                        @foreach ($availableDoctors as $doctor)
                            <option value="{{ $doctor->id }}" data-name="{{ $doctor->name }}" data-email="{{ $doctor->email }}" data-specialty="{{ $doctor->primarySpecialtyAssignment?->specialty_id }}">{{ $doctor->name }} — {{ $doctor->email }}@if($doctor->primarySpecialtyAssignment?->specialty) — {{ $doctor->primarySpecialtyAssignment->specialty->name_ar }}@endif</option>
                        @endforeach
                    </select>
                    <small class="facility-field-help">إذا لم يكن الطبيب مسجّلًا، اترك الاختيار فارغًا وأدخل بياناته أدناه.</small>
                </div>
                <div id="invitation-manual-doctor-fields" class="facility-manual-doctor-fields facility-form-full">
                    <div><label for="invitation-doctor-name">اسم الطبيب *</label><input id="invitation-doctor-name" name="name" maxlength="150" required placeholder="د. اسم الطبيب"></div>
                    <div><label for="invitation-doctor-email">البريد الإلكتروني *</label><input id="invitation-doctor-email" name="email" type="email" maxlength="255" required dir="ltr" placeholder="doctor@example.com"></div>
                </div>
                <div id="invitation-selected-doctor-note" class="facility-selected-doctor-note facility-form-full" hidden>
                    <span class="material-symbols-outlined">verified_user</span>
                    <div><strong id="invitation-selected-doctor-name"></strong><small id="invitation-selected-doctor-email" dir="ltr"></small><p>سيتم اعتماد الاسم والبريد والتخصص الأساسي من حساب الطبيب، وإضافة التخصص للمركز تلقائيًا إن لم يكن موجودًا.</p></div>
                </div>
                <div><label for="invitation-specialty-id">التخصص داخل المركز *</label><select id="invitation-specialty-id" name="specialty_id" required><option value="">اختر التخصص</option>@foreach ($invitationSpecialties as $specialty)<option value="{{ $specialty->id }}">{{ $specialty->name_ar }}@unless($facilitySpecialties->contains('id', $specialty->id)) — تخصص الطبيب@endunless</option>@endforeach</select></div>
                <div><label for="invitation-role">الدور داخل المركز *</label><select id="invitation-role" name="role" required><option value="طبيب معالج">طبيب معالج</option><option value="طبيب زائر">طبيب زائر</option></select></div>
                <div class="facility-doctor-invitation-note facility-form-full"><span class="material-symbols-outlined">shield_person</span><p>الدعوة تربط الطبيب بالمركز فقط؛ ملفه المهني والتحقق منه مستقلان، ولا تمنح موظفي المركز صلاحيات سريرية.</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">send</span>إنشاء الدعوة</button></footer>
        </form>
    </section>
</div>

<div id="doctor-membership-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-membership-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card">
        <header><div><h2 id="doctor-membership-title">تعديل عضوية الطبيب</h2><p id="doctor-membership-subtitle">تعديل الدور والحالة التشغيلية داخل المركز.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-doctor-membership-form" method="POST" action="" data-facility-ajax>
            @csrf
            @method('PATCH')
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div><label for="doctor-membership-role">الدور داخل المركز *</label><select id="doctor-membership-role" name="role" required><option value="طبيب معالج">طبيب معالج</option><option value="طبيب زائر">طبيب زائر</option></select></div>
                <div><label for="doctor-membership-status">حالة العضوية *</label><select id="doctor-membership-status" name="membership_status" required><option value="active">عضوية نشطة</option><option value="suspended">متوقفة مؤقتًا</option></select></div>
                <div class="facility-doctor-invitation-note facility-form-full"><span class="material-symbols-outlined">info</span><p>إيقاف العضوية يمنع الحجوزات الجديدة، لكنه لا يحذف المواعيد أو المستندات أو التسويات السابقة.</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button">حفظ التغييرات</button></footer>
        </form>
    </section>
</div>
</body>
</html>
