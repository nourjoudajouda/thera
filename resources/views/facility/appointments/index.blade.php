<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إعادة جدولة المواعيد - THERA</title>
    @include('facility.partials.assets')
    <script src="{{ asset('js/facility-appointments.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-appointments-page">
    <div class="rs-page">
        <nav class="rs-crumb" aria-label="مسار الصفحة">
            <span>المواعيد</span>
            <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
            <strong>إعادة الجدولة</strong>
        </nav>

        <section class="rs-heading">
            <div>
                <h1>إعادة جدولة المواعيد</h1>
                <p>راجع المواعيد النشطة، واختر وقتًا بديلًا بحسب جدول الطبيب وسعة حجوزات THERA.</p>
            </div>
            @if($bookableServices->isNotEmpty())
                <button type="button" class="rs-btn primary" data-appointment-create data-facility-modal-open="facility-appointment-create-modal">
                    <span class="material-symbols-outlined">add</span>
                    موعد جديد
                </button>
            @endif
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

        <section class="rs-stats" aria-label="ملخص المواعيد">
            <article class="rs-stat blue"><div><strong>{{ $summary['total'] }}</strong><small>إجمالي المواعيد</small></div><span class="rs-stat-ic material-symbols-outlined">calendar_month</span></article>
            <article class="rs-stat amber"><div><strong>{{ $summary['reschedulable'] }}</strong><small>قابلة لإعادة الجدولة</small></div><span class="rs-stat-ic material-symbols-outlined">edit_calendar</span></article>
            <article class="rs-stat green"><div><strong>{{ $summary['rescheduled'] }}</strong><small>أعيدت جدولتها</small></div><span class="rs-stat-ic material-symbols-outlined">event_repeat</span></article>
            <article class="rs-stat purple"><div><strong>{{ $summary['arrived_or_completed'] }}</strong><small>وصلت / مكتملة</small></div><span class="rs-stat-ic material-symbols-outlined">how_to_reg</span></article>
            <article class="rs-stat cyan"><div><strong>{{ $summary['today'] }}</strong><small>مواعيد اليوم</small></div><span class="rs-stat-ic material-symbols-outlined">today</span></article>
        </section>

        <section class="rs-card" aria-labelledby="facility-appointments-list-title">
            <header class="rs-card-head">
                <div>
                    <h2 id="facility-appointments-list-title">مواعيد المركز الطبي</h2>
                    <p>اختر موعدًا مؤكدًا وقادمًا لتغيير تاريخه أو وقته دون التأثير على ملفه السريري.</p>
                </div>
                <span class="rs-count">{{ $appointments->total() }} مواعيد</span>
            </header>

            <form class="rs-filters" method="GET" action="{{ route('facility.appointments.index') }}" role="search" data-facility-appointment-filters>
                <label class="rs-search">
                    <span class="material-symbols-outlined" aria-hidden="true">search</span>
                    <input class="rs-input" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" aria-label="بحث المواعيد" placeholder="ابحث بالمريض أو رقم الحجز..." autocomplete="off">
                </label>
                <input class="rs-input" type="date" name="date" value="{{ $filters['date'] ?? '' }}" aria-label="التصفية حسب التاريخ" title="تاريخ الموعد">
                <select class="rs-input" name="doctor_facility_id" aria-label="التصفية حسب الطبيب">
                    <option value="">كل الأطباء</option>
                    @foreach($memberships as $membership)
                        <option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }}</option>
                    @endforeach
                </select>
                <select class="rs-input" name="status" aria-label="التصفية حسب حالة الموعد">
                    <option value="">كل الحالات</option>
                    <option value="confirmed" @selected(($filters['status'] ?? null) === 'confirmed')>مؤكد</option>
                    <option value="rescheduled" @selected(($filters['status'] ?? null) === 'rescheduled')>أعيدت جدولته</option>
                    <option value="completed" @selected(($filters['status'] ?? null) === 'completed')>مكتمل</option>
                    <option value="cancelled" @selected(($filters['status'] ?? null) === 'cancelled')>ملغى</option>
                    <option value="no_show" @selected(($filters['status'] ?? null) === 'no_show')>لم يحضر</option>
                </select>
                <select class="rs-input" name="arrival" aria-label="التصفية حسب الوصول">
                    <option value="">الكل</option>
                    <option value="arrived" @selected(($filters['arrival'] ?? null) === 'arrived')>وصل</option>
                    <option value="not_arrived" @selected(($filters['arrival'] ?? null) === 'not_arrived')>لم يصل</option>
                </select>
                <button class="rs-reset" type="button" data-appointment-filters-reset aria-label="إعادة ضبط جميع الفلاتر" title="إعادة ضبط جميع الفلاتر">
                    <span class="material-symbols-outlined">refresh</span>
                </button>
            </form>

            @if($appointments->isEmpty())
                <div class="rs-empty">
                    <span class="material-symbols-outlined">event_note</span>
                    <strong>لا توجد مواعيد مطابقة</strong>
                    يمكنك تغيير البحث أو إعادة ضبط الفلاتر.
                </div>
            @else
                <div class="rs-table-wrap">
                    <table class="rs-table">
                        <thead><tr><th>المريض / رقم الحجز</th><th>الطبيب</th><th>موعد الزيارة</th><th>الخدمة</th><th>الحالة</th><th>الإجراء</th></tr></thead>
                        <tbody>
                        @foreach($appointments as $appointment)
                            @include('facility.appointments.partials.row', ['mobile' => false])
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="rs-mobile">
                    @foreach($appointments as $appointment)
                        @include('facility.appointments.partials.row', ['mobile' => true])
                    @endforeach
                </div>
            @endif

            <footer class="rs-card-footer">
                <span>عرض {{ $appointments->count() }} من {{ $appointments->total() }} مواعيد</span>
                @if($appointments->hasPages())
                    <nav class="rs-pagination" aria-label="صفحات المواعيد" data-facility-appointment-pagination>
                        @if($appointments->onFirstPage())<span class="is-disabled">السابق</span>@else<a href="{{ $appointments->previousPageUrl() }}">السابق</a>@endif
                        <span>{{ $appointments->currentPage() }} / {{ $appointments->lastPage() }}</span>
                        @if($appointments->hasMorePages())<a href="{{ $appointments->nextPageUrl() }}">التالي</a>@else<span class="is-disabled">التالي</span>@endif
                    </nav>
                @else
                    <span>التوفر والسعة يتحقق منهما النظام لحظة الحفظ.</span>
                @endif
            </footer>
        </section>

        <aside class="rs-note">
            <span class="material-symbols-outlined">info</span>
            <div><strong>مهم عند إعادة الجدولة</strong><p>يعيد النظام التحقق من توفر الموعد وقت التأكيد، ويمنع الحجز المزدوج، ويحفظ سبب التغيير ويرسل إشعارًا للطبيب. لا تنفذ هذه الصفحة أي تحصيل مالي.</p></div>
        </aside>
    </div>
</main>

<div id="facility-appointment-create-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-appointment-create-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-appointment-create-title">إنشاء موعد للمريض</h2><p>تحقق أولًا من هوية المريض ورقم هاتفه، ثم اختر وقتًا متاحًا من جدول الطبيب.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form method="POST" action="{{ route('facility.appointments.store') }}" data-facility-ajax data-appointment-form data-availability-url="{{ route('facility.appointments.availability') }}" data-patient-lookup-url="{{ route('facility.appointments.patient-lookup') }}">
            @csrf
            <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full"><label for="appointment-create-service">الطبيب والخدمة *</label><select id="appointment-create-service" name="doctor_service_id" required data-appointment-service><option value="">اختر الطبيب والخدمة</option>@foreach($bookableServices as $service)<option value="{{ $service->id }}">{{ $service->doctorFacility->doctor->name }} — {{ $service->name }} — {{ App\Models\DoctorAppointment::formatMoney($service->price_minor, $service->currency) }} {{ $service->currency }}</option>@endforeach</select></div>
                <div><label for="appointment-create-date">التاريخ *</label><input id="appointment-create-date" type="date" name="date" min="{{ $today }}" max="{{ $maxDate }}" value="{{ $day->lessThan(now(config('thera.schedule_timezone'))->startOfDay()) ? $today : $day->toDateString() }}" required data-appointment-date></div>
                <div><label for="appointment-create-time">الوقت المتاح *</label><select id="appointment-create-time" name="time" required data-appointment-time disabled><option value="">اختر الخدمة والتاريخ أولًا</option></select></div>
                <div class="facility-appointment-slot-note facility-form-full" data-appointment-availability-note><span class="material-symbols-outlined">info</span><p>تظهر الأوقات وفق دوام الطبيب والاستراحات ومدة الخدمة والسعة والحجوزات القائمة.</p></div>
                <div><label for="appointment-patient-name">اسم المريض *</label><input id="appointment-patient-name" name="patient_name" maxlength="150" required autocomplete="name" placeholder="الاسم كما في الهوية"></div>
                <div><label for="appointment-patient-phone">رقم الهاتف *</label><input id="appointment-patient-phone" name="patient_phone" maxlength="16" required inputmode="tel" dir="ltr" placeholder="+962790000000" data-appointment-patient-phone></div>
                <div class="facility-appointment-patient-lookup facility-form-full" data-appointment-patient-lookup hidden><span class="material-symbols-outlined">person_search</span><p></p></div>
                <div class="facility-form-full"><label for="appointment-create-notes">ملاحظات الحجز</label><textarea id="appointment-create-notes" name="notes" rows="3" maxlength="1000" placeholder="ملاحظة تشغيلية يطّلع عليها الطبيب عند الحاجة"></textarea></div>
                <div class="facility-appointment-privacy-note facility-form-full"><span class="material-symbols-outlined">shield_lock</span><p>هذا النموذج ينشئ الحجز فقط. لا يمنح موظف الاستقبال وصولًا إلى التاريخ أو المستندات الطبية.</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">event_available</span>تأكيد الموعد</button></footer>
        </form>
    </section>
</div>

<div id="facility-appointment-edit-modal" class="facility-onboarding-modal rs-reschedule-modal" role="dialog" aria-modal="true" aria-labelledby="facility-appointment-edit-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-appointment-edit-title">إعادة جدولة موعد</h2><p>حدد تاريخًا ووقتًا بديلين، ثم راجع التغيير قبل التأكيد.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-appointment-edit-form" method="POST" action="" data-facility-ajax data-appointment-form data-availability-url="{{ route('facility.appointments.availability') }}">
            @csrf @method('PUT')
            <input type="hidden" name="revision" value="" data-appointment-revision>
            <input type="hidden" value="" data-appointment-id>
            <input type="hidden" name="doctor_service_id" value="" data-appointment-service>
            <input type="hidden" name="time" value="" data-appointment-time>
            <input type="hidden" name="notes" value="">
            <div class="facility-onboarding-modal-body">
                <div class="rs-detail-band">
                    <div><small>المريض ورقم الحجز</small><strong data-appointment-patient></strong></div>
                    <div><small>الموعد الحالي</small><strong data-appointment-current></strong></div>
                    <div><small>الطبيب والخدمة</small><strong data-appointment-doctor-service></strong></div>
                    <div><small>حالة الموعد</small><strong data-appointment-status-label></strong></div>
                </div>
                <div class="rs-picker-area">
                    <div><label class="rs-label" for="appointment-edit-date">التاريخ الجديد</label><input class="rs-input" id="appointment-edit-date" type="date" name="date" min="{{ $today }}" max="{{ $maxDate }}" required data-appointment-date><p class="rs-help">المواعيد المتاحة تتبع جدول الطبيب الفعلي.</p></div>
                    <div><label class="rs-label">الطبيب</label><div class="rs-fixed-doctor" data-appointment-doctor></div><p class="rs-help">تغيير الطبيب يتم من مسار حجز منفصل.</p></div>
                </div>
                <div class="rs-availability-note" data-appointment-availability-note><span class="material-symbols-outlined">info</span><p>سيعاد التحقق من السعة عند التأكيد.</p></div>
                <label class="rs-label">اختر الوقت البديل</label>
                <div class="rs-slots" data-appointment-slots><div class="rs-slots-empty">اختر التاريخ لعرض الأوقات المتاحة.</div></div>
                <div class="rs-review no-slot" data-appointment-review>
                    <div><small>الموعد السابق</small><b data-appointment-old-summary>—</b></div>
                    <div><small>الموعد الجديد</small><b data-appointment-new-summary>لم يتم الاختيار بعد</b></div>
                </div>
                <div class="rs-reason-field"><label class="rs-label" for="appointment-edit-reason">سبب إعادة الجدولة *</label><textarea id="appointment-edit-reason" name="reason" rows="2" maxlength="500" required placeholder="اكتب السبب الذي سيُحفظ في سجل الموعد"></textarea></div>
                <label class="rs-check"><input type="checkbox" data-appointment-acknowledge><span>راجعت بيانات الموعد وأتفهم أن التغيير سيُسجّل في سجل الموعد، مع إرسال إشعار للطبيب.</span></label>
            </div>
            <footer><button type="button" class="rs-btn" data-facility-modal-close>إغلاق</button><button type="submit" class="rs-btn primary" data-appointment-reschedule-submit disabled>تأكيد إعادة الجدولة <span class="material-symbols-outlined">arrow_back</span></button></footer>
        </form>
    </section>
</div>

<div id="facility-appointment-status-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-appointment-status-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card">
        <header><div><h2 id="facility-appointment-status-title">تحديث حالة الموعد</h2><p id="facility-appointment-status-subtitle">سيبقى الموعد محفوظًا في السجل مع السبب.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-appointment-status-form" method="POST" action="" data-facility-ajax>
            @csrf @method('PATCH')
            <input type="hidden" name="action" value="">
            <input type="hidden" name="revision" value="">
            <div class="facility-onboarding-modal-body"><label for="facility-appointment-status-reason">السبب *</label><textarea id="facility-appointment-status-reason" name="reason" rows="4" maxlength="500" required placeholder="اكتب السبب بوضوح"></textarea><div class="facility-appointment-warning"><span class="material-symbols-outlined">history</span><p>لن يُحذف الموعد. ستتغير حالته ويُحفظ السبب ويصل إشعار للطبيب.</p></div></div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>تراجع</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">check</span><span data-status-submit-label>تأكيد</span></button></footer>
        </form>
    </section>
</div>
</body>
</html>
