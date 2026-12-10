<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('facility.appointments.title') }}</title>
    @include('facility.partials.assets')
    <script>window.facilityAppointmentTranslations = {{ Illuminate\Support\Js::from(__('facility.appointments.javascript')) }};</script>
    <script src="{{ asset('js/facility-appointments.js') }}?v={{ filemtime(public_path('js/facility-appointments.js')) }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-appointments-page">
    <div class="rs-page">
        <nav class="rs-crumb" aria-label="{{ __('facility.appointments.breadcrumb') }}">
            <span>{{ __('facility.navigation.appointments') }}</span>
            <span class="material-symbols-outlined" aria-hidden="true">{{ app()->isLocale('ar') ? 'chevron_left' : 'chevron_right' }}</span>
            <strong>{{ __('facility.appointments.reschedule') }}</strong>
        </nav>

        <section class="rs-heading">
            <div>
                <h1>{{ __('facility.appointments.heading') }}</h1>
                <p>{{ __('facility.appointments.heading_description') }}</p>
            </div>
            @if($bookableServices->isNotEmpty())
                <button type="button" class="rs-btn primary" data-appointment-create data-facility-modal-open="facility-appointment-create-modal">
                    <span class="material-symbols-outlined">add</span>
                    {{ __('facility.appointments.new_appointment') }}
                </button>
            @endif
        </section>

        @if (session('status'))
            <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="facility-alert facility-alert-error" role="alert">
                <span class="material-symbols-outlined">error</span>
                <div><strong>{{ __('facility.appointments.operation_failed') }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            </div>
        @endif

        <section class="rs-stats" aria-label="{{ __('facility.appointments.summary') }}">
            <article class="rs-stat blue"><div><strong>{{ $summary['total'] }}</strong><small>{{ __('facility.appointments.stats.total') }}</small></div><span class="rs-stat-ic material-symbols-outlined">calendar_month</span></article>
            <article class="rs-stat amber"><div><strong>{{ $summary['reschedulable'] }}</strong><small>{{ __('facility.appointments.stats.reschedulable') }}</small></div><span class="rs-stat-ic material-symbols-outlined">edit_calendar</span></article>
            <article class="rs-stat green"><div><strong>{{ $summary['rescheduled'] }}</strong><small>{{ __('facility.appointments.stats.rescheduled') }}</small></div><span class="rs-stat-ic material-symbols-outlined">event_repeat</span></article>
            <article class="rs-stat purple"><div><strong>{{ $summary['arrived_or_completed'] }}</strong><small>{{ __('facility.appointments.stats.arrived_completed') }}</small></div><span class="rs-stat-ic material-symbols-outlined">how_to_reg</span></article>
            <article class="rs-stat cyan"><div><strong>{{ $summary['today'] }}</strong><small>{{ __('facility.appointments.stats.today') }}</small></div><span class="rs-stat-ic material-symbols-outlined">today</span></article>
        </section>

        <section class="rs-card" aria-labelledby="facility-appointments-list-title">
            <header class="rs-card-head">
                <div>
                    <h2 id="facility-appointments-list-title">{{ __('facility.appointments.center_appointments') }}</h2>
                    <p>{{ __('facility.appointments.list_description') }}</p>
                </div>
                <span class="rs-count">{{ __('facility.appointments.count', ['count' => $appointments->total()]) }}</span>
            </header>

            <form class="rs-filters" method="GET" action="{{ route('facility.appointments.index') }}" role="search" data-facility-appointment-filters>
                <label class="rs-search">
                    <span class="material-symbols-outlined" aria-hidden="true">search</span>
                    <input class="rs-input" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" aria-label="{{ __('facility.appointments.search') }}" placeholder="{{ __('facility.appointments.search_placeholder') }}" autocomplete="off">
                </label>
                <input class="rs-input" type="date" name="date" value="{{ $filters['date'] ?? '' }}" aria-label="{{ __('facility.appointments.filter_date') }}" title="{{ __('facility.appointments.appointment_date') }}">
                <select class="rs-input" name="doctor_facility_id" aria-label="{{ __('facility.appointments.filter_doctor') }}">
                    <option value="">{{ __('facility.appointments.all_doctors') }}</option>
                    @foreach($memberships as $membership)
                        <option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }}</option>
                    @endforeach
                </select>
                <select class="rs-input" name="status" aria-label="{{ __('facility.appointments.filter_status') }}">
                    <option value="">{{ __('facility.appointments.all_statuses') }}</option>
                    @foreach(['confirmed', 'rescheduled', 'completed', 'cancelled', 'no_show'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ __("facility.appointments.statuses.{$status}") }}</option>
                    @endforeach
                </select>
                <select class="rs-input" name="arrival" aria-label="{{ __('facility.appointments.filter_arrival') }}">
                    <option value="">{{ __('facility.appointments.all') }}</option>
                    <option value="arrived" @selected(($filters['arrival'] ?? null) === 'arrived')>{{ __('facility.appointments.arrivals.arrived') }}</option>
                    <option value="not_arrived" @selected(($filters['arrival'] ?? null) === 'not_arrived')>{{ __('facility.appointments.arrivals.not_arrived') }}</option>
                </select>
                <button class="rs-reset" type="button" data-appointment-filters-reset aria-label="{{ __('facility.appointments.reset_filters') }}" title="{{ __('facility.appointments.reset_filters') }}">
                    <span class="material-symbols-outlined">refresh</span>
                </button>
            </form>

            @if($appointments->isEmpty())
                <div class="rs-empty">
                    <span class="material-symbols-outlined">event_note</span>
                    <strong>{{ __('facility.appointments.empty') }}</strong>
                    {{ __('facility.appointments.empty_hint') }}
                </div>
            @else
                <div class="rs-table-wrap">
                    <table class="rs-table">
                        <thead><tr><th>{{ __('facility.appointments.columns.patient_booking') }}</th><th>{{ __('facility.appointments.columns.doctor') }}</th><th>{{ __('facility.appointments.columns.visit_time') }}</th><th>{{ __('facility.appointments.columns.service') }}</th><th>{{ __('facility.appointments.columns.status') }}</th><th>{{ __('facility.appointments.columns.action') }}</th></tr></thead>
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
                <span>{{ __('facility.appointments.showing', ['shown' => $appointments->count(), 'total' => $appointments->total()]) }}</span>
                @if($appointments->hasPages())
                    <nav class="rs-pagination" aria-label="{{ __('facility.appointments.pagination') }}" data-facility-appointment-pagination>
                        @if($appointments->onFirstPage())<span class="is-disabled">{{ __('facility.appointments.previous') }}</span>@else<a href="{{ $appointments->previousPageUrl() }}">{{ __('facility.appointments.previous') }}</a>@endif
                        <span>{{ $appointments->currentPage() }} / {{ $appointments->lastPage() }}</span>
                        @if($appointments->hasMorePages())<a href="{{ $appointments->nextPageUrl() }}">{{ __('facility.appointments.next') }}</a>@else<span class="is-disabled">{{ __('facility.appointments.next') }}</span>@endif
                    </nav>
                @else
                    <span>{{ __('facility.appointments.capacity_check') }}</span>
                @endif
            </footer>
        </section>

        <aside class="rs-note">
            <span class="material-symbols-outlined">info</span>
            <div><strong>{{ __('facility.appointments.important') }}</strong><p>{{ __('facility.appointments.important_hint') }}</p></div>
        </aside>
    </div>
</main>

<div id="facility-appointment-create-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-appointment-create-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-appointment-create-title">{{ __('facility.appointments.create.title') }}</h2><p>{{ __('facility.appointments.create.description') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility.appointments.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form method="POST" action="{{ route('facility.appointments.store') }}" data-facility-ajax data-appointment-form data-availability-url="{{ route('facility.appointments.availability') }}" data-patient-lookup-url="{{ route('facility.appointments.patient-lookup') }}" data-thera-patients-url="{{ route('facility.appointments.thera-patients') }}">
            @csrf
            <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="patient_mode" value="thera" data-appointment-patient-mode>
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full"><label for="appointment-create-service">{{ __('facility.appointments.create.doctor_service') }}</label><select id="appointment-create-service" name="doctor_service_id" required data-appointment-service><option value="">{{ __('facility.appointments.create.choose_doctor_service') }}</option>@foreach($bookableServices as $service)<option value="{{ $service->id }}">{{ $service->doctorFacility->doctor->name }} — {{ $service->name }} — {{ App\Models\DoctorAppointment::formatMoney($service->price_minor, $service->currency) }} {{ $service->currency }}</option>@endforeach</select></div>
                <div><label for="appointment-create-date">{{ __('facility.appointments.create.date') }}</label><input id="appointment-create-date" type="date" name="date" min="{{ $today }}" max="{{ $maxDate }}" value="{{ $day->lessThan(now(config('thera.schedule_timezone'))->startOfDay()) ? $today : $day->toDateString() }}" required data-appointment-date></div>
                <div><label for="appointment-create-time">{{ __('facility.appointments.create.available_time') }}</label><select id="appointment-create-time" name="time" required data-appointment-time disabled><option value="">{{ __('facility.appointments.create.choose_service_date') }}</option></select></div>
                <div class="facility-appointment-slot-note facility-form-full" data-appointment-availability-note><span class="material-symbols-outlined">info</span><p>{{ __('facility.appointments.create.availability_hint') }}</p></div>
                <section class="facility-form-full facility-patient-mode" aria-labelledby="appointment-patient-mode-title">
                    <div class="facility-patient-mode-heading"><div><h3 id="appointment-patient-mode-title">{{ __('facility.appointments.create.patient_selection') }}</h3><p>{{ __('facility.appointments.create.patient_selection_hint') }}</p></div></div>
                    <div class="facility-patient-mode-options" role="group" aria-label="{{ __('facility.appointments.create.patient_status') }}">
                        <button type="button" class="facility-patient-mode-option is-active" data-appointment-patient-mode-choice="thera" aria-pressed="true"><span class="material-symbols-outlined">person_search</span><span><strong>{{ __('facility.appointments.create.existing_patient') }}</strong><small>{{ __('facility.appointments.create.existing_patient_hint') }}</small></span></button>
                        <button type="button" class="facility-patient-mode-option" data-appointment-patient-mode-choice="new_thera" aria-pressed="false"><span class="material-symbols-outlined">person_add</span><span><strong>{{ __('facility.appointments.create.new_patient') }}</strong><small>{{ __('facility.appointments.create.new_patient_hint') }}</small></span></button>
                    </div>
                </section>
                <div class="facility-form-full facility-thera-patient-choice" data-appointment-existing-patient-fields><label for="appointment-thera-patient">{{ __('facility.appointments.create.choose_patient') }}</label><select id="appointment-thera-patient" name="thera_patient_id" data-thera-patient-picker-url data-placeholder="{{ __('facility.appointments.create.patient_placeholder') }}"><option value=""></option></select><p class="facility-form-help">{{ __('facility.appointments.create.patient_help') }}</p></div>
                <fieldset class="facility-form-full facility-new-patient-fields" data-appointment-new-patient-fields hidden disabled>
                    <legend>{{ __('facility.appointments.create.new_patient_data') }}</legend>
                    <div class="facility-new-patient-grid">
                        <div><label for="appointment-patient-name">{{ __('facility.appointments.create.patient_name') }}</label><input id="appointment-patient-name" name="patient_name" maxlength="150" required autocomplete="name" placeholder="{{ __('facility.appointments.create.patient_name_placeholder') }}"></div>
                        <div><label for="appointment-patient-phone">{{ __('facility.appointments.create.patient_phone') }}</label><input id="appointment-patient-phone" name="patient_phone" maxlength="16" required inputmode="tel" dir="ltr" placeholder="+962790000000" data-appointment-patient-phone></div>
                        <div class="facility-appointment-patient-lookup facility-form-full" data-appointment-patient-lookup hidden><span class="material-symbols-outlined">person_search</span><p></p></div>
                        <div class="facility-form-full" data-appointment-patient-email-field><label for="appointment-patient-email">{{ __('facility.appointments.create.patient_email') }}</label><input id="appointment-patient-email" name="patient_email" maxlength="255" type="email" dir="ltr" autocomplete="email" placeholder="patient@example.com" data-appointment-patient-email><p class="facility-form-help">{{ __('facility.appointments.create.patient_email_help') }}</p></div>
                    </div>
                </fieldset>
                <div class="facility-form-full"><label for="appointment-create-notes">{{ __('facility.appointments.create.notes') }}</label><textarea id="appointment-create-notes" name="notes" rows="3" maxlength="1000" placeholder="{{ __('facility.appointments.create.notes_placeholder') }}"></textarea></div>
                <div class="facility-appointment-privacy-note facility-form-full"><span class="material-symbols-outlined">shield_lock</span><p>{{ __('facility.appointments.create.privacy') }}</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility.appointments.cancel') }}</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">event_available</span>{{ __('facility.appointments.create.confirm') }}</button></footer>
        </form>
    </section>
</div>

<div id="facility-appointment-edit-modal" class="facility-onboarding-modal rs-reschedule-modal" role="dialog" aria-modal="true" aria-labelledby="facility-appointment-edit-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-appointment-edit-title">{{ __('facility.appointments.edit.title') }}</h2><p>{{ __('facility.appointments.edit.description') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility.appointments.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-appointment-edit-form" method="POST" action="" data-facility-ajax data-appointment-form data-availability-url="{{ route('facility.appointments.availability') }}">
            @csrf @method('PUT')
            <input type="hidden" name="revision" value="" data-appointment-revision>
            <input type="hidden" value="" data-appointment-id>
            <input type="hidden" name="doctor_service_id" value="" data-appointment-service>
            <input type="hidden" name="time" value="" data-appointment-time>
            <input type="hidden" name="notes" value="">
            <div class="facility-onboarding-modal-body">
                <div class="rs-detail-band">
                    <div><small>{{ __('facility.appointments.edit.patient_booking') }}</small><strong data-appointment-patient></strong></div>
                    <div><small>{{ __('facility.appointments.edit.current') }}</small><strong data-appointment-current></strong></div>
                    <div><small>{{ __('facility.appointments.edit.doctor_service') }}</small><strong data-appointment-doctor-service></strong></div>
                    <div><small>{{ __('facility.appointments.edit.status') }}</small><strong data-appointment-status-label></strong></div>
                </div>
                <div class="rs-picker-area">
                    <div><label class="rs-label" for="appointment-edit-date">{{ __('facility.appointments.edit.new_date') }}</label><input class="rs-input" id="appointment-edit-date" type="date" name="date" min="{{ $today }}" max="{{ $maxDate }}" required data-appointment-date><p class="rs-help">{{ __('facility.appointments.edit.availability_help') }}</p></div>
                    <div><label class="rs-label">{{ __('facility.appointments.edit.doctor') }}</label><div class="rs-fixed-doctor" data-appointment-doctor></div><p class="rs-help">{{ __('facility.appointments.edit.doctor_change_help') }}</p></div>
                </div>
                <div class="rs-availability-note" data-appointment-availability-note><span class="material-symbols-outlined">info</span><p>{{ __('facility.appointments.edit.capacity_recheck') }}</p></div>
                <label class="rs-label">{{ __('facility.appointments.edit.choose_time') }}</label>
                <div class="rs-slots" data-appointment-slots><div class="rs-slots-empty">{{ __('facility.appointments.edit.choose_date') }}</div></div>
                <div class="rs-review no-slot" data-appointment-review>
                    <div><small>{{ __('facility.appointments.edit.old') }}</small><b data-appointment-old-summary>—</b></div>
                    <div><small>{{ __('facility.appointments.edit.new') }}</small><b data-appointment-new-summary>{{ __('facility.appointments.edit.not_selected') }}</b></div>
                </div>
                <div class="rs-reason-field"><label class="rs-label" for="appointment-edit-reason">{{ __('facility.appointments.edit.reason') }}</label><textarea id="appointment-edit-reason" name="reason" rows="2" maxlength="500" required placeholder="{{ __('facility.appointments.edit.reason_placeholder') }}"></textarea></div>
                <label class="rs-check"><input type="checkbox" data-appointment-acknowledge><span>{{ __('facility.appointments.edit.acknowledgement') }}</span></label>
            </div>
            <footer><button type="button" class="rs-btn" data-facility-modal-close>{{ __('facility.appointments.close') }}</button><button type="submit" class="rs-btn primary" data-appointment-reschedule-submit disabled>{{ __('facility.appointments.edit.confirm') }} <span class="material-symbols-outlined">{{ app()->isLocale('ar') ? 'arrow_back' : 'arrow_forward' }}</span></button></footer>
        </form>
    </section>
</div>

<div id="facility-appointment-status-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-appointment-status-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card">
        <header><div><h2 id="facility-appointment-status-title">{{ __('facility.appointments.status_modal.title') }}</h2><p id="facility-appointment-status-subtitle">{{ __('facility.appointments.status_modal.subtitle') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility.appointments.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-appointment-status-form" method="POST" action="" data-facility-ajax>
            @csrf @method('PATCH')
            <input type="hidden" name="action" value="">
            <input type="hidden" name="revision" value="">
            <div class="facility-onboarding-modal-body"><label for="facility-appointment-status-reason">{{ __('facility.appointments.status_modal.reason') }}</label><textarea id="facility-appointment-status-reason" name="reason" rows="4" maxlength="500" required placeholder="{{ __('facility.appointments.status_modal.reason_placeholder') }}"></textarea><div class="facility-appointment-warning"><span class="material-symbols-outlined">history</span><p>{{ __('facility.appointments.status_modal.warning') }}</p></div></div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility.appointments.status_modal.back') }}</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">check</span><span data-status-submit-label>{{ __('facility.appointments.status_modal.confirm') }}</span></button></footer>
        </form>
    </section>
</div>
</body>
</html>
