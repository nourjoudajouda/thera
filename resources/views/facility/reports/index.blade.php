<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('التقارير') }} — {{ __($types[$report]) }} — THERA</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-reports.css') }}?v={{ filemtime(public_path('css/facility-reports.css')) }}">
    <script src="{{ asset('js/facility-reports.js') }}?v={{ filemtime(public_path('js/facility-reports.js')) }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')
<main class="facility-main fr-page">
    @php
        $reportNavigation = [
            'appointments' => ['icon' => 'calendar_month', 'description' => 'الحجوزات وحالات الحضور'],
            'visits' => ['icon' => 'clinical_notes', 'description' => 'الزيارات وحالة إغلاقها'],
            'collections' => ['icon' => 'payments', 'description' => 'التحصيل والقيود العكسية'],
            'balances' => ['icon' => 'account_balance_wallet', 'description' => 'المبالغ المطلوبة وأرصدة المرضى'],
        ];
    @endphp
    <section class="fr-overview" aria-labelledby="report-title">
        <header class="fr-heading">
            <div class="fr-heading-copy">
                <p class="fr-eyebrow"><span class="material-symbols-outlined" aria-hidden="true">analytics</span>{{ __('إدارة المركز') }}<span aria-hidden="true">/</span>{{ __('التقارير') }}</p>
                <h1 id="report-title">{{ __('تقرير') }} {{ __($types[$report]) }}</h1>
                <p>{{ __('بيانات فعلية من السجلات الأصلية، دون الحجوزات التجريبية.') }}</p>
            </div>
            <div class="fr-heading-actions">
                <span class="fr-period"><span class="material-symbols-outlined" aria-hidden="true">date_range</span><span>{{ __('الفترة المختارة') }}</span><span dir="ltr" data-report-period aria-live="polite">{{ $filters['from'] }} — {{ $filters['to'] }}</span></span>
                <small class="fr-period-hint" data-report-period-hint hidden>{{ __('اضغط تطبيق الفلاتر لتحديث النتائج.') }}</small>
                <a class="facility-primary-button" href="{{ route('facility.reports.export', ['report' => $report, ...$filters]) }}"><span class="material-symbols-outlined" aria-hidden="true">download</span>{{ __('تصدير جميع النتائج CSV') }}</a>
            </div>
        </header>
        <nav class="fr-tabs" aria-label="{{ __('أنواع التقارير') }}">
            @foreach($types as $key => $label)
                <a href="{{ route('facility.reports.index', ['report' => $key, ...Illuminate\Support\Arr::only($filters, ['from', 'to', 'doctor_facility_id', 'currency', 'source', 'search'])]) }}" @if($report === $key) aria-current="page" @endif>
                    <span class="fr-tab-icon material-symbols-outlined" aria-hidden="true">{{ $reportNavigation[$key]['icon'] }}</span>
                    <span class="fr-tab-copy"><strong>{{ __($label) }}</strong><small>{{ __($reportNavigation[$key]['description']) }}</small></span>
                    @if($report === $key)<span class="fr-tab-indicator material-symbols-outlined" aria-hidden="true">check_circle</span>@endif
                </a>
            @endforeach
        </nav>
    </section>
    <details class="fr-note">
        <summary><span class="material-symbols-outlined" aria-hidden="true">info</span><strong>{{ __('كيف تُحتسب بيانات هذا التقرير؟') }}</strong><span class="fr-note-chevron material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
        <div class="fr-note-content">
        @if($report === 'collections')<p>{{ __('الفترة حسب تاريخ قيد التحصيل، وتشمل القيود العكسية بالسالب حتى لو كان الموعد خارج الفترة.') }}</p>
        @elseif($report === 'visits')<p>{{ __('الفترة حسب وقت بدء الزيارة. يعرض التقرير حالة الزيارة ووقت إغلاقها دون المحتوى الطبي.') }}</p>
        @elseif($report === 'balances')<p>{{ __('الأرصدة لمواعيد الفترة المحددة، مع التحصيل المسجل حتى نهاية آخر يوم فيها. الاستحقاق للمواعيد المؤكدة والمكتملة بحسب حالتها الحالية؛ وتظهر المبالغ الزائدة أو المحصلة للمواعيد الملغاة كرصيد لصالح المريض يحتاج مراجعة.') }}</p>
        @else<p>{{ __('الفترة حسب وقت الموعد. قيمة الحجوزات تشمل الحالات المختارة ولا تمثل صافي الإيراد.') }}</p>@endif
        <p>{{ __('الإجماليات لكل النتائج المفلترة وليست للصفحة الحالية فقط. كل عملة محسوبة منفصلة.') }}</p>
        <p>{{ __('المنطقة الزمنية') }}: <span dir="ltr">{{ config('thera.schedule_timezone') }}</span></p>
        </div>
    </details>
    <form class="fr-filters facility-form-grid" method="GET" action="{{ route('facility.reports.index', ['report' => $report]) }}">
        <div><label for="report-from">{{ __('من تاريخ') }}</label><input id="report-from" type="date" name="from" value="{{ $filters['from'] }}" required></div>
        <div><label for="report-to">{{ __('إلى تاريخ') }}</label><input id="report-to" type="date" name="to" value="{{ $filters['to'] }}" required></div>
        <div><label for="report-doctor">{{ __('الطبيب') }}</label><select id="report-doctor" name="doctor_facility_id"><option value="">{{ __('كل الأطباء المخولين') }}</option>@foreach($memberships as $membership)<option value="{{ $membership->id }}" @selected((string) ($filters['doctor_facility_id'] ?? '') === (string) $membership->id)>{{ $membership->doctor->name }}</option>@endforeach</select></div>
        <div><label for="report-status">{{ __('الحالة') }}</label><select id="report-status" name="status"><option value="">{{ __('كل الحالات') }}</option>@foreach($states as $key => $label)<option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ __($label) }}</option>@endforeach</select></div>
        <div><label for="report-currency">{{ __('العملة') }}</label><select id="report-currency" name="currency"><option value="">{{ __('كل العملات') }}</option>@foreach(config('thera.currencies') as $currency => $settings)<option @selected(($filters['currency'] ?? '') === $currency)>{{ $currency }}</option>@endforeach</select></div>
        <div><label for="report-source">{{ __('مصدر الحجز') }}</label><select id="report-source" name="source"><option value="">{{ __('كل المصادر') }}</option>@foreach(['facility' => 'المركز', 'doctor' => 'الطبيب', 'patient_app' => 'تطبيق المريض'] as $key => $label)<option value="{{ $key }}" @selected(($filters['source'] ?? '') === $key)>{{ __($label) }}</option>@endforeach</select></div>
        @if($report === 'collections')<div><label for="report-method">{{ __('طريقة التحصيل') }}</label><select id="report-method" name="method"><option value="">{{ __('كل الطرق') }}</option>@foreach(App\Models\DoctorPayment::METHODS as $key => $label)<option value="{{ $key }}" @selected(($filters['method'] ?? '') === $key)>{{ __($label) }}</option>@endforeach</select></div>@endif
        @if($report === 'balances')<div><label for="report-balance">{{ __('نوع الرصيد') }}</label><select id="report-balance" name="balance"><option value="">{{ __('كل الأرصدة') }}</option>@foreach(['due' => 'رصيد مطلوب', 'credit' => 'رصيد لصالح المريض', 'settled' => 'رصيد صفري'] as $key => $label)<option value="{{ $key }}" @selected(($filters['balance'] ?? '') === $key)>{{ __($label) }}</option>@endforeach</select></div>@endif
        <div><label for="report-search">{{ __('البحث') }}</label><input id="report-search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="{{ __('اسم المريض أو الطبيب أو رقم الموعد') }}"></div>
        <div class="fr-filter-actions"><button type="submit" class="facility-primary-button">{{ __('تطبيق الفلاتر') }}</button><a class="facility-secondary-button" href="{{ route('facility.reports.index', ['report' => $report]) }}">{{ __('إعادة ضبط') }}</a></div>
    </form>
    @if($errors->any())<div class="facility-alert facility-alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="fr-totals" aria-label="{{ __('الإجماليات حسب العملة') }}">
        @forelse($totals as $total)<article><header><strong>{{ $total->currency }}</strong><span>{{ $total->records_count }} {{ __('سجل') }}</span></header><dl>
            @if($report === 'collections')
                @foreach(['collected_minor' => 'إجمالي التحصيل', 'reversed_minor' => 'إجمالي القيود العكسية', 'paid_minor' => 'صافي التحصيل'] as $field => $label)<div><dt>{{ __($label) }}</dt><dd dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($total->{$field}, $total->currency) }}</dd></div>@endforeach
            @elseif($report === 'balances')
                @foreach(['charge_minor' => 'إجمالي الاستحقاق', 'paid_minor' => 'صافي التحصيل', 'due_minor' => 'الرصيد المطلوب', 'credit_minor' => 'رصيد لصالح المريض'] as $field => $label)<div><dt>{{ __($label) }}</dt><dd dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($total->{$field}, $total->currency) }}</dd></div>@endforeach
            @elseif($report === 'appointments')<div><dt>{{ __('قيمة الحجوزات') }}</dt><dd dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($total->charge_minor, $total->currency) }}</dd></div>
            @else<div><dt>{{ __('عدد الزيارات') }}</dt><dd>{{ $total->records_count }}</dd></div>@endif
        </dl></article>@empty<p>{{ __('لا توجد سجلات مطابقة للفلاتر.') }}</p>@endforelse
    </section>
    <section class="fr-results"><header><h2>{{ __('تفاصيل السجلات') }}</h2><span>{{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} / {{ $rows->total() }}</span></header><div class="fr-table-wrap"><table><thead><tr>@foreach($columns as $label)<th scope="col">{{ __($label) }}</th>@endforeach<th scope="col">{{ __('السجل الأصلي') }}</th></tr></thead><tbody>
        @forelse($rows as $row)<tr>@foreach($row['values'] as $field => $value)<td @if(str_ends_with($field, '_minor') || $field === 'currency') dir="ltr" @endif>{{ $value }}</td>@endforeach<td><a href="{{ $row['source_url'] }}">{{ __('عرض السجل') }}</a></td></tr>@empty<tr><td colspan="{{ count($columns) + 1 }}">{{ __('لا توجد سجلات مطابقة للفلاتر.') }}</td></tr>@endforelse
    </tbody></table></div>{{ $rows->links('facility.partials.pagination', ['ajax' => false]) }}</section>
</main>
</body>
</html>
