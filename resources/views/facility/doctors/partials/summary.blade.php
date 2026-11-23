@php
    $readinessItems = collect([
        [
            'label' => __('facility_doctors.doctor_membership'),
            'description' => $membership->membership_status === App\Models\DoctorFacility::STATUS_ACTIVE ? __('facility_doctors.the_membership_is_active_at_the_center') : __('facility_doctors.activate_the_membership_to_enable_operations_and'),
            'ready' => $membership->membership_status === App\Models\DoctorFacility::STATUS_ACTIVE,
            'icon' => 'badge',
        ],
        [
            'label' => __('facility_doctors.professional_verification'),
            'description' => $membership->doctor->verification_status === 'verified' ? __('facility_doctors.the_doctor_is_verified_in_thera') : __('facility_doctors.the_doctors_professional_verification_is_incomplete'),
            'ready' => $membership->doctor->verification_status === 'verified',
            'icon' => 'verified',
        ],
        [
            'label' => __('facility_doctors.available_services'),
            'description' => $activeServicesCount > 0 ? $activeServicesCount.__('facility_doctors.services_available_for_booking') : __('facility_doctors.link_and_activate_at_least_one_service'),
            'ready' => $activeServicesCount > 0,
            'icon' => 'medical_services',
            'url' => route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']),
        ],
        [
            'label' => __('facility_doctors.working_schedule'),
            'description' => $hasOperationalSchedule ? $scheduleSummary['days'].__('facility_doctors.working_days_with_capacity_for').$membership->schedule->daily_capacity.__('facility_doctors.appointments_per_day') : __('facility_doctors.complete_the_working_days_and_daily_capacity'),
            'ready' => $hasOperationalSchedule,
            'icon' => 'calendar_month',
            'url' => route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']),
        ],
        [
            'label' => __('facility_doctors.center_bookings'),
            'description' => $membership->facility->is_active && $membership->facility->bookings_enabled ? __('facility_doctors.the_center_is_active_and_accepts_bookings') : __('facility_doctors.activate_the_center_and_enable_bookings_first'),
            'ready' => $membership->facility->is_active && $membership->facility->bookings_enabled,
            'icon' => 'event_available',
        ],
    ]);
    $readyItemsCount = $readinessItems->where('ready', true)->count();
@endphp

<section class="facility-membership-summary-grid" aria-label="{{ __('facility_doctors.membership_details_summary') }}">
    <article class="facility-panel facility-membership-overview-panel">
        <header class="facility-membership-summary-head">
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">assignment_ind</span>
                <div>
                    <h2>{{ __('facility_doctors.center_membership_information') }}</h2>
                    <p>{{ __('facility_doctors.membership_description', ['facility' => $membership->facility->name]) }}</p>
                </div>
            </div>
            @if ($isConfigurable)
                <button type="button" class="facility-secondary-button" data-facility-modal-open="doctor-membership-edit-modal">
                    <span class="material-symbols-outlined">edit</span>
                    {{ __('facility_doctors.edit_membership') }}
                </button>
            @endif
        </header>

        <dl class="facility-membership-details-list">
            <div><dt>{{ __('facility_doctors.membership_number') }}</dt><dd><bdi dir="ltr">M-{{ str_pad((string) $membership->id, 6, '0', STR_PAD_LEFT) }}</bdi></dd></div>
            <div><dt>{{ __('facility_doctors.role_at_the_center_197') }}</dt><dd>{{ $roleLabel }}</dd></div>
            <div><dt>{{ __('facility_doctors.approved_specialty') }}</dt><dd>{{ $specialtyName($specialty) }}</dd></div>
            <div><dt>{{ __('facility_doctors.membership_status') }}</dt><dd><span class="facility-doctor-status is-{{ $membership->membership_status }}">{{ $membershipStatusLabel }}</span></dd></div>
            <div><dt>{{ __('facility_doctors.membership_start_date') }}</dt><dd><bdi dir="ltr">{{ $membership->created_at?->format('Y/m/d') ?: '—' }}</bdi></dd></div>
            <div><dt>{{ __('facility_doctors.public_visibility') }}</dt><dd>{{ $membership->is_public ? __('facility_doctors.visible_to_patients') : __('facility_doctors.hidden_from_patients') }}</dd></div>
            @if ($membership->termination_effective_on)
                <div><dt>{{ __('facility_doctors.relationship_end_date') }}</dt><dd><bdi dir="ltr">{{ $membership->termination_effective_on->format('Y/m/d') }}</bdi></dd></div>
                <div><dt>{{ __('facility_doctors.termination_status') }}</dt><dd>{{ $membership->terminated_at ? __('facility_doctors.completed_and_recorded') : __('facility_doctors.scheduled') }}</dd></div>
            @endif
        </dl>

        <div class="facility-membership-contact-card">
            <div><span class="material-symbols-outlined">mail</span><p><small>{{ __('facility_doctors.email_address') }}</small><strong><bdi dir="ltr">{{ $membership->doctor->email }}</bdi></strong></p></div>
            <div><span class="material-symbols-outlined">call</span><p><small>{{ __('facility_doctors.phone_number') }}</small><strong>@if ($membership->doctor->phone)<bdi dir="ltr">{{ $membership->doctor->phone }}</bdi>@else {{ __('facility_doctors.not_recorded') }} @endif</strong></p></div>
        </div>
    </article>

    <aside class="facility-panel facility-membership-readiness-panel">
        <header>
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">fact_check</span>
                <div><h2>{{ __('facility_doctors.booking_readiness') }}</h2><p>{{ __('facility_doctors.operational_requirements_for_accepting_appointments') }}</p></div>
            </div>
            <span class="facility-membership-readiness-score {{ $isBookingReady ? 'is-ready' : '' }}">{{ $readyItemsCount }}/{{ $readinessItems->count() }}</span>
        </header>

        <div class="facility-membership-readiness-track" aria-hidden="true"><span style="width: {{ ($readyItemsCount / $readinessItems->count()) * 100 }}%"></span></div>

        <ul class="facility-membership-readiness-list">
            @foreach ($readinessItems as $item)
                <li class="{{ $item['ready'] ? 'is-ready' : '' }}">
                    <span class="material-symbols-outlined">{{ $item['ready'] ? 'check_circle' : $item['icon'] }}</span>
                    <div><strong>{{ $item['label'] }}</strong><small>{{ $item['description'] }}</small></div>
                    @isset($item['url'])
                        <a href="{{ $item['url'] }}" data-facility-ajax-link aria-label="{{ __('facility_doctors.manage') }} {{ $item['label'] }}"><span class="material-symbols-outlined">arrow_back</span></a>
                    @endisset
                </li>
            @endforeach
        </ul>

        <p class="facility-membership-booking-state {{ $isBookingReady ? 'is-ready' : '' }}">
            <span class="material-symbols-outlined">{{ $isBookingReady ? 'event_available' : 'info' }}</span>
            {{ $isBookingReady ? __('facility_doctors.the_doctor_is_ready_to_receive_thera') : __('facility_doctors.complete_the_pending_requirements_before_enabling_doctor') }}
        </p>
    </aside>
</section>

<section class="facility-membership-summary-lower-grid">
    <article class="facility-panel facility-membership-staff-preview">
        <header class="facility-membership-summary-head">
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">group</span>
                <div><h2>{{ __('facility_doctors.operational_access') }}</h2><p>{{ __('facility_doctors.employees_authorized_to_work_on_this_doctors') }}</p></div>
            </div>
            <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'staff']) }}" class="facility-secondary-button" data-facility-ajax-link>{{ __('facility_doctors.manage_permissions') }}</a>
        </header>
        <div class="facility-membership-inline-stats">
            <div><strong>{{ $staffSummary['active'] }}</strong><span>{{ __('facility_doctors.authorized_employees') }}</span></div>
            <div><strong>{{ $staffSummary['permissions'] }}</strong><span>{{ __('facility_doctors.operational_permissions_in_use') }}</span></div>
        </div>
        <p class="facility-membership-scope-note"><span class="material-symbols-outlined">shield_lock</span>{{ __('facility_doctors.these_permissions_do_not_provide_clinical_access') }}</p>
    </article>

    <article class="facility-panel facility-membership-actions-panel">
        <header class="facility-membership-summary-head">
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">settings</span>
                <div><h2>{{ __('facility_doctors.membership_management') }}</h2><p>{{ __('facility_doctors.manage_the_role_and_operational_status_of') }}</p></div>
            </div>
        </header>

        @if ($isConfigurable)
            <button type="button" class="facility-membership-action-row" data-facility-modal-open="doctor-membership-edit-modal">
                <span class="material-symbols-outlined">manage_accounts</span>
                <span><strong>{{ __('facility_doctors.edit_role_or_membership_status') }}</strong><small>{{ __('facility_doctors.the_membership_may_be_temporarily_suspended_and') }}</small></span>
                <span class="material-symbols-outlined">arrow_back</span>
            </button>
        @else
            <div class="facility-membership-action-row is-disabled">
                <span class="material-symbols-outlined">hourglass_top</span>
                <span><strong>{{ __('facility_doctors.settings_currently_unavailable') }}</strong><small>{{ __('facility_doctors.available_after_the_membership_request_is_accepted') }}</small></span>
            </div>
        @endif

        @if ($isConfigurable)
            <button type="button" class="facility-membership-action-row is-danger" data-facility-modal-open="doctor-membership-termination-modal">
                <span class="material-symbols-outlined">link_off</span>
                <span><strong>{{ $membership->hasScheduledTermination() ? __('facility_doctors.change_scheduled_termination_date') : __('facility_doctors.end_relationship') }}</strong><small>{{ __('facility_doctors.termination_is_blocked_if_active_appointments_exist') }}</small></span>
                <span class="material-symbols-outlined">arrow_back</span>
            </button>
        @else
            <div class="facility-membership-action-row is-disabled is-danger">
                <span class="material-symbols-outlined">link_off</span>
                <span><strong>{{ __('facility_doctors.relationship_ended') }}</strong><small>{{ __('facility_doctors.previous_records_appointments_and_documents_are_preserved') }}</small></span>
                <span class="facility-membership-coming-soon">{{ __('facility_doctors.preserved') }}</span>
            </div>
        @endif
    </article>
</section>

@if ($isConfigurable)
    <div id="doctor-membership-edit-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-membership-edit-title" hidden>
        <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
        <section class="facility-onboarding-modal-card">
            <header>
                <div><h2 id="doctor-membership-edit-title">{{ __('facility_doctors.edit_doctor_membership') }}</h2><p>{{ __('facility_doctors.changes_apply_only_to_the_doctors_membership') }}</p></div>
                <button type="button" data-facility-modal-close aria-label="{{ __('facility_doctors.close') }}"><span class="material-symbols-outlined">close</span></button>
            </header>
            <form method="POST" action="{{ route('facility.doctors.update', $membership) }}" data-facility-ajax>
                @csrf
                @method('PATCH')
                <input type="hidden" name="context" value="summary">
                <div class="facility-onboarding-modal-body facility-form-grid">
                    <div class="facility-form-full">
                        <label for="doctor-membership-role">{{ __('facility_doctors.role_at_the_center_227') }}</label>
                        <select id="doctor-membership-role" name="role" required data-placeholder="{{ __('facility_doctors.search_for_a_role') }}">
                            <option value="طبيب معالج" @selected($membership->role === 'طبيب معالج')>{{ __('facility_doctors.treating_doctor') }}</option>
                            <option value="طبيب زائر" @selected($membership->role === 'طبيب زائر')>{{ __('facility_doctors.visiting_doctor') }}</option>
                        </select>
                    </div>
                    <div class="facility-form-full">
                        <label for="doctor-membership-status">{{ __('facility_doctors.membership_status_229') }}</label>
                        <select id="doctor-membership-status" name="membership_status" required data-placeholder="{{ __('facility_doctors.search_for_a_status') }}">
                            <option value="{{ App\Models\DoctorFacility::STATUS_ACTIVE }}" @selected($membership->membership_status === App\Models\DoctorFacility::STATUS_ACTIVE)>{{ __('facility_doctors.active_231') }}</option>
                            <option value="{{ App\Models\DoctorFacility::STATUS_SUSPENDED }}" @selected($membership->membership_status === App\Models\DoctorFacility::STATUS_SUSPENDED)>{{ __('facility_doctors.temporarily_suspended') }}</option>
                        </select>
                    </div>
                    <div class="facility-form-full facility-membership-modal-note">
                        <span class="material-symbols-outlined">info</span>
                        <p>{{ __('facility_doctors.suspending_the_membership_stops_public_visibility_and') }}</p>
                    </div>
                </div>
                <footer>
                    <button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility_doctors.cancel') }}</button>
                    <button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">save</span>{{ __('facility_doctors.save_changes') }}</button>
                </footer>
            </form>
        </section>
    </div>
@endif

@if ($isConfigurable)
    <div id="doctor-membership-termination-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-membership-termination-title" hidden>
        <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
        <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide facility-termination-modal-card">
            <header>
                <div><h2 id="doctor-membership-termination-title">{{ __('facility_doctors.end_doctor_relationship_with_center') }}</h2><p>{{ __('facility_doctors.the_system_preserves_previous_records_appointments_documents') }}</p></div>
                <button type="button" data-facility-modal-close aria-label="{{ __('facility_doctors.close') }}"><span class="material-symbols-outlined">close</span></button>
            </header>
            <form method="POST" action="{{ route('facility.doctors.termination.store', $membership) }}" data-facility-ajax data-thera-confirm="{{ __('facility_doctors.confirm_ending_the_doctor_relationship') }}" data-thera-confirm-text="{{ __('facility_doctors.booking_will_stop_from_the_selected_date') }}" data-thera-confirm-button="{{ __('facility_doctors.yes_save_termination') }}">
                @csrf
                <div class="facility-onboarding-modal-body">
                    <div class="facility-termination-impact" aria-label="{{ __('facility_doctors.current_termination_impact') }}">
                        <article><span class="material-symbols-outlined">event_busy</span><div><strong>{{ $terminationImpact['blocking_appointments'] }}</strong><small>{{ __('facility_doctors.active_appointments_from_today') }}</small></div></article>
                        <article><span class="material-symbols-outlined">admin_panel_settings</span><div><strong>{{ $terminationImpact['active_staff'] }}</strong><small>{{ __('facility_doctors.active_staff_authorizations') }}</small></div></article>
                    </div>

                    @if ($terminationImpact['blocking_appointments'] > 0)
                        <div class="facility-termination-warning" role="alert">
                            <span class="material-symbols-outlined">warning</span>
                            <p><strong>{{ __('facility_doctors.some_appointments_need_attention') }}</strong> {{ __('facility_doctors.choose_a_date_after_the_last_appointment') }} <a href="{{ route('facility.appointments.index', ['doctor_facility_id' => $membership->id]) }}" data-facility-ajax-link>{{ __('facility_doctors.view_doctor_appointments') }}</a></p>
                        </div>
                    @endif

                    <div class="facility-form-grid facility-termination-fields">
                        <div class="facility-form-full">
                            <label for="termination-effective-on">{{ __('facility_doctors.relationship_end_date_246') }}</label>
                            <input id="termination-effective-on" name="termination_effective_on" type="date" required min="{{ $today }}" max="{{ \Carbon\CarbonImmutable::parse($today)->addYear()->toDateString() }}" value="{{ $membership->termination_effective_on?->toDateString() ?? $today }}">
                            <small>{{ __('facility_doctors.the_membership_remains_active_before_this_date') }}</small>
                        </div>
                        <div class="facility-form-full">
                            <label for="termination-reason">{{ __('facility_doctors.reason_for_termination') }}</label>
                            <textarea id="termination-reason" name="termination_reason" required minlength="10" maxlength="1000" rows="4" placeholder="{{ __('facility_doctors.enter_a_clear_neutral_reason_to_preserve') }}">{{ $membership->termination_reason }}</textarea>
                        </div>
                    </div>

                    <label class="facility-termination-confirmation">
                        <input type="checkbox" name="financial_reviewed" value="1" required>
                        <span><strong>{{ __('facility_doctors.i_reviewed_the_related_collections_and_balances') }}</strong><small>{{ __('facility_doctors.this_confirmation_does_not_create_a_financial') }}</small></span>
                    </label>
                </div>
                <footer>
                    <button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility_doctors.cancel') }}</button>
                    <button type="submit" class="facility-primary-button facility-danger-button"><span class="material-symbols-outlined">link_off</span>{{ __('facility_doctors.save_and_end_relationship') }}</button>
                </footer>
            </form>
        </section>
    </div>
@endif
