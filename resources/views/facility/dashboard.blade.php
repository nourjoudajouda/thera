<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>لوحة المركز الطبي - THERA</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-dashboard-main">
    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    <section class="facility-welcome" aria-label="الترحيب">
        <div>
            <h1>صباح الخير، {{ $facilityUser->name }}</h1>
            <p>إليك ملخص العمل اليوم في {{ $facility->name }} <span>•</span> {{ $counts['appointments'] }} موعد اليوم</p>
        </div>
        <div class="facility-date"><span class="material-symbols-outlined">calendar_today</span>{{ $today->locale('ar')->translatedFormat('l، j F Y') }}</div>
    </section>

    <section class="facility-summary" aria-labelledby="facility-summary-title">
        <header class="facility-section-heading">
            <h2 id="facility-summary-title">ملخص اليوم</h2>
            <span>بيانات مباشرة من تشغيل المركز</span>
        </header>
        <div class="facility-metrics">
            <article class="facility-metric is-blue"><div class="facility-metric-top"><span>مواعيد اليوم</span><span class="material-symbols-outlined">calendar_month</span></div><strong>{{ $counts['appointments'] }}</strong><small>لجميع أطباء المركز</small></article>
            <article class="facility-metric is-amber"><div class="facility-metric-top"><span>الأطباء العاملون</span><span class="material-symbols-outlined">stethoscope</span></div><strong>{{ $counts['doctors'] }} <small>/ {{ $counts['doctors_total'] }}</small></strong><small>عضويات نشطة في المركز</small></article>
            <article class="facility-metric is-emerald"><div class="facility-metric-top"><span>السعة المتاحة</span><span class="material-symbols-outlined">schedule</span></div><strong>—</strong><small>تظهر بعد إعداد الجداول والخدمات</small></article>
            <article class="facility-metric is-violet"><div class="facility-metric-top"><span>المرضى المتوقعون</span><span class="material-symbols-outlined">groups</span></div><strong>{{ $counts['expected'] }}</strong><small>المواعيد غير الملغاة</small></article>
            <article class="facility-metric is-cyan"><div class="facility-metric-top"><span>الزيارات المكتملة</span><span class="material-symbols-outlined">how_to_reg</span></div><strong>{{ $counts['completed'] }}</strong><small>تم إنهاؤها اليوم</small></article>
        </div>
    </section>

    <div class="facility-dashboard-grid">
        <section class="facility-panel facility-patient-panel">
            <header>
                <div class="facility-panel-title"><h2>حركة المرضى اليوم</h2><p>آخر المواعيد وحالة وصول المرضى</p></div>
                <div class="facility-panel-actions"><button type="button" disabled><span class="material-symbols-outlined">qr_code_scanner</span>تسجيل وصول</button><button type="button" class="is-primary" disabled><span class="material-symbols-outlined">add</span>حجز موعد</button></div>
            </header>
            <div class="facility-table-wrap">
                <table>
                    <thead><tr><th>المريض</th><th>الطبيب</th><th>الوقت</th><th>حالة التشغيل</th><th>إجراء</th></tr></thead>
                    <tbody>
                    @forelse ($upcomingAppointments as $appointment)
                        @php
                            $operationLabel = $appointment->status === 'completed' ? 'انتهت الزيارة' : ($appointment->arrived_at ? 'سجّل الوصول' : 'مؤكد · لم يصل');
                            $operationTone = $appointment->status === 'completed' ? 'is-complete' : ($appointment->arrived_at ? 'is-arrived' : 'is-pending');
                            $paymentLabel = match ($appointment->paymentStatus()) {
                                'paid' => 'التحصيل: مكتمل',
                                'partial' => 'التحصيل: جزئي',
                                default => 'التحصيل: غير مدفوع',
                            };
                        @endphp
                        <tr>
                            <td><strong>{{ $appointment->patient_name }}</strong><small>{{ $appointment->patient_phone }}</small></td>
                            <td><strong>{{ $appointment->doctorFacility->doctor->name }}</strong><small>{{ $appointment->service_name }}</small></td>
                            <td><strong dir="ltr">{{ $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('H:i') }}</strong></td>
                            <td><span class="facility-operation-status {{ $operationTone }}">{{ $operationLabel }}</span><small>{{ $paymentLabel }}</small></td>
                            <td><span class="facility-row-action" aria-disabled="true">التفاصيل<span class="material-symbols-outlined">chevron_left</span></span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="facility-empty-state"><span class="material-symbols-outlined">event_available</span><strong>لا توجد مواعيد للمركز اليوم</strong><small>ستظهر المواعيد هنا بعد ربط الأطباء والخدمات والحجز.</small></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <footer class="facility-panel-footer"><span>عرض {{ $upcomingAppointments->count() }} مواعيد حديثة</span><span aria-disabled="true">عرض كل المواعيد<span class="material-symbols-outlined">chevron_left</span></span></footer>
        </section>

        <aside class="facility-dashboard-aside">
            <section class="facility-panel facility-alerts-panel">
                <header><div class="facility-panel-title"><h2>تنبيهات تحتاج متابعة</h2><p>الأهم فقط، بدون تشتيت</p></div><span class="facility-alert-count">{{ (! $facility->profile_completed_at ? 1 : 0) + ($counts['waiting'] > 0 ? 1 : 0) }} تنبيهات</span></header>
                <div class="facility-alerts-list">
                    @if (! $facility->profile_completed_at)
                        <article class="facility-dashboard-alert is-amber"><span class="material-symbols-outlined">domain_add</span><div><strong>ملف المركز بحاجة للاستكمال</strong><p>أكمل بيانات المنشأة قبل تفعيل وحدات التشغيل.</p><a href="{{ route('facility.onboarding.profile.edit') }}">متابعة الإعداد</a></div></article>
                    @endif
                    @if ($counts['waiting'] > 0)
                        <article class="facility-dashboard-alert is-blue"><span class="material-symbols-outlined">schedule</span><div><strong>مرضى على قائمة الانتظار</strong><p>{{ $counts['waiting'] }} مرضى سجّلوا الوصول ويحتاجون متابعة الاستقبال.</p><small>اليوم</small></div></article>
                    @endif
                    @if ($facility->profile_completed_at && $counts['waiting'] === 0)
                        <div class="facility-alerts-empty"><span class="material-symbols-outlined">task_alt</span><strong>لا توجد تنبيهات عاجلة</strong><small>ستظهر هنا الحالات التي تحتاج متابعة.</small></div>
                    @endif
                </div>
            </section>

            <section class="facility-panel facility-compact-actions">
                <h2>إجراءات سريعة</h2>
                <div><span aria-disabled="true"><span class="material-symbols-outlined">calendar_add_on</span>موعد جديد</span><span aria-disabled="true"><span class="material-symbols-outlined">qr_code_scanner</span>تأكيد الوصول</span><a href="{{ route('facility.onboarding.profile.edit') }}"><span class="material-symbols-outlined">settings</span>إعدادات المنشأة</a></div>
            </section>
        </aside>
    </div>
</main>
</body>
</html>
