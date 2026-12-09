<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('facility.patients.title') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-patients.css') }}">
    <script src="{{ asset('js/facility-patients.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

@php
    $metricDefinitions = [
        ['total', __('facility.patients.metrics.total'), 'groups', 'blue'],
        ['upcoming', __('facility.patients.metrics.upcoming'), 'event_upcoming', 'green'],
        ['visited', __('facility.patients.metrics.visited'), 'medical_information', 'purple'],
        ['balance_due', __('facility.patients.metrics.balance_due'), 'payments', 'amber'],
    ];
    $listSeparator = __('facility.patients.list_separator');
    $appointmentStatusLabel = static fn (string $status): string => trans()->has('facility.appointments.statuses.'.$status)
        ? __('facility.appointments.statuses.'.$status)
        : $status;
@endphp

<main class="facility-main fpt-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('facility.patients.breadcrumb') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('facility.patients.home') }}</a>
        <span class="material-symbols-outlined">chevron_left</span>
        <span>{{ __('facility.patients.patients') }}</span>
    </nav>

    <section class="fpt-heading" aria-labelledby="facility-patients-title">
        <div>
            <p>{{ __('facility.patients.eyebrow') }}</p>
            <h1 id="facility-patients-title">{{ __('facility.patients.heading') }}</h1>
            <span>{{ __('facility.patients.heading_description') }}</span>
        </div>
        <a class="facility-primary-button" href="{{ route('facility.appointments.index') }}">
            <span class="material-symbols-outlined">calendar_add_on</span>
            {{ __('facility.patients.book_appointment') }}
        </a>
    </section>

    <aside class="fpt-privacy-note">
        <span class="material-symbols-outlined">shield_lock</span>
        <div>
            <strong>{{ __('facility.patients.limited_access') }}</strong>
            <p>{{ __('facility.patients.privacy_description') }}</p>
        </div>
    </aside>

    <section class="thera-summary fpt-metrics" aria-label="{{ __('facility.patients.metrics_label') }}"><div class="table-responsive" tabindex="0"><table class="thera-data-table thera-summary-table"><thead><tr><th scope="col">{{ __('المؤشر') }}</th><th scope="col">{{ __('القيمة') }}</th></tr></thead><tbody>
        @foreach($metricDefinitions as [$key, $label, $icon, $tone])
            <tr><th scope="row">{{ $label }}</th><td><div><strong class="font-num">{{ $summary[$key] }}</strong></div></td></tr>
        @endforeach
    </tbody></table></div></section>

    <section class="fpt-panel" aria-labelledby="facility-patients-list-title">
        <header class="fpt-panel-head">
            <div>
                <h2 id="facility-patients-list-title">{{ __('facility.patients.directory') }}</h2>
                <p>{{ __('facility.patients.directory_description') }}</p>
            </div>
            <span>{{ __('facility.patients.patient_count', ['count' => $patients->total()]) }}</span>
        </header>

        <form class="fpt-filters" method="GET" action="{{ route('facility.patients.index') }}" data-facility-patient-filters role="search">
            <label class="fpt-search">
                <span class="material-symbols-outlined">search</span>
                <input name="search" type="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" autocomplete="off" placeholder="{{ __('facility.patients.search_placeholder') }}" aria-label="{{ __('facility.patients.search_label') }}">
            </label>
            <select name="doctor_facility_id" aria-label="{{ __('facility.patients.doctor') }}">
                <option value="">{{ __('facility.patients.all_doctors') }}</option>
                @foreach($memberships as $membership)
                    <option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }}</option>
                @endforeach
            </select>
            <select name="state" aria-label="{{ __('facility.patients.patient_state') }}">
                <option value="">{{ __('facility.patients.all_states') }}</option>
                @foreach($states as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['state'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="button" class="fpt-reset" data-facility-patient-reset aria-label="{{ __('facility.patients.reset_filters') }}" title="{{ __('facility.patients.reset_filters') }}">
                <span class="material-symbols-outlined">refresh</span>
            </button>
        </form>

        @if($patients->isEmpty())
            <div class="fpt-empty">
                <span class="material-symbols-outlined">person_search</span>
                <strong>{{ __('facility.patients.empty') }}</strong>
                <p>{{ $memberships->isEmpty() ? __('facility.patients.empty_unauthorized') : __('facility.patients.empty_hint') }}</p>
            </div>
        @else
            <div class="fpt-table-wrap">
                <table class="fpt-table">
                    <thead><tr>
                        <th>{{ __('facility.patients.columns.patient') }}</th>
                        <th>{{ __('facility.patients.columns.doctors') }}</th>
                        <th>{{ __('facility.patients.columns.appointments') }}</th>
                        <th>{{ __('facility.patients.columns.upcoming') }}</th>
                        <th>{{ __('facility.patients.columns.latest_activity') }}</th>
                        <th>{{ __('facility.patients.columns.remaining') }}</th>
                        <th>{{ __('facility.patients.columns.action') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach($patients as $patient)
                        <tr>
                            <td><div class="fpt-patient"><span>{{ mb_substr($patient['name'], 0, 1) }}</span><div><strong>{{ $patient['name'] }}</strong><small dir="ltr">{{ $patient['phone'] }}</small></div></div></td>
                            <td>
                                <strong>{{ $patient['doctors']->take(2)->join($listSeparator) ?: '—' }}</strong>
                                @if($patient['doctors']->count() > 2)
                                    <small>{{ __('facility.patients.more_doctors', ['count' => $patient['doctors']->count() - 2]) }}</small>
                                @else
                                    <small>{{ __('facility.patients.linked_doctors', ['count' => $patient['doctors']->count()]) }}</small>
                                @endif
                            </td>
                            <td><strong class="font-num">{{ $patient['appointments_count'] }}</strong><small>{{ __('facility.patients.center_appointments') }}</small></td>
                            <td>
                                @if($patient['upcoming'])
                                    <strong class="font-num fpt-upcoming">{{ $patient['upcoming']->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</strong><small>{{ $patient['upcoming']->doctor->name }}</small>
                                @else
                                    <span class="fpt-muted">{{ __('facility.patients.no_upcoming') }}</span>
                                @endif
                            </td>
                            <td>
                                @if($patient['latest'])
                                    <strong class="font-num">{{ $patient['latest']->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d') }}</strong><small>{{ $appointmentStatusLabel($patient['latest']->status) }}</small>
                                @else
                                    <span>—</span>
                                @endif
                            </td>
                            <td>
                                @forelse($patient['remaining_by_currency'] as $currency => $amount)
                                    <strong class="font-num fpt-due">{{ App\Models\DoctorAppointment::formatMoney($amount, $currency) }} {{ $currency }}</strong>
                                @empty
                                    <span class="fpt-settled">{{ __('facility.patients.no_balance') }}</span>
                                @endforelse
                            </td>
                            <td><a class="fpt-action" href="{{ route('facility.patients.index', [...request()->except(['patient', 'page']), 'patient' => $patient['record_id']]) }}" data-facility-ajax-link><span class="material-symbols-outlined">visibility</span>{{ __('facility.patients.view_operational_file') }}</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if($patients->hasPages())
            <div class="fpt-pagination" data-facility-patient-pagination>{{ $patients->onEachSide(1)->links('facility.partials.pagination') }}</div>
        @endif
        <footer class="fpt-panel-foot">
            <span><span class="material-symbols-outlined">verified_user</span>{{ __('facility.patients.scoped_results') }}</span>
            <span>{{ __('facility.patients.showing', ['from' => $patients->firstItem() ?? 0, 'to' => $patients->lastItem() ?? 0, 'total' => $patients->total()]) }}</span>
        </footer>
    </section>
</main>

@if($selectedPatient)
    @php($closeUrl = route('facility.patients.index', request()->except(['patient', 'page'])))
    <div class="facility-onboarding-modal fpt-modal" role="dialog" aria-modal="true" aria-labelledby="fpt-modal-title">
        <a class="facility-onboarding-modal-backdrop" href="{{ $closeUrl }}" data-facility-ajax-link aria-label="{{ __('facility.patients.close') }}"></a>
        <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
            <header class="fpt-modal-header">
                <div><span class="fpt-modal-kicker">{{ __('facility.patients.operational_data') }}</span><h2 id="fpt-modal-title">{{ __('facility.patients.operational_profile') }}</h2><p>{{ $selectedPatient['name'] }} · <span dir="ltr">{{ $selectedPatient['phone'] }}</span></p></div>
                <a class="fpt-modal-close" href="{{ $closeUrl }}" data-facility-ajax-link aria-label="{{ __('facility.patients.close') }}"><span class="material-symbols-outlined">close</span></a>
            </header>
            <div class="facility-onboarding-modal-body fpt-modal-body">
                <section class="fpt-profile-summary">
                    <div class="fpt-profile-avatar">{{ mb_substr($selectedPatient['name'], 0, 1) }}</div>
                    <div><small>{{ __('facility.patients.patient') }}</small><strong>{{ $selectedPatient['name'] }}</strong><span dir="ltr">{{ $selectedPatient['phone'] }}</span></div>
                    <div><small>{{ __('facility.patients.thera_account') }}</small><strong>{{ $selectedPatient['has_thera_account'] ? __('facility.patients.linked') : __('facility.patients.local_profile') }}</strong><span>{{ $selectedPatient['has_thera_account'] ? __('facility.patients.registered_identity') : __('facility.patients.created_from_clinic_booking') }}</span></div>
                    <div><small>{{ __('facility.patients.linked_doctors_label') }}</small><strong class="font-num">{{ $selectedPatient['doctors']->count() }}</strong><span>{{ $selectedPatient['doctors']->join($listSeparator) }}</span></div>
                    <div><small>{{ __('facility.patients.upcoming_appointment') }}</small><strong class="font-num">{{ $selectedPatient['upcoming']?->starts_at?->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') ?? __('facility.patients.none') }}</strong><span>{{ $selectedPatient['upcoming']?->doctor?->name ?? '—' }}</span></div>
                </section>

                <div class="fpt-boundary"><span class="material-symbols-outlined">medical_services</span><p><strong>{{ __('facility.patients.display_boundary') }}</strong> {{ __('facility.patients.display_boundary_description') }}</p></div>

                <section class="fpt-history">
                    <header>
                        <div><h3>{{ __('facility.patients.appointment_history') }}</h3><p>{{ __('facility.patients.history_description', ['count' => $selectedPatient['appointments']->count()]) }}</p></div>
                        <a class="fpt-history-link" href="{{ route('facility.appointments.index', ['search' => $selectedPatient['phone']]) }}"><span class="material-symbols-outlined">open_in_new</span>{{ __('facility.patients.open_appointments') }}</a>
                    </header>
                    <div class="fpt-history-table-wrap">
                        <table>
                            <thead><tr>
                                <th>{{ __('facility.patients.history_columns.appointment') }}</th>
                                <th>{{ __('facility.patients.history_columns.doctor_service') }}</th>
                                <th>{{ __('facility.patients.history_columns.status') }}</th>
                                <th>{{ __('facility.patients.history_columns.service_value') }}</th>
                                <th>{{ __('facility.patients.history_columns.paid') }}</th>
                                <th>{{ __('facility.patients.history_columns.remaining') }}</th>
                            </tr></thead>
                            <tbody>
                            @foreach($selectedPatient['appointments'] as $appointment)
                                <tr>
                                    <td><strong class="font-num">#{{ $appointment->id }}</strong><small class="font-num">{{ $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</small></td>
                                    <td><strong>{{ $appointment->doctor->name }}</strong><small>{{ $appointment->service_name }}</small></td>
                                    <td><span class="fpt-state">{{ $appointmentStatusLabel($appointment->status) }}</span></td>
                                    <td class="font-num">{{ $appointment->priceForDisplay() }} {{ $appointment->currency }}</td>
                                    <td class="font-num fpt-paid">{{ App\Models\DoctorAppointment::formatMoney($appointment->paidMinor(), $appointment->currency) }} {{ $appointment->currency }}</td>
                                    <td class="font-num {{ $appointment->remainingMinor() > 0 ? 'fpt-due' : 'fpt-settled' }}">{{ in_array($appointment->status, ['confirmed', 'completed'], true) ? App\Models\DoctorAppointment::formatMoney($appointment->remainingMinor(), $appointment->currency).' '.$appointment->currency : '—' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
            <footer class="fpt-modal-footer">
                <a class="facility-primary-button fpt-modal-primary" href="{{ route('facility.appointments.index') }}"><span class="material-symbols-outlined">calendar_add_on</span>{{ __('facility.patients.book_new_appointment') }}</a>
                <a class="facility-secondary-button fpt-modal-secondary" href="{{ $closeUrl }}" data-facility-ajax-link><span class="material-symbols-outlined">close</span>{{ __('facility.patients.close') }}</a>
            </footer>
        </section>
    </div>
@endif
</body>
</html>
