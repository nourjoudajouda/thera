<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('facility.doctors.index.title') }}</title>
    @include('facility.partials.assets')
    <script>window.facilityDoctorTranslations = {{ Illuminate\Support\Js::from(__('facility.doctors.index.javascript')) }};</script>
    <script src="{{ asset('js/facility-doctors.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')
@php
    $specialtyName = static fn (?App\Models\Specialty $specialty): string => (app()->isLocale('en') ? ($specialty?->name_en ?: $specialty?->name_ar) : $specialty?->name_ar) ?: __('facility.doctors.index.not_specified');
    $roleLabel = static fn (string $role): string => match ($role) {
        'طبيب معالج' => __('facility.doctors.index.roles.treating'),
        'طبيب زائر' => __('facility.doctors.index.roles.visiting'),
        default => $role,
    };
@endphp

<main class="facility-main facility-doctors-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('facility.doctors.index.breadcrumb') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('facility.doctors.index.home') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>{{ __('facility.doctors.index.doctors') }}</strong>
    </nav>

    <section class="facility-doctors-heading">
        <div>
            <span class="facility-doctors-eyebrow">{{ __('facility.doctors.index.eyebrow') }}</span>
            <h1>{{ __('facility.doctors.index.heading') }}</h1>
            <p>{{ __('facility.doctors.index.heading_description') }}</p>
        </div>
        <button type="button" class="facility-primary-button" data-facility-modal-open="doctor-invitation-modal">
            <span class="material-symbols-outlined">person_add</span>
            {{ __('facility.doctors.index.invite_doctor') }}
        </button>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="facility-alert facility-alert-error" role="alert">
            <span class="material-symbols-outlined">error</span>
            <div><strong>{{ __('facility.doctors.index.operation_failed') }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        </div>
    @endif

    <section class="facility-doctor-metrics" aria-label="{{ __('facility.doctors.index.summary') }}">
        <article class="facility-doctor-metric is-total">
            <span class="material-symbols-outlined">groups</span>
            <div><strong>{{ $counts['total'] }}</strong><span>{{ __('facility.doctors.index.metrics.total') }}</span><small>{{ __('facility.doctors.index.metrics.total_hint') }}</small></div>
        </article>
        <article class="facility-doctor-metric is-active">
            <span class="material-symbols-outlined">verified_user</span>
            <div><strong>{{ $counts['active'] }}</strong><span>{{ __('facility.doctors.index.metrics.active') }}</span><small>{{ __('facility.doctors.index.metrics.active_hint') }}</small></div>
        </article>
        <article class="facility-doctor-metric is-pending">
            <span class="material-symbols-outlined">mark_email_unread</span>
            <div><strong>{{ $counts['pending'] }}</strong><span>{{ __('facility.doctors.index.metrics.pending') }}</span><small>{{ __('facility.doctors.index.metrics.pending_hint') }}</small></div>
        </article>
        <article class="facility-doctor-metric is-suspended">
            <span class="material-symbols-outlined">pause_circle</span>
            <div><strong>{{ $counts['suspended'] }}</strong><span>{{ __('facility.doctors.index.metrics.suspended') }}</span><small>{{ __('facility.doctors.index.metrics.suspended_hint') }}</small></div>
        </article>
    </section>

    <section class="facility-panel facility-doctors-panel">
        <header class="facility-doctors-panel-head">
            <div>
                <h2>{{ __('facility.doctors.index.list') }}</h2>
                <p>{{ __('facility.doctors.index.list_description') }}</p>
            </div>
            <span><span class="material-symbols-outlined">stethoscope</span><b id="facility-doctors-visible-count">{{ __('facility.doctors.index.doctor_count', ['count' => $counts['total']]) }}</b></span>
        </header>

        <div class="facility-doctors-filters" role="search" aria-label="{{ __('facility.doctors.index.filter_label') }}">
            <label class="facility-doctors-search" for="facility-doctor-search">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                <input id="facility-doctor-search" type="search" autocomplete="off" placeholder="{{ __('facility.doctors.index.search_placeholder') }}">
            </label>
            <select id="facility-doctor-specialty-filter" aria-label="{{ __('facility.doctors.index.specialty_filter') }}">
                <option value="all">{{ __('facility.doctors.index.all_specialties') }}</option>
                @foreach ($facilitySpecialties as $specialty)
                    <option value="{{ $specialty->id }}">{{ $specialtyName($specialty) }}</option>
                @endforeach
            </select>
            <select id="facility-doctor-status-filter" aria-label="{{ __('facility.doctors.index.status_filter') }}">
                <option value="all">{{ __('facility.doctors.index.all_statuses') }}</option>
                <option value="active">{{ __('facility.doctors.index.statuses.active') }}</option>
                <option value="pending">{{ __('facility.doctors.index.statuses.pending') }}</option>
                <option value="suspended">{{ __('facility.doctors.index.statuses.suspended') }}</option>
                <option value="rejected">{{ __('facility.doctors.index.statuses.rejected') }}</option>
                <option value="cancelled">{{ __('facility.doctors.index.statuses.cancelled') }}</option>
            </select>
            <button id="facility-doctor-reset-filters" class="facility-doctors-reset" type="button" aria-label="{{ __('facility.doctors.index.reset_filters') }}" title="{{ __('facility.doctors.index.reset_filters') }}">
                <span class="material-symbols-outlined">restart_alt</span>
            </button>
        </div>

        <div class="facility-doctors-table-wrap">
            <table class="facility-doctors-table">
                <thead>
                <tr><th>{{ __('facility.doctors.index.columns.doctor') }}</th><th>{{ __('facility.doctors.index.columns.specialty') }}</th><th>{{ __('facility.doctors.index.columns.role') }}</th><th>{{ __('facility.doctors.index.columns.services') }}</th><th>{{ __('facility.doctors.index.columns.capacity') }}</th><th>{{ __('facility.doctors.index.columns.status') }}</th><th>{{ __('facility.doctors.index.columns.actions') }}</th></tr>
                </thead>
                <tbody>
                @foreach ($memberships as $membership)
                    @php
                        $doctorSpecialty = $membership->doctor->primarySpecialtyAssignment?->specialty;
                        $statusLabel = match ($membership->membership_status) {
                            'active' => __('facility.doctors.index.statuses.active'),
                            'suspended' => __('facility.doctors.index.statuses.suspended'),
                            'ended' => __('facility.doctors.index.statuses.ended'),
                            default => __('facility.doctors.index.statuses.membership_pending'),
                        };
                    @endphp
                    <tr data-doctor-record data-search="{{ $membership->doctor->name }} {{ $membership->doctor->email }} {{ $specialtyName($doctorSpecialty) }}" data-specialty="{{ $doctorSpecialty?->id ?: 'none' }}" data-status="{{ $membership->membership_status }}">
                        <td>
                            <div class="facility-doctor-identity">
                                <span>{{ mb_substr($membership->doctor->name, 0, 1) }}</span>
                                <div><strong>{{ $membership->doctor->name }}</strong><small dir="ltr">{{ $membership->doctor->email }}</small></div>
                            </div>
                        </td>
                        <td><strong>{{ $specialtyName($doctorSpecialty) }}</strong><small>{{ $membership->doctor->verification_status === 'verified' ? __('facility.doctors.index.verified_profile') : __('facility.doctors.index.verification_incomplete') }}</small></td>
                        <td>{{ $roleLabel($membership->role) }}</td>
                        <td>{{ __('facility.doctors.index.active_services', ['count' => $membership->active_services_count]) }}</td>
                        <td>{{ $membership->schedule?->is_active ? __('facility.doctors.index.appointment_capacity', ['count' => $membership->schedule->daily_capacity]) : __('facility.doctors.index.not_specified') }}</td>
                        <td><span class="facility-doctor-status is-{{ $membership->membership_status }}">{{ $statusLabel }}</span></td>
                        <td>
                            <div class="facility-doctor-actions">
                                <a href="{{ route('facility.doctors.show', $membership) }}" aria-label="{{ __('facility.doctors.index.view_membership', ['name' => $membership->doctor->name]) }}" title="{{ __('facility.doctors.index.membership_details') }}"><span class="material-symbols-outlined">manage_accounts</span></a>
                                @if (in_array($membership->membership_status, ['active', 'suspended', 'pending'], true))
                                    <button type="button" data-doctor-membership-edit data-facility-modal-open="doctor-membership-modal" data-action="{{ route('facility.doctors.update', $membership) }}" data-name="{{ $membership->doctor->name }}" data-role="{{ $membership->role }}" data-status="{{ $membership->membership_status === 'pending' ? 'active' : $membership->membership_status }}" aria-label="{{ __('facility.doctors.index.edit_membership_for', ['name' => $membership->doctor->name]) }}" title="{{ __('facility.doctors.index.edit_membership') }}"><span class="material-symbols-outlined">settings</span></button>
                                @endif
                                @if ($membership->membership_status === 'pending')
                                    <form method="POST" action="{{ route('facility.doctors.destroy', $membership) }}" data-facility-ajax data-facility-confirm="{{ __('facility.doctors.index.reject_title') }}" data-facility-confirm-text="{{ __('facility.doctors.index.reject_text', ['name' => $membership->doctor->name]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="is-danger" aria-label="{{ __('facility.doctors.index.reject_for', ['name' => $membership->doctor->name]) }}" title="{{ __('facility.doctors.index.reject') }}"><span class="material-symbols-outlined">person_remove</span></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach

                @foreach ($invitations as $invitation)
                    @php
                        $invitationStatusLabel = match ($invitation->status) {
                            App\Models\FacilityDoctorInvitation::STATUS_REJECTED => __('facility.doctors.index.statuses.rejected'),
                            App\Models\FacilityDoctorInvitation::STATUS_CANCELLED => __('facility.doctors.index.statuses.cancelled'),
                            default => __('facility.doctors.index.statuses.invitation_pending'),
                        };
                    @endphp
                    <tr data-doctor-record data-search="{{ $invitation->name }} {{ $invitation->email }} {{ $specialtyName($invitation->specialty) }}" data-specialty="{{ $invitation->specialty_id }}" data-status="{{ $invitation->status }}">
                        <td>
                            <div class="facility-doctor-identity is-invited">
                                <span>{{ mb_substr($invitation->name, 0, 1) }}</span>
                                <div><strong>{{ $invitation->name }}</strong><small dir="ltr">{{ $invitation->email }}</small></div>
                            </div>
                        </td>
                        <td><strong>{{ $specialtyName($invitation->specialty) }}</strong><small>{{ $invitation->doctor_id ? __('facility.doctors.index.registered_doctor') : __('facility.doctors.index.awaiting_account') }}</small></td>
                        <td>{{ $roleLabel($invitation->role) }}</td>
                        <td>—</td>
                        <td>—</td>
                        <td><span class="facility-doctor-status is-{{ $invitation->status }}">{{ $invitationStatusLabel }}</span>@if($invitation->responded_at)<small>{{ $invitation->responded_at->format('Y/m/d H:i') }}</small>@endif</td>
                        <td>
                            <div class="facility-doctor-actions">
                                @if ($invitation->status === App\Models\FacilityDoctorInvitation::STATUS_PENDING)
                                    <form method="POST" action="{{ route('facility.doctor-invitations.destroy', $invitation) }}" data-facility-ajax data-facility-confirm="{{ __('facility.doctors.index.cancel_invitation_title') }}" data-facility-confirm-text="{{ __('facility.doctors.index.cancel_invitation_text', ['name' => $invitation->name]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="is-danger" aria-label="{{ __('facility.doctors.index.cancel_invitation_for', ['name' => $invitation->name]) }}" title="{{ __('facility.doctors.index.cancel_invitation') }}"><span class="material-symbols-outlined">mail_lock</span></button>
                                    </form>
                                @else
                                    <span class="facility-invitation-history-label"><span class="material-symbols-outlined">history</span>{{ __('facility.doctors.index.saved_in_history') }}</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="facility-doctors-mobile">
            @foreach ($memberships as $membership)
                @php
                    $doctorSpecialty = $membership->doctor->primarySpecialtyAssignment?->specialty;
                    $statusLabel = match ($membership->membership_status) { 'active' => __('facility.doctors.index.statuses.active'), 'suspended' => __('facility.doctors.index.statuses.suspended'), 'ended' => __('facility.doctors.index.statuses.ended'), default => __('facility.doctors.index.statuses.membership_pending') };
                @endphp
                <article data-doctor-record data-search="{{ $membership->doctor->name }} {{ $membership->doctor->email }} {{ $specialtyName($doctorSpecialty) }}" data-specialty="{{ $doctorSpecialty?->id ?: 'none' }}" data-status="{{ $membership->membership_status }}">
                    <header><div class="facility-doctor-identity"><span>{{ mb_substr($membership->doctor->name, 0, 1) }}</span><div><strong>{{ $membership->doctor->name }}</strong><small dir="ltr">{{ $membership->doctor->email }}</small></div></div><span class="facility-doctor-status is-{{ $membership->membership_status }}">{{ $statusLabel }}</span></header>
                    <dl><div><dt>{{ __('facility.doctors.index.mobile.specialty') }}</dt><dd>{{ $specialtyName($doctorSpecialty) }}</dd></div><div><dt>{{ __('facility.doctors.index.mobile.role') }}</dt><dd>{{ $roleLabel($membership->role) }}</dd></div><div><dt>{{ __('facility.doctors.index.mobile.active_services') }}</dt><dd>{{ $membership->active_services_count }}</dd></div><div><dt>{{ __('facility.doctors.index.mobile.capacity') }}</dt><dd>{{ $membership->schedule?->is_active ? __('facility.doctors.index.appointment_capacity', ['count' => $membership->schedule->daily_capacity]) : __('facility.doctors.index.not_specified') }}</dd></div></dl>
                    <footer>
                        <a href="{{ route('facility.doctors.show', $membership) }}" class="facility-secondary-button"><span class="material-symbols-outlined">manage_accounts</span>{{ __('facility.doctors.index.membership_details') }}</a>
                        @if (in_array($membership->membership_status, ['active', 'suspended', 'pending'], true))
                            <button type="button" class="facility-secondary-button" data-doctor-membership-edit data-facility-modal-open="doctor-membership-modal" data-action="{{ route('facility.doctors.update', $membership) }}" data-name="{{ $membership->doctor->name }}" data-role="{{ $membership->role }}" data-status="{{ $membership->membership_status === 'pending' ? 'active' : $membership->membership_status }}"><span class="material-symbols-outlined">settings</span>{{ __('facility.doctors.index.edit_membership') }}</button>
                        @endif
                    </footer>
                </article>
            @endforeach
            @foreach ($invitations as $invitation)
                @php
                    $invitationStatusLabel = match ($invitation->status) {
                        App\Models\FacilityDoctorInvitation::STATUS_REJECTED => __('facility.doctors.index.statuses.rejected'),
                        App\Models\FacilityDoctorInvitation::STATUS_CANCELLED => __('facility.doctors.index.statuses.cancelled'),
                        default => __('facility.doctors.index.statuses.invitation_pending'),
                    };
                @endphp
                <article data-doctor-record data-search="{{ $invitation->name }} {{ $invitation->email }} {{ $specialtyName($invitation->specialty) }}" data-specialty="{{ $invitation->specialty_id }}" data-status="{{ $invitation->status }}">
                    <header><div class="facility-doctor-identity is-invited"><span>{{ mb_substr($invitation->name, 0, 1) }}</span><div><strong>{{ $invitation->name }}</strong><small dir="ltr">{{ $invitation->email }}</small></div></div><span class="facility-doctor-status is-{{ $invitation->status }}">{{ $invitationStatusLabel }}</span></header>
                    <dl><div><dt>{{ __('facility.doctors.index.mobile.specialty') }}</dt><dd>{{ $specialtyName($invitation->specialty) }}</dd></div><div><dt>{{ __('facility.doctors.index.mobile.role') }}</dt><dd>{{ $roleLabel($invitation->role) }}</dd></div><div><dt>{{ __('facility.doctors.index.mobile.services') }}</dt><dd>—</dd></div><div><dt>{{ __('facility.doctors.index.mobile.capacity') }}</dt><dd>—</dd></div></dl>
                    <footer>@if($invitation->status === App\Models\FacilityDoctorInvitation::STATUS_PENDING)<form method="POST" action="{{ route('facility.doctor-invitations.destroy', $invitation) }}" data-facility-ajax data-facility-confirm="{{ __('facility.doctors.index.cancel_invitation_title') }}" data-facility-confirm-text="{{ __('facility.doctors.index.cancel_invitation_text', ['name' => $invitation->name]) }}">@csrf @method('DELETE')<button type="submit" class="facility-secondary-button is-danger"><span class="material-symbols-outlined">mail_lock</span>{{ __('facility.doctors.index.cancel_invitation') }}</button></form>@else<span class="facility-invitation-history-label"><span class="material-symbols-outlined">history</span>{{ __('facility.doctors.index.saved_in_invitation_history') }}</span>@endif</footer>
                </article>
            @endforeach
        </div>

        <div id="facility-doctors-empty" class="facility-doctors-empty" @if ($counts['total'] > 0) hidden @endif>
            <span class="material-symbols-outlined">person_search</span>
            <strong>{{ __('facility.doctors.index.empty') }}</strong>
            <p>{{ __('facility.doctors.index.empty_hint') }}</p>
        </div>
    </section>
</main>

<div id="doctor-invitation-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-invitation-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-invitation-title">{{ __('facility.doctors.index.invitation.title') }}</h2><p>{{ __('facility.doctors.index.invitation.description') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility.doctors.index.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-doctor-invitation-form" method="POST" action="{{ route('facility.doctor-invitations.store') }}" data-facility-ajax>
            @csrf
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full">
                    <label for="invitation-doctor-id">{{ __('facility.doctors.index.invitation.search_registered') }}</label>
                    <select id="invitation-doctor-id" name="doctor_id" data-placeholder="{{ __('facility.doctors.index.invitation.search_placeholder') }}">
                        <option value="">{{ __('facility.doctors.index.invitation.unregistered') }}</option>
                        @foreach ($availableDoctors as $doctor)
                            <option value="{{ $doctor->id }}" data-name="{{ $doctor->name }}" data-email="{{ $doctor->email }}" data-specialty="{{ $doctor->primarySpecialtyAssignment?->specialty_id }}">{{ $doctor->name }} — {{ $doctor->email }}@if($doctor->primarySpecialtyAssignment?->specialty) — {{ $specialtyName($doctor->primarySpecialtyAssignment->specialty) }}@endif</option>
                        @endforeach
                    </select>
                    <small class="facility-field-help">{{ __('facility.doctors.index.invitation.search_help') }}</small>
                </div>
                <div id="invitation-manual-doctor-fields" class="facility-manual-doctor-fields facility-form-full">
                    <div><label for="invitation-doctor-name">{{ __('facility.doctors.index.invitation.name') }}</label><input id="invitation-doctor-name" name="name" maxlength="150" required placeholder="{{ __('facility.doctors.index.invitation.name_placeholder') }}"></div>
                    <div><label for="invitation-doctor-email">{{ __('facility.doctors.index.invitation.email') }}</label><input id="invitation-doctor-email" name="email" type="email" maxlength="255" required dir="ltr" placeholder="doctor@example.com"></div>
                </div>
                <div id="invitation-selected-doctor-note" class="facility-selected-doctor-note facility-form-full" hidden>
                    <span class="material-symbols-outlined">verified_user</span>
                    <div><strong id="invitation-selected-doctor-name"></strong><small id="invitation-selected-doctor-email" dir="ltr"></small><p>{{ __('facility.doctors.index.invitation.selected_help') }}</p></div>
                </div>
                <div><label for="invitation-specialty-id">{{ __('facility.doctors.index.invitation.specialty') }}</label><select id="invitation-specialty-id" name="specialty_id" required><option value="">{{ __('facility.doctors.index.invitation.choose_specialty') }}</option>@foreach ($invitationSpecialties as $specialty)<option value="{{ $specialty->id }}">{{ $specialtyName($specialty) }}@unless($facilitySpecialties->contains('id', $specialty->id)) — {{ __('facility.doctors.index.invitation.doctor_specialty') }}@endunless</option>@endforeach</select></div>
                <div><label for="invitation-role">{{ __('facility.doctors.index.invitation.role') }}</label><select id="invitation-role" name="role" required><option value="طبيب معالج">{{ __('facility.doctors.index.roles.treating') }}</option><option value="طبيب زائر">{{ __('facility.doctors.index.roles.visiting') }}</option></select></div>
                <div class="facility-doctor-invitation-note facility-form-full"><span class="material-symbols-outlined">shield_person</span><p>{{ __('facility.doctors.index.invitation.note') }}</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility.doctors.index.cancel') }}</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">send</span>{{ __('facility.doctors.index.invitation.create') }}</button></footer>
        </form>
    </section>
</div>

<div id="doctor-membership-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-membership-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card">
        <header><div><h2 id="doctor-membership-title">{{ __('facility.doctors.index.membership.title') }}</h2><p id="doctor-membership-subtitle">{{ __('facility.doctors.index.membership.description') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility.doctors.index.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-doctor-membership-form" method="POST" action="" data-facility-ajax>
            @csrf
            @method('PATCH')
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div><label for="doctor-membership-role">{{ __('facility.doctors.index.membership.role') }}</label><select id="doctor-membership-role" name="role" required><option value="طبيب معالج">{{ __('facility.doctors.index.roles.treating') }}</option><option value="طبيب زائر">{{ __('facility.doctors.index.roles.visiting') }}</option></select></div>
                <div><label for="doctor-membership-status">{{ __('facility.doctors.index.membership.status') }}</label><select id="doctor-membership-status" name="membership_status" required><option value="active">{{ __('facility.doctors.index.statuses.active') }}</option><option value="suspended">{{ __('facility.doctors.index.statuses.suspended') }}</option></select></div>
                <div class="facility-doctor-invitation-note facility-form-full"><span class="material-symbols-outlined">info</span><p>{{ __('facility.doctors.index.membership.note') }}</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility.doctors.index.cancel') }}</button><button type="submit" class="facility-primary-button">{{ __('facility.doctors.index.membership.save') }}</button></footer>
        </form>
    </section>
</div>
</body>
</html>
