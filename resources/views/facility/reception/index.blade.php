<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>الاستقبال والانتظار - THERA</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-reception.css') }}">
    <script src="{{ asset('js/facility-reception.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-reception-page">
    <nav class="facility-breadcrumb" aria-label="مسار الصفحة"><a href="{{ route('facility.dashboard') }}">الرئيسية</a><span class="material-symbols-outlined">chevron_left</span><span>الاستقبال والانتظار</span></nav>

    <section class="fq-heading" aria-labelledby="facility-reception-title">
        <div><p class="fq-eyebrow">العمل اليومي</p><h1 id="facility-reception-title">الاستقبال وقائمة الانتظار</h1><p>تابع مواعيد اليوم، سجّل الوصول، واعرض حالة الانتظار دون الوصول إلى السجل الطبي السريري.</p></div>
        <div class="fq-date"><span class="material-symbols-outlined">calendar_today</span><div><small>تاريخ التشغيل</small><strong class="font-num">{{ $day->format('Y/m/d') }}</strong></div></div>
    </section>

    <section class="fq-metrics" aria-label="ملخص حركة الاستقبال">
        @foreach([
            ['expected', 'المواعيد المتوقعة', 'calendar_month', 'blue'],
            ['arrived', 'سُجل وصولهم', 'how_to_reg', 'green'],
            ['waiting', 'في الانتظار', 'hourglass_top', 'amber'],
            ['in_visit', 'داخل الزيارة', 'stethoscope', 'purple'],
            ['completed', 'زيارات مكتملة', 'task_alt', 'slate'],
        ] as [$key, $label, $icon, $tone])
            <article class="fq-metric fq-{{ $tone }}"><div><small>{{ $label }}</small><strong class="font-num">{{ $summary[$key] }}</strong></div><span class="material-symbols-outlined">{{ $icon }}</span></article>
        @endforeach
    </section>

    <div class="fq-layout">
        <section class="fq-panel" aria-labelledby="facility-reception-list-title">
            <header class="fq-panel-head"><div><h2 id="facility-reception-list-title">مواعيد الاستقبال</h2><p>المواعيد مرتبة تشغيليًا حسب حالة الانتظار ثم وقت الوصول أو الموعد، دون تعديل يدوي للدور.</p></div><span class="fq-count">{{ $appointments->count() }} مواعيد</span></header>

            <form class="fq-filters" method="GET" action="{{ route('facility.reception.index') }}" role="search" data-facility-reception-filters>
                <label class="fq-search"><span class="material-symbols-outlined">search</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="المريض، الهاتف أو رقم الموعد..." aria-label="بحث مواعيد الاستقبال" autocomplete="off"></label>
                <select name="doctor_facility_id" aria-label="التصفية حسب الطبيب"><option value="">كل الأطباء</option>@foreach($memberships as $membership)<option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }}</option>@endforeach</select>
                <select name="state" aria-label="التصفية حسب حالة الانتظار"><option value="">كل الحالات</option>@foreach($states as $value => $label)<option value="{{ $value }}" @selected(($filters['state'] ?? null) === $value)>{{ $label }}</option>@endforeach</select>
                <button type="button" class="fq-reset" data-facility-reception-reset title="إعادة ضبط الفلاتر" aria-label="إعادة ضبط الفلاتر"><span class="material-symbols-outlined">refresh</span></button>
            </form>

            @if($appointments->isEmpty())
                <div class="fq-empty"><span class="material-symbols-outlined">event_busy</span><strong>لا توجد مواعيد مطابقة</strong><p>غيّر التاريخ أو الفلاتر، أو أضف موعدًا من صفحة المواعيد.</p><a href="{{ route('facility.appointments.index', ['date' => $day->toDateString()]) }}">فتح المواعيد</a></div>
            @else
                <div class="fq-table-wrap"><table class="fq-table"><thead><tr><th>المريض / الحجز</th><th>الطبيب</th><th>الموعد</th><th>الوصول</th><th>التحصيل</th><th>الحالة</th><th>الإجراء</th></tr></thead><tbody>@foreach($appointments as $appointment)@include('facility.reception.partials.row', ['mobile' => false])@endforeach</tbody></table></div>
                <div class="fq-mobile-list">@foreach($appointments as $appointment)@include('facility.reception.partials.row', ['mobile' => true])@endforeach</div>
            @endif

            <footer class="fq-panel-foot"><span>تظهر البيانات التشغيلية فقط حسب صلاحيات الموظف.</span><span class="font-num">{{ $appointments->count() }} / {{ $summary['expected'] }}</span></footer>
        </section>

        <aside class="fq-side" aria-label="ملخص قوائم الأطباء">
            <section class="fq-panel fq-doctors"><header class="fq-panel-head"><div><h2>قوائم الأطباء</h2><p>عدد المرضى الموجودين حاليًا لكل طبيب.</p></div><span class="material-symbols-outlined fq-panel-icon">groups</span></header><div class="fq-doctor-list">
                @forelse($doctorQueues as $queue)
                    <article><span class="fq-doctor-avatar">{{ mb_substr($queue['membership']->doctor->name, 0, 1) }}</span><div><strong>{{ $queue['membership']->doctor->name }}</strong><small>{{ $queue['membership']->specialty?->name_ar ?? 'طبيب المركز' }}</small></div><span class="fq-wait-number"><b class="font-num">{{ $queue['waiting'] }}</b> ينتظر</span></article>
                @empty<p class="fq-side-empty">لا توجد عضويات أطباء متاحة لهذا الحساب.</p>@endforelse
            </div></section>
            <section class="fq-note"><span class="material-symbols-outlined">shield_lock</span><div><strong>حدود صلاحية الاستقبال</strong><p>لا تعرض هذه الصفحة التشخيصات أو الوصفات أو التاريخ المرضي. الوصول والاستدعاء لا يغيران حالة الدفع ولا يبدآن زيارة طبية.</p></div></section>
        </aside>
    </div>
</main>

<div id="facility-reception-details-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-reception-details-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card">
        <header><div><h2 id="facility-reception-details-title">تفاصيل الموعد وحالة الانتظار</h2><p>معلومات تشغيلية مسموحة لموظفي المركز فقط.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <div class="facility-onboarding-modal-body"><dl class="fq-details" data-reception-details></dl><div class="fq-privacy"><span class="material-symbols-outlined">verified_user</span><p>السجل الطبي السريري متاح للطبيب المصرح له فقط.</p></div></div>
        <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إغلاق</button></footer>
    </section>
</div>
</body>
</html>
