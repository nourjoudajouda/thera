<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('المستندات والطباعة - THERA') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-reception.css') }}">
    <link rel="stylesheet" href="{{ asset('css/facility-documents.css') }}?v={{ filemtime(public_path('css/facility-documents.css')) }}">
    <script src="{{ asset('js/facility-documents.js') }}?v={{ filemtime(public_path('js/facility-documents.js')) }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-documents-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}"><a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a><span class="material-symbols-outlined">chevron_left</span><span>{{ __('المستندات والطباعة') }}</span></nav>

    <section class="fq-heading" aria-labelledby="facility-documents-title">
        <div><p class="fq-eyebrow">{{ __('العمل اليومي') }}</p><h1 id="facility-documents-title">{{ __('المستندات والطباعة') }}</h1><p>{{ __('اعرض واطبع فقط المخرجات التي اعتمدها الطبيب ضمن زيارات هذا المركز، مع تسجيل الموظف والمريض والمستند في سجل التدقيق.') }}</p></div>
        <div class="fd-security"><span class="material-symbols-outlined">verified_user</span><div><small>{{ __('وصول مقيد') }}</small><strong>{{ __('قراءة وطباعة فقط') }}</strong></div></div>
    </section>

    <section class="thera-summary fq-metrics fd-metrics" aria-label="{{ __('ملخص المستندات') }}"><div class="table-responsive" tabindex="0"><table class="thera-data-table thera-summary-table"><thead><tr><th scope="col">{{ __('المؤشر') }}</th><th scope="col">{{ __('القيمة') }}</th></tr></thead><tbody>
        @foreach([
            ['all', __('كل المستندات'), 'folder_open', 'slate', $documents->total()],
            ['visit_summary', __('ملخصات الزيارات'), 'clinical_notes', 'blue', $counts['visit_summary']],
            ['prescription', __('الوصفات الطبية'), 'prescriptions', 'green', $counts['prescription']],
            ['lab_order', __('طلبات المختبر'), 'biotech', 'purple', $counts['lab_order']],
            ['radiology_order', __('طلبات الأشعة'), 'radiology', 'amber', $counts['radiology_order']],
        ] as [$key, $label, $icon, $tone, $count])
            <tr><th scope="row">{{ __($label) }}</th><td><div><strong class="font-num">{{ $count }}</strong></div></td></tr>
        @endforeach
    </tbody></table></div></section>

    <div class="fd-layout">
        <section class="fq-panel fd-catalog" aria-labelledby="facility-documents-list-title">
            <header class="fq-panel-head"><div><h2 id="facility-documents-list-title">{{ __('المستندات المعتمدة') }}</h2><p>{{ __('لا تظهر المسودات أو الإصدارات التي استُبدلت بإصدار تصحيحي أحدث.') }}</p></div><span class="fq-count">{{ $documents->total() }} {{ __('مستند') }}</span></header>

            <form class="fd-filters" method="GET" action="{{ route('facility.documents.index') }}" role="search" data-facility-documents-filters>
                <label class="fq-search"><span class="material-symbols-outlined">search</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="{{ __('المريض، الهاتف أو رقم المرجع...') }}" aria-label="{{ __('البحث في المستندات') }}" autocomplete="off"></label>
                <select name="type" aria-label="{{ __('نوع المستند') }}"><option value="">{{ __('كل الأنواع') }}</option>@foreach($types as $value => $label)<option value="{{ $value }}" @selected(($filters['type'] ?? null) === $value)>{{ __($label) }}</option>@endforeach</select>
                <select name="doctor_facility_id" aria-label="{{ __('الطبيب') }}"><option value="">{{ __('كل الأطباء') }}</option>@foreach($memberships as $membership)<option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }} — {{ $membership->specialty?->nameForLocale() ?? __('طبيب المركز') }}</option>@endforeach</select>
                <label class="fd-date"><span>{{ __('من') }}</span><input type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="{{ __('من تاريخ') }}"></label>
                <label class="fd-date"><span>{{ __('إلى') }}</span><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="{{ __('إلى تاريخ') }}"></label>
                <button type="button" class="fq-reset" data-facility-documents-reset title="{{ __('إعادة ضبط الفلاتر') }}" aria-label="{{ __('إعادة ضبط الفلاتر') }}"><span class="material-symbols-outlined">refresh</span></button>
            </form>

            @if($documents->isEmpty())
                <div class="fq-empty"><span class="material-symbols-outlined">folder_off</span><strong>{{ __('لا توجد مستندات مطابقة') }}</strong><p>{{ __('تظهر المخرجات هنا بعد إغلاق الزيارة أو اعتماد الوصفة وطلبات الفحوصات من الطبيب.') }}</p></div>
            @else
                <div class="fq-table-wrap"><table class="fq-table fd-table"><thead><tr><th>{{ __('المريض / الموعد') }}</th><th>{{ __('المستند') }}</th><th>{{ __('الطبيب والخدمة') }}</th><th>{{ __('تاريخ الاعتماد') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراء') }}</th></tr></thead><tbody>
                    @foreach($documents as $record)
                        <tr>
                            <td><div class="fq-patient"><span>{{ mb_substr($record['patient_name'], 0, 1) }}</span><div><strong>{{ $record['patient_name'] }}</strong><small class="font-num">APT-{{ $record['appointment_id'] }} · <bdi dir="ltr">{{ $record['patient_phone'] }}</bdi></small></div></div></td>
                            <td><div class="fd-document"><span class="fd-icon fd-{{ $record['tone'] }} material-symbols-outlined">{{ $record['icon'] }}</span><div><strong>{{ $record['type_label'] }}</strong><small class="font-num">{{ $record['reference'] }} · VIS-{{ $record['visit_id'] }}</small><p>{{ $record['summary'] }}</p></div></div></td>
                            <td><strong class="fq-doctor-name">{{ $record['doctor_name'] }}</strong><small class="fq-cell-sub">{{ $record['service_name'] }}</small></td>
                            <td><time class="font-num" datetime="{{ $record['document_at']->toIso8601String() }}">{{ $record['document_at']->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d') }}</time><small class="fq-cell-sub font-num">{{ $record['document_at']->setTimezone(config('thera.schedule_timezone'))->format('H:i') }}</small></td>
                            <td><span class="fd-approved"><span class="material-symbols-outlined">verified</span>{{ __('معتمد') }}</span></td>
                            <td><a class="fq-action {{ in_array($record['doctor_facility_id'], $printableMembershipIds, true) ? 'fq-primary' : '' }}" href="{{ $record['print_url'] }}" target="_blank" rel="noopener"><span class="material-symbols-outlined">{{ in_array($record['doctor_facility_id'], $printableMembershipIds, true) ? 'print' : 'visibility' }}</span>{{ in_array($record['doctor_facility_id'], $printableMembershipIds, true) ? __('معاينة وطباعة') : __('معاينة') }}</a></td>
                        </tr>
                    @endforeach
                </tbody></table></div>
                @if($documents->hasPages())<div class="fd-pagination" data-facility-documents-pagination>{{ $documents->onEachSide(1)->links('facility.partials.pagination') }}</div>@endif
            @endif

            <footer class="fq-panel-foot"><span>{{ __('المحتوى الطبي للقراءة فقط ولا يمكن تعديله من لوحة المركز.') }}</span><span class="font-num">{{ $documents->firstItem() ?? 0 }}–{{ $documents->lastItem() ?? 0 }} / {{ $documents->total() }}</span></footer>
        </section>

        <aside class="fd-side" aria-label="{{ __('التدقيق وحدود الصلاحية') }}">
            <section class="fq-panel fd-audit"><header class="fq-panel-head"><div><h2>{{ __('آخر طلبات الطباعة') }}</h2><p>{{ __('سجل تشغيلي يوضح من طلب طباعة أي مستند.') }}</p></div><span class="material-symbols-outlined fq-panel-icon">history</span></header><div class="fd-audit-list">
                @forelse($recentPrints as $print)
                    <article><span class="material-symbols-outlined">print</span><div><strong>{{ $print->document_reference }} · {{ $print->patient_name }}</strong><small>{{ $print->actor_name }} · <time class="font-num" datetime="{{ $print->occurred_at->toIso8601String() }}">{{ $print->occurred_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</time></small></div></article>
                @empty
                    <p class="fq-side-empty">{{ __('لم تُسجل طلبات طباعة في هذا المركز بعد.') }}</p>
                @endforelse
            </div></section>
            <section class="fq-note"><span class="material-symbols-outlined">shield_lock</span><div><strong>{{ __('حدود صلاحية المركز') }}</strong><p>{{ __('يمكن لموظف المركز معاينة المستند المعتمد وطباعته فقط. لا يمكنه تغيير التشخيص أو الوصفة أو ختم الطبيب، ولا تظهر المسودات.') }}</p></div></section>
        </aside>
    </div>
</main>
</body>
</html>
