<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('facility.reception.title') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-reception.css') }}">
    <script>window.facilityReceptionTranslations = {{ Illuminate\Support\Js::from(__('facility.reception.javascript')) }};</script>
    <script src="{{ asset('js/facility-reception.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-reception-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('facility.reception.breadcrumb') }}"><a href="{{ route('facility.dashboard') }}">{{ __('facility.navigation.dashboard') }}</a><span class="material-symbols-outlined">{{ app()->isLocale('ar') ? 'chevron_left' : 'chevron_right' }}</span><span>{{ __('facility.navigation.reception') }}</span></nav>

    <section class="fq-heading" aria-labelledby="facility-reception-title">
        <div><p class="fq-eyebrow">{{ __('facility.navigation.daily_work') }}</p><h1 id="facility-reception-title">{{ __('facility.reception.heading') }}</h1><p>{{ __('facility.reception.description') }}</p></div>
        <div class="fq-date"><span class="material-symbols-outlined">calendar_today</span><div><small>{{ __('facility.reception.operation_date') }}</small><strong class="font-num">{{ $day->format('Y/m/d') }}</strong></div></div>
    </section>

    <section class="fq-metrics" aria-label="{{ __('facility.reception.summary') }}">
        @foreach([
            ['expected', __('facility.reception.metrics.expected'), 'calendar_month', 'blue'],
            ['arrived', __('facility.reception.metrics.arrived'), 'how_to_reg', 'green'],
            ['waiting', __('facility.reception.metrics.waiting'), 'hourglass_top', 'amber'],
            ['in_visit', __('facility.reception.metrics.in_visit'), 'stethoscope', 'purple'],
            ['completed', __('facility.reception.metrics.completed'), 'task_alt', 'slate'],
        ] as [$key, $label, $icon, $tone])
            <article class="fq-metric fq-{{ $tone }}"><div><small>{{ $label }}</small><strong class="font-num">{{ $summary[$key] }}</strong></div><span class="material-symbols-outlined">{{ $icon }}</span></article>
        @endforeach
    </section>

    <div class="fq-layout">
        <section class="fq-panel" aria-labelledby="facility-reception-list-title">
            <header class="fq-panel-head"><div><h2 id="facility-reception-list-title">{{ __('facility.reception.appointments') }}</h2><p>{{ __('facility.reception.appointments_hint') }}</p></div><span class="fq-count">{{ __('facility.reception.count', ['count' => $appointments->count()]) }}</span></header>

            <form class="fq-filters" method="GET" action="{{ route('facility.reception.index') }}" role="search" data-facility-reception-filters>
                <label class="fq-search"><span class="material-symbols-outlined">search</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="{{ __('facility.reception.search_placeholder') }}" aria-label="{{ __('facility.reception.search') }}" autocomplete="off"></label>
                <select name="doctor_facility_id" aria-label="{{ __('facility.reception.filter_doctor') }}"><option value="">{{ __('facility.reception.all_doctors') }}</option>@foreach($memberships as $membership)<option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }}</option>@endforeach</select>
                <select name="state" aria-label="{{ __('facility.reception.filter_state') }}"><option value="">{{ __('facility.reception.all_states') }}</option>@foreach($states as $value => $label)<option value="{{ $value }}" @selected(($filters['state'] ?? null) === $value)>{{ $label }}</option>@endforeach</select>
                <button type="button" class="fq-reset" data-facility-reception-reset title="{{ __('facility.reception.reset_filters') }}" aria-label="{{ __('facility.reception.reset_filters') }}"><span class="material-symbols-outlined">refresh</span></button>
            </form>

            @if($appointments->isEmpty())
                <div class="fq-empty"><span class="material-symbols-outlined">event_busy</span><strong>{{ __('facility.reception.empty') }}</strong><p>{{ __('facility.reception.empty_hint') }}</p><a href="{{ route('facility.appointments.index', ['date' => $day->toDateString()]) }}">{{ __('facility.reception.open_appointments') }}</a></div>
            @else
                <div class="fq-table-wrap"><table class="fq-table"><thead><tr><th>{{ __('facility.reception.columns.queue') }}</th><th>{{ __('facility.reception.columns.patient_booking') }}</th><th>{{ __('facility.reception.columns.doctor') }}</th><th>{{ __('facility.reception.columns.appointment') }}</th><th>{{ __('facility.reception.columns.arrival') }}</th><th>{{ __('facility.reception.columns.collection') }}</th><th>{{ __('facility.reception.columns.status') }}</th><th>{{ __('facility.reception.columns.action') }}</th></tr></thead><tbody>@foreach($appointments as $appointment)@include('facility.reception.partials.row', ['mobile' => false])@endforeach</tbody></table></div>
                <div class="fq-mobile-list">@foreach($appointments as $appointment)@include('facility.reception.partials.row', ['mobile' => true])@endforeach</div>
            @endif

            <footer class="fq-panel-foot"><span>{{ __('facility.reception.operational_data_only') }}</span><span class="font-num">{{ $appointments->count() }} / {{ $summary['expected'] }}</span></footer>
        </section>

        <aside class="fq-side" aria-label="{{ __('facility.reception.doctor_lists_summary') }}">
            <section class="fq-panel fq-doctors"><header class="fq-panel-head"><div><h2>{{ __('facility.reception.doctor_lists') }}</h2><p>{{ __('facility.reception.doctor_lists_hint') }}</p></div><span class="material-symbols-outlined fq-panel-icon">groups</span></header><div class="fq-doctor-list">
                @forelse($doctorQueues as $queue)
                    <article><span class="fq-doctor-avatar">{{ mb_substr($queue['membership']->doctor->name, 0, 1) }}</span><div><strong>{{ $queue['membership']->doctor->name }}</strong><small>{{ $queue['membership']->specialty?->nameForLocale() ?? __('facility.reception.center_doctor') }}</small></div><span class="fq-wait-number">{{ __('facility.reception.waiting_count', ['count' => $queue['waiting']]) }}</span></article>
                @empty<p class="fq-side-empty">{{ __('facility.reception.no_doctors') }}</p>@endforelse
            </div></section>
            <section class="fq-note"><span class="material-symbols-outlined">shield_lock</span><div><strong>{{ __('facility.reception.permission_limits') }}</strong><p>{{ __('facility.reception.permission_limits_hint') }}</p></div></section>
        </aside>
    </div>
</main>

<div id="facility-reception-details-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-reception-details-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card">
        <header><div><h2 id="facility-reception-details-title">{{ __('facility.reception.details_title') }}</h2><p>{{ __('facility.reception.details_hint') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility.reception.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <div class="facility-onboarding-modal-body"><dl class="fq-details" data-reception-details></dl><div class="fq-privacy"><span class="material-symbols-outlined">verified_user</span><p>{{ __('facility.reception.clinical_privacy') }}</p></div></div>
        <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility.reception.close') }}</button></footer>
    </section>
</div>
</body>
</html>
