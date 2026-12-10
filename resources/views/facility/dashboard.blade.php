<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('facility.dashboard.title') }}</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-dashboard-main">
    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    <section class="facility-welcome" aria-label="{{ __('facility.dashboard.welcome') }}">
        <div>
            <h1>{{ __('facility.dashboard.greeting', ['name' => "\u{2068}".$facilityUser->name."\u{2069}"]) }}</h1>
            <p>{{ __('facility.dashboard.summary_intro', ['facility' => "\u{2068}".$facility->name."\u{2069}"]) }} <span>•</span> {{ __('facility.dashboard.appointments_today', ['count' => $counts['appointments']]) }}</p>
        </div>
        <div class="facility-date"><span class="material-symbols-outlined">calendar_today</span>{{ $today->locale(app()->getLocale())->translatedFormat(app()->isLocale('ar') ? 'l، j F Y' : 'l, j F Y') }}</div>
    </section>

    <section class="facility-summary" aria-labelledby="facility-summary-title">
        <header class="facility-section-heading">
            <h2 id="facility-summary-title">{{ __('facility.dashboard.today_summary') }}</h2>
            <span>{{ __('facility.dashboard.live_data') }}</span>
        </header>
        <div class="facility-metrics">
            <article class="facility-metric is-blue"><div class="facility-metric-top"><span>{{ __('facility.dashboard.metrics.appointments') }}</span><span class="material-symbols-outlined">calendar_month</span></div><strong>{{ $counts['appointments'] }}</strong><small>{{ __('facility.dashboard.metrics.appointments_hint') }}</small></article>
            <article class="facility-metric is-amber"><div class="facility-metric-top"><span>{{ __('facility.dashboard.metrics.working_doctors') }}</span><span class="material-symbols-outlined">stethoscope</span></div><strong>{{ $counts['doctors'] }} <small>/ {{ $counts['doctors_total'] }}</small></strong><small>{{ __('facility.dashboard.metrics.working_doctors_hint') }}</small></article>
            <article class="facility-metric is-emerald"><div class="facility-metric-top"><span>{{ __('facility.dashboard.metrics.available_capacity') }}</span><span class="material-symbols-outlined">schedule</span></div><strong>{{ $counts['capacity'] }}</strong><small>{{ __('facility.dashboard.metrics.available_capacity_hint') }}</small></article>
            <article class="facility-metric is-violet"><div class="facility-metric-top"><span>{{ __('facility.dashboard.metrics.expected_patients') }}</span><span class="material-symbols-outlined">groups</span></div><strong>{{ $counts['expected'] }}</strong><small>{{ __('facility.dashboard.metrics.expected_patients_hint') }}</small></article>
            <article class="facility-metric is-cyan"><div class="facility-metric-top"><span>{{ __('facility.dashboard.metrics.completed_visits') }}</span><span class="material-symbols-outlined">how_to_reg</span></div><strong>{{ $counts['completed'] }}</strong><small>{{ __('facility.dashboard.metrics.completed_visits_hint') }}</small></article>
        </div>
    </section>

    <div class="facility-dashboard-grid">
        <section class="facility-panel facility-patient-panel">
            <header>
                <div class="facility-panel-title"><h2>{{ __('facility.dashboard.patient_flow') }}</h2><p>{{ __('facility.dashboard.patient_flow_hint') }}</p></div>
                <div class="facility-panel-actions"><a href="{{ route('facility.check-in-code.show') }}"><span class="material-symbols-outlined">qr_code_2</span>{{ __('facility.dashboard.access_code') }}</a><a href="{{ route('facility.appointments.index') }}" class="is-primary"><span class="material-symbols-outlined">add</span>{{ __('facility.dashboard.book_appointment') }}</a></div>
            </header>
            <div class="facility-table-wrap">
                <table>
                    <thead><tr><th>{{ __('facility.dashboard.patient') }}</th><th>{{ __('facility.dashboard.doctor') }}</th><th>{{ __('facility.dashboard.time') }}</th><th>{{ __('facility.dashboard.operation_status') }}</th><th>{{ __('facility.dashboard.action') }}</th></tr></thead>
                    <tbody>
                    @forelse ($upcomingAppointments as $appointment)
                        @php
                            $operationLabel = $appointment->reception_state === 'closed'
                                ? __("facility.appointments.statuses.{$appointment->status}")
                                : __("facility.reception.states.{$appointment->reception_state}");
                            $operationTone = match ($appointment->reception_state) {
                                'completed' => 'is-complete',
                                'ready', 'called', 'in_visit' => 'is-arrived',
                                'departed', 'no_show', 'closed' => 'is-closed',
                                default => 'is-pending',
                            };
                            $paymentLabel = match ($appointment->paymentStatus()) {
                                'paid' => __('facility.dashboard.collection_paid'),
                                'partial' => __('facility.dashboard.collection_partial'),
                                default => __('facility.dashboard.collection_unpaid'),
                            };
                        @endphp
                        <tr>
                            <td><strong>{{ $appointment->patient_name }}</strong><small>{{ $appointment->patient_phone }}</small></td>
                            <td><strong>{{ $appointment->doctorFacility->doctor->name }}</strong><small>{{ $appointment->service_name }}</small></td>
                            <td><strong dir="ltr">{{ $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('H:i') }}</strong></td>
                            <td><span class="facility-operation-status {{ $operationTone }}">{{ $operationLabel }}</span><small>{{ $paymentLabel }}</small></td>
                            <td><a class="facility-row-action" href="{{ route('facility.patients.index', ['patient' => $appointment->id]) }}">{{ __('facility.dashboard.details') }}<span class="material-symbols-outlined">{{ app()->isLocale('ar') ? 'chevron_left' : 'chevron_right' }}</span></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="facility-empty-state"><span class="material-symbols-outlined">event_available</span><strong>{{ __('facility.dashboard.no_appointments') }}</strong><small>{{ __('facility.dashboard.no_appointments_hint') }}</small></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <footer class="facility-panel-footer"><span>{{ __('facility.dashboard.recent_appointments', ['count' => $upcomingAppointments->count()]) }}</span><a href="{{ route('facility.appointments.index', ['date' => $today->toDateString()]) }}">{{ __('facility.dashboard.view_all_appointments') }}<span class="material-symbols-outlined">{{ app()->isLocale('ar') ? 'chevron_left' : 'chevron_right' }}</span></a></footer>
        </section>

        <aside class="facility-dashboard-aside">
            <section class="facility-panel facility-alerts-panel">
                <header><div class="facility-panel-title"><h2>{{ __('facility.dashboard.follow_up_alerts') }}</h2><p>{{ __('facility.dashboard.follow_up_alerts_hint') }}</p></div><span class="facility-alert-count">{{ __('facility.dashboard.alerts_count', ['count' => (! $facility->profile_completed_at ? 1 : 0) + ($counts['waiting'] > 0 ? 1 : 0)]) }}</span></header>
                <div class="facility-alerts-list">
                    @if (! $facility->profile_completed_at)
                        <article class="facility-dashboard-alert is-amber"><span class="material-symbols-outlined">domain_add</span><div><strong>{{ __('facility.dashboard.profile_incomplete') }}</strong><p>{{ __('facility.dashboard.profile_incomplete_hint') }}</p><a href="{{ route('facility.onboarding.profile.edit') }}">{{ __('facility.dashboard.continue_setup') }}</a></div></article>
                    @endif
                    @if ($counts['waiting'] > 0)
                        <article class="facility-dashboard-alert is-blue"><span class="material-symbols-outlined">schedule</span><div><strong>{{ __('facility.dashboard.waiting_patients') }}</strong><p>{{ __('facility.dashboard.waiting_patients_hint', ['count' => $counts['waiting']]) }}</p><small>{{ __('facility.dashboard.today') }}</small></div></article>
                    @endif
                    @if ($facility->profile_completed_at && $counts['waiting'] === 0)
                        <div class="facility-alerts-empty"><span class="material-symbols-outlined">task_alt</span><strong>{{ __('facility.dashboard.no_urgent_alerts') }}</strong><small>{{ __('facility.dashboard.no_urgent_alerts_hint') }}</small></div>
                    @endif
                </div>
            </section>

            <section class="facility-panel facility-compact-actions">
                <h2>{{ __('facility.dashboard.quick_actions') }}</h2>
                <div><a href="{{ route('facility.appointments.index') }}"><span class="material-symbols-outlined">calendar_add_on</span>{{ __('facility.dashboard.new_appointment') }}</a><a href="{{ route('facility.check-in-code.show') }}"><span class="material-symbols-outlined">qr_code_2</span>{{ __('facility.navigation.check_in_code') }}</a><a href="{{ route('facility.onboarding.profile.edit') }}"><span class="material-symbols-outlined">settings</span>{{ __('facility.navigation.settings') }}</a></div>
            </section>
        </aside>
    </div>
</main>
</body>
</html>
