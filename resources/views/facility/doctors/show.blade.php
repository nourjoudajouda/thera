<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تفاصيل عضوية الطبيب - THERA</title>
    @include('facility.partials.assets')
    <script src="{{ asset('js/facility-doctor-membership.js') }}" defer></script>
    <script src="{{ asset('js/facility-doctor-schedule.js') }}" defer></script>
    <script src="{{ asset('js/facility-doctor-staff.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

@php
    $membershipStatusLabel = match ($membership->membership_status) {
        App\Models\DoctorFacility::STATUS_ACTIVE => 'عضوية نشطة',
        App\Models\DoctorFacility::STATUS_SUSPENDED => 'متوقفة مؤقتًا',
        App\Models\DoctorFacility::STATUS_REJECTED => 'مرفوضة',
        default => 'بانتظار القبول',
    };
    $isConfigurable = in_array($membership->membership_status, [App\Models\DoctorFacility::STATUS_ACTIVE, App\Models\DoctorFacility::STATUS_SUSPENDED], true);
    $activeServicesCount = $membership->services->where('is_active', true)->count();
    $hasOperationalSchedule = (bool) $membership->schedule?->is_active
        && $membership->schedule->daily_capacity > 0
        && $scheduleSummary['days'] > 0;
    $isBookingReady = $canActivateServices && $activeServicesCount > 0 && $hasOperationalSchedule;
@endphp

<main class="facility-main facility-membership-page">
    <nav class="facility-breadcrumb" aria-label="مسار الصفحة">
        <a href="{{ route('facility.dashboard') }}">الرئيسية</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <a href="{{ route('facility.doctors.index') }}">الأطباء</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>تفاصيل العضوية</strong>
    </nav>

    <section class="facility-membership-heading">
        <div>
            <span class="facility-doctors-eyebrow">إدارة المركز</span>
            <h1>تفاصيل عضوية الطبيب</h1>
            <p>إعدادات ارتباط الطبيب بالمركز الطبي، دون تعديل ملفه المهني أو السجل الطبي.</p>
        </div>
        <a href="{{ route('facility.doctors.index') }}" class="facility-secondary-button">
            <span class="material-symbols-outlined">arrow_forward</span>
            العودة للأطباء
        </a>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    <section class="facility-membership-hero" aria-label="بيانات الطبيب">
        <div class="facility-membership-identity">
            <span class="facility-membership-avatar">{{ mb_substr($membership->doctor->name, 0, 1) }}</span>
            <div>
                <div class="facility-membership-name-line">
                    <h2>{{ $membership->doctor->name }}</h2>
                    <span class="facility-doctor-status is-{{ $membership->membership_status }}">{{ $membershipStatusLabel }}</span>
                </div>
                <p><strong>{{ $specialty?->name_ar ?: 'التخصص غير محدد' }}</strong><span></span>{{ $membership->role }}<span></span><b dir="ltr">M-{{ str_pad((string) $membership->id, 6, '0', STR_PAD_LEFT) }}</b></p>
                <small>عضوية تشغيلية تخص هذا المركز فقط، وصلاحياتها منفصلة عن الملف المهني للطبيب.</small>
            </div>
        </div>
        <div class="facility-membership-verification {{ $membership->doctor->verification_status === 'verified' ? 'is-verified' : '' }}">
            <span class="material-symbols-outlined">{{ $membership->doctor->verification_status === 'verified' ? 'verified' : 'pending' }}</span>
            <div><strong>{{ $membership->doctor->verification_status === 'verified' ? 'طبيب موثق' : 'التحقق غير مكتمل' }}</strong><small>{{ $membership->doctor->email }}</small></div>
        </div>
    </section>

    <section class="facility-membership-metrics" aria-label="ملخص العضوية">
        <article><span class="material-symbols-outlined">medical_services</span><div><strong>{{ $membership->services->count() }}</strong><b>الخدمات المرتبطة</b><small>{{ $activeServicesCount }} متاحة للحجز</small></div></article>
        <article><span class="material-symbols-outlined">schedule</span><div><strong>{{ $membership->schedule?->is_active ? $membership->schedule->daily_capacity : 0 }}</strong><b>سعة THERA اليومية</b><small>{{ $membership->schedule?->is_active ? 'موعد في يوم العمل' : 'لم يُضبط الجدول بعد' }}</small></div></article>
        <article><span class="material-symbols-outlined">sell</span><div><strong>{{ $membership->services->where('price_minor', '>', 0)->count() }}</strong><b>خدمات مسعّرة</b><small>بسعر خاص بهذه العضوية</small></div></article>
        <article><span class="material-symbols-outlined">event_available</span><div><strong>{{ $isBookingReady ? 'متاح' : 'غير مكتمل' }}</strong><b>إتاحة الحجز</b><small>بحسب العضوية والخدمات والجدول</small></div></article>
    </section>

    <nav class="facility-membership-tabs" aria-label="أقسام عضوية الطبيب">
        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'summary']) }}" class="{{ $tab === 'summary' ? 'is-active' : '' }}" data-facility-ajax-link><span class="material-symbols-outlined">badge</span>ملخص العضوية</a>
        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']) }}" class="{{ $tab === 'services' ? 'is-active' : '' }}" data-facility-ajax-link><span class="material-symbols-outlined">medical_services</span>الخدمات والأسعار</a>
        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']) }}" class="{{ $tab === 'schedule' ? 'is-active' : '' }}" data-facility-ajax-link><span class="material-symbols-outlined">calendar_month</span>جدول العمل</a>
        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'staff']) }}" class="{{ $tab === 'staff' ? 'is-active' : '' }}" data-facility-ajax-link><span class="material-symbols-outlined">group</span>الموظفون المخوّلون</a>
    </nav>

    @if ($tab === 'summary')
        @include('facility.doctors.partials.summary')
    @elseif ($tab === 'services')
    @unless ($specialty)
        <div class="facility-alert facility-alert-error" role="alert"><span class="material-symbols-outlined">info</span><div><strong>لا يمكن ربط الخدمات الآن</strong><p>حدّد تخصص العضوية أولًا حتى تظهر خدمات كتالوج المركز المطابقة.</p></div></div>
    @endunless

    @unless ($canActivateServices)
        <div class="facility-membership-note" role="note">
            <span class="material-symbols-outlined">info</span>
            <p>يمكن حفظ الخدمات والأسعار متوقفة مؤقتًا، لكن تفعيل الحجز يتطلب عضوية نشطة وطبيبًا موثقًا وتفعيل حجوزات المركز.</p>
        </div>
    @endunless

    <section class="facility-panel facility-membership-services-panel">
        <header class="facility-membership-panel-head">
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">medical_services</span>
                <div><h2>الخدمات والأسعار داخل المركز</h2><p>اختر من كتالوج المركز وحدد السعر والمدة الخاصة بهذا الطبيب.</p></div>
            </div>
            <button type="button" class="facility-primary-button" data-facility-modal-open="doctor-service-create-modal" @disabled(! $isConfigurable || ! $specialty || $catalogServices->isEmpty())>
                <span class="material-symbols-outlined">add</span>
                ربط خدمة
            </button>
        </header>

        @if ($membership->services->isEmpty())
            <div class="facility-membership-empty">
                <span class="material-symbols-outlined">medical_services</span>
                <strong>لم تُربط خدمات بالطبيب بعد</strong>
                <p>{{ $catalogServices->isEmpty() ? 'أضف خدمات مطابقة للتخصص إلى كتالوج المركز أولًا.' : 'ابدأ باختيار خدمة من كتالوج المركز وتحديد سعرها.' }}</p>
            </div>
        @else
            <div class="facility-doctors-table-wrap">
                <table class="facility-doctors-table facility-membership-services-table">
                    <thead><tr><th>الخدمة</th><th>التخصص</th><th>السعر</th><th>المدة</th><th>حالة الحجز</th><th>تعليمات المركز</th><th>الإجراءات</th></tr></thead>
                    <tbody>
                    @foreach ($membership->services as $service)
                        <tr>
                            <td><strong>{{ $service->name }}</strong><small>{{ $service->facility_service_id ? 'مرتبطة بكتالوج المركز' : 'خدمة أنشأها الطبيب' }}</small></td>
                            <td><strong>{{ $service->facilityService?->specialty?->name_ar ?: $specialty?->name_ar ?: 'غير محدد' }}</strong></td>
                            <td><strong dir="ltr">{{ $service->priceForInput() }} {{ $service->currency }}</strong><small>سعر هذه العضوية</small></td>
                            <td><strong>{{ $service->duration_minutes }} دقيقة</strong></td>
                            <td><span class="facility-doctor-status {{ $service->is_active ? 'is-active' : 'is-suspended' }}">{{ $service->is_active ? 'متاحة' : 'متوقفة' }}</span></td>
                            <td><span class="facility-membership-instructions">{{ $service->instructions ?: 'لا توجد تعليمات' }}</span></td>
                            <td>
                                <div class="facility-doctor-actions">
                                    <button type="button" data-doctor-service-edit data-facility-modal-open="doctor-service-edit-modal" data-action="{{ route('facility.doctors.services.update', [$membership, $service]) }}" data-name="{{ $service->name }}" data-price="{{ $service->priceForInput() }}" data-currency="{{ $service->currency }}" data-duration="{{ $service->duration_minutes }}" data-instructions="{{ $service->instructions }}" data-active="{{ $service->is_active ? '1' : '0' }}" aria-label="تعديل {{ $service->name }}" title="تعديل الخدمة"><span class="material-symbols-outlined">edit</span></button>
                                    <form method="POST" action="{{ route('facility.doctors.services.destroy', [$membership, $service]) }}" data-facility-ajax data-facility-confirm="إزالة الخدمة من الطبيب؟" data-facility-confirm-text="سيتم فك ارتباط {{ $service->name }} بهذه العضوية فقط، ولن تُحذف من كتالوج المركز.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="is-danger" aria-label="إزالة {{ $service->name }}" title="إزالة الخدمة"><span class="material-symbols-outlined">link_off</span></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <footer class="facility-membership-panel-footer">
            <span class="material-symbols-outlined">info</span>
            <p>هذه الشاشة لا تنشئ خدمة جديدة للمركز. أنشئ الخدمات من صفحة الخدمات والأسعار، ثم اربط المناسب منها بالطبيب.</p>
            <a href="{{ route('facility.onboarding.services.edit') }}">إدارة كتالوج المركز <span class="material-symbols-outlined">arrow_back</span></a>
        </footer>
    </section>
    @elseif ($tab === 'schedule')
        @include('facility.doctors.partials.schedule')
    @else
        @include('facility.doctors.partials.staff')
    @endif
</main>

<div id="doctor-service-create-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-service-create-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-service-create-title">ربط خدمة بالطبيب</h2><p>الخدمات المتاحة من تخصص {{ $specialty?->name_ar ?: 'الطبيب' }} في كتالوج المركز.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="doctor-service-create-form" method="POST" action="{{ route('facility.doctors.services.store', $membership) }}" data-facility-ajax>
            @csrf
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full"><label for="doctor-service-catalog">الخدمة من كتالوج المركز *</label><select id="doctor-service-catalog" name="facility_service_id" required data-placeholder="ابحث عن الخدمة"><option value="">اختر خدمة</option>@foreach($catalogServices as $catalogService)<option value="{{ $catalogService->id }}" data-price="{{ $catalogService->priceForDisplay() }}" data-duration="{{ $catalogService->duration_minutes }}" data-currency="{{ $catalogService->currency }}" data-notes="{{ $catalogService->notes }}">{{ $catalogService->name }} — {{ $catalogService->priceForDisplay() }} {{ $catalogService->currency }}</option>@endforeach</select></div>
                <div><label for="doctor-service-create-price">سعر الطبيب *</label><div class="facility-membership-money"><input id="doctor-service-create-price" name="price" inputmode="decimal" required placeholder="0.000"><span id="doctor-service-create-currency">JOD</span></div></div>
                <div><label for="doctor-service-create-duration">مدة الموعد *</label><select id="doctor-service-create-duration" name="duration_minutes" required>@foreach([5,10,15,20,30,45,60,90,120] as $duration)<option value="{{ $duration }}" @selected($duration === 30)>{{ $duration }} دقيقة</option>@endforeach</select></div>
                <div class="facility-form-full"><label for="doctor-service-create-instructions">تعليمات خاصة بهذه العضوية</label><textarea id="doctor-service-create-instructions" name="instructions" rows="3" maxlength="500" placeholder="مثال: إحضار التقارير السابقة قبل الموعد"></textarea><small id="doctor-service-catalog-note" class="facility-field-help"></small></div>
                <div class="facility-form-full"><input type="hidden" name="is_active" value="0"><label class="facility-service-active"><input type="checkbox" name="is_active" value="1" @disabled(! $canActivateServices)>متاحة للحجز عبر THERA</label></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button">حفظ الربط</button></footer>
        </form>
    </section>
</div>

<div id="doctor-service-edit-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-service-edit-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-service-edit-title">تعديل خدمة الطبيب</h2><p id="doctor-service-edit-subtitle">تحديث السعر والمدة والحالة التشغيلية.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="doctor-service-edit-form" method="POST" action="" data-facility-ajax>
            @csrf
            @method('PUT')
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div><label for="doctor-service-edit-price">سعر الطبيب *</label><div class="facility-membership-money"><input id="doctor-service-edit-price" name="price" inputmode="decimal" required><span id="doctor-service-edit-currency">JOD</span></div></div>
                <div><label for="doctor-service-edit-duration">مدة الموعد *</label><select id="doctor-service-edit-duration" name="duration_minutes" required>@foreach([5,10,15,20,30,45,60,90,120,180,240] as $duration)<option value="{{ $duration }}">{{ $duration }} دقيقة</option>@endforeach</select></div>
                <div class="facility-form-full"><label for="doctor-service-edit-instructions">تعليمات خاصة بهذه العضوية</label><textarea id="doctor-service-edit-instructions" name="instructions" rows="3" maxlength="500"></textarea></div>
                <div class="facility-form-full"><input type="hidden" name="is_active" value="0"><label class="facility-service-active"><input id="doctor-service-edit-active" type="checkbox" name="is_active" value="1" @disabled(! $canActivateServices)>متاحة للحجز عبر THERA</label></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button">حفظ التغييرات</button></footer>
        </form>
    </section>
</div>
</body>
</html>
