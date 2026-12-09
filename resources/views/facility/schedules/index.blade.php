<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('الجداول وسعة الحجز - THERA') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-schedules.css') }}">
    <script src="{{ asset('js/facility-schedules.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main fsc-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}"><a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a><span class="material-symbols-outlined">chevron_left</span><span>{{ __('الجداول وسعة الحجز') }}</span></nav>

    <section class="fsc-heading" aria-labelledby="facility-schedules-title">
        <div><p>{{ __('إدارة المركز') }}</p><h1 id="facility-schedules-title">{{ __('الجداول وسعة الحجز') }}</h1><span>{{ __('تابع دوام جميع الأطباء والسعة والحجوزات من مكان واحد، وعدّل التفاصيل من ملف عضوية الطبيب.') }}</span></div>
        <a class="fsc-primary" href="{{ route('facility.doctors.index') }}"><span class="material-symbols-outlined">stethoscope</span>{{ __('إدارة الأطباء') }}</a>
    </section>

    <section class="fsc-date-card" aria-label="{{ __('التاريخ المعروض') }}">
        @php($filtersWithoutDate = collect($filters)->except('date')->all())
        <a href="{{ route('facility.schedules.index', [...$filtersWithoutDate, 'date' => $date->subDay()->toDateString()]) }}" data-facility-ajax-link aria-label="{{ __('اليوم السابق') }}"><span class="material-symbols-outlined">{{ app()->isLocale('ar') ? 'chevron_right' : 'chevron_left' }}</span></a>
        <div><small>{{ __('facility_doctors.days')[$date->dayOfWeek] }}</small><strong class="font-num">{{ $date->format('Y/m/d') }}</strong></div>
        <a href="{{ route('facility.schedules.index', [...$filtersWithoutDate, 'date' => $date->addDay()->toDateString()]) }}" data-facility-ajax-link aria-label="{{ __('اليوم التالي') }}"><span class="material-symbols-outlined">{{ app()->isLocale('ar') ? 'chevron_left' : 'chevron_right' }}</span></a>
        @unless($date->isToday())<a class="fsc-today" href="{{ route('facility.schedules.index', $filtersWithoutDate) }}" data-facility-ajax-link>{{ __('العودة إلى اليوم') }}</a>@endunless
    </section>

    <section class="thera-summary fsc-metrics" aria-label="{{ __('ملخص الجداول') }}"><div class="table-responsive" tabindex="0"><table class="thera-data-table thera-summary-table"><thead><tr><th scope="col">{{ __('المؤشر') }}</th><th scope="col">{{ __('القيمة') }}</th></tr></thead><tbody>
        @foreach([
            [__('الأطباء المعروضون'), $counts['doctors'], 'groups', 'blue'],
            [__('في الدوام'), $counts['working'], 'schedule', 'green'],
            [__('الحجوزات'), $counts['booked'], 'event', 'purple'],
            [__('السعة المتبقية'), $counts['remaining'], 'event_available', 'amber'],
        ] as [$label, $count, $icon, $tone])
            <tr><th scope="row">{{ __($label) }}</th><td><div><strong class="font-num">{{ $count }}</strong></div></td></tr>
        @endforeach
    </tbody></table></div></section>

    <section class="fsc-panel" aria-labelledby="facility-schedule-list-title">
        <header class="fsc-panel-head"><div><h2 id="facility-schedule-list-title">{{ __('تغطية الأطباء اليومية') }}</h2><p>{{ __('السعة محسوبة للمنشأة الحالية، مع استبعاد المواعيد الملغاة والمنتهية.') }}</p></div><span class="fsc-result-count"><b class="font-num">{{ $rows->count() }}</b> {{ __('نتيجة') }}</span></header>

        <form class="fsc-filters" method="GET" action="{{ route('facility.schedules.index') }}" role="search" data-facility-schedules-filters>
            <label class="fsc-search"><span class="material-symbols-outlined">search</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="{{ __('ابحث باسم الطبيب...') }}" aria-label="{{ __('البحث باسم الطبيب') }}" autocomplete="off"></label>
            <select name="doctor_facility_id" aria-label="{{ __('الطبيب') }}"><option value="">{{ __('كل الأطباء') }}</option>@foreach($doctorOptions as $membership)<option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }}</option>@endforeach</select>
            <select name="specialty_id" aria-label="{{ __('التخصص') }}"><option value="">{{ __('كل التخصصات') }}</option>@foreach($specialties as $specialty)<option value="{{ $specialty->id }}" @selected(($filters['specialty_id'] ?? null) == $specialty->id)>{{ $specialty->nameForLocale() }}</option>@endforeach</select>
            <select name="state" aria-label="{{ __('حالة الجدول') }}"><option value="">{{ __('كل الحالات') }}</option>@foreach($stateLabels as $state => $label)<option value="{{ $state }}" @selected(($filters['state'] ?? null) === $state)>{{ __($label) }}</option>@endforeach</select>
            <label class="fsc-date-input"><span>{{ __('التاريخ') }}</span><input type="date" name="date" value="{{ $date->toDateString() }}" aria-label="{{ __('تاريخ عرض الجداول') }}"></label>
            <button type="button" class="fsc-reset" data-facility-schedules-reset title="{{ __('إعادة ضبط الفلاتر') }}" aria-label="{{ __('إعادة ضبط الفلاتر') }}"><span class="material-symbols-outlined">refresh</span></button>
        </form>

        @if($rows->isEmpty())
            <div class="fsc-empty"><span class="material-symbols-outlined">event_busy</span><strong>{{ __('لا توجد جداول مطابقة') }}</strong><p>{{ __('غيّر الفلاتر أو أضف جدولاً للطبيب من ملف عضويته.') }}</p></div>
        @else
            <div class="fsc-table-wrap">
                <table class="fsc-table">
                    <thead><tr><th>{{ __('الطبيب') }}</th><th>{{ __('فترات الدوام') }}</th><th>{{ __('الخدمات المغطاة') }}</th><th>{{ __('السعة') }}</th><th>{{ __('المحجوز') }}</th><th>{{ __('المتبقي') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراء') }}</th></tr></thead>
                    <tbody>
                    @foreach($rows as $row)
                        <tr data-schedule-row data-membership="{{ $row['membership']->id }}" data-state="{{ $row['state'] }}" data-capacity="{{ $row['capacity'] }}" data-booked="{{ $row['booked'] }}" data-remaining="{{ $row['remaining'] }}">
                            <td><div class="fsc-doctor"><span>{{ mb_substr($row['membership']->doctor->name, 0, 1) }}</span><div><strong>{{ $row['membership']->doctor->name }}</strong><small>{{ $row['membership']->specialty?->nameForLocale() ?: __('التخصص غير محدد') }}</small></div></div></td>
                            <td>
                                @if($row['periods'] !== [])
                                    <div class="fsc-periods">@foreach($row['periods'] as $period)<span dir="ltr">{{ $period['start'] }} – {{ $period['end'] }}</span>@endforeach</div>
                                    <small class="fsc-cell-note">{{ round($row['minutes'] / 60, 1) }} {{ __('ساعة صافية') }}{{ $row['breaks'] ? ' · '.$row['breaks'].__(' استراحة') : '' }}</small>
                                @elseif($row['exception'])
                                    <strong class="fsc-no-period">{{ __(App\Models\DoctorScheduleException::TYPES[$row['exception']->type] ?? __('استثناء')) }}</strong><small class="fsc-cell-note">{{ $row['exception']->note ?: __('لا توجد ملاحظة') }}</small>
                                @else
                                    <span class="fsc-dash">—</span>
                                @endif
                            </td>
                            <td>
                                @if($row['services']->isNotEmpty())<div class="fsc-services">@foreach($row['services']->take(2) as $service)<span>{{ $service }}</span>@endforeach @if($row['services']->count() > 2)<small>+{{ $row['services']->count() - 2 }}</small>@endif</div>
                                @elseif($row['periods'] !== [])<span class="fsc-warning">{{ __('لا توجد خدمات نشطة مرتبطة') }}</span>
                                @else<span class="fsc-dash">—</span>@endif
                            </td>
                            <td><strong class="font-num fsc-number">{{ $row['capacity'] }}</strong><small class="fsc-cell-note">{{ __('مريض يوميًا') }}</small></td>
                            <td><strong class="font-num fsc-number">{{ $row['booked'] }}</strong></td>
                            <td><strong class="font-num fsc-number {{ $row['remaining'] === 0 ? 'is-zero' : 'is-positive' }}">{{ $row['remaining'] }}</strong></td>
                            <td><span class="fsc-status is-{{ $row['state'] }}"><i></i>{{ $stateLabels[$row['state']] }}</span></td>
                            <td><a class="fsc-edit" href="{{ route('facility.doctors.show', ['doctorFacility' => $row['membership'], 'tab' => 'schedule']) }}"><span class="material-symbols-outlined">{{ $canManage ? 'edit_calendar' : 'visibility' }}</span><b>{{ $canManage ? ($row['schedule'] ? __('إدارة الجدول') : __('إعداد الجدول')) : __('عرض الجدول') }}</b></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <footer class="fsc-panel-foot"><span><span class="material-symbols-outlined">shield</span>{{ __('يتم فحص تعارض جدول الطبيب مع عيادته والمراكز الأخرى عند كل عملية حفظ.') }}</span><span>{{ __('آخر عرض:') }} <b class="font-num">{{ $date->format('Y/m/d') }}</b></span></footer>
    </section>
</main>
</body>
</html>
