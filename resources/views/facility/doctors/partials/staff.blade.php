<div class="facility-membership-note facility-staff-scope-note" role="note">
    <span class="material-symbols-outlined">shield_lock</span>
    <p><strong>{{ __('facility_doctors.limited_operational_permissions') }}</strong> {{ __('facility_doctors.this_authorization_covers_this_doctors_appointments_at') }}</p>
</div>

<section class="facility-schedule-summary facility-staff-summary" aria-label="{{ __('facility_doctors.authorized_staff_summary') }}">
    <article><span class="material-symbols-outlined">groups</span><div><strong>{{ $staffSummary['total'] }}</strong><b>{{ __('facility_doctors.total_employees') }}</b></div></article>
    <article><span class="material-symbols-outlined">verified_user</span><div><strong>{{ $staffSummary['active'] }}</strong><b>{{ __('facility_doctors.active_authorization') }}</b></div></article>
    <article><span class="material-symbols-outlined">key</span><div><strong>{{ $staffSummary['permissions'] }}</strong><b>{{ __('facility_doctors.permission_types_in_use') }}</b></div></article>
    <article><span class="material-symbols-outlined">history</span><div><strong>{{ $staffSummary['updated_at']?->locale(app()->getLocale())->diffForHumans() ?: '—' }}</strong><b>{{ __('facility_doctors.last_updated') }}</b></div></article>
</section>

@unless ($canManageStaff)
    <div class="facility-alert facility-alert-error" role="alert">
        <span class="material-symbols-outlined">lock</span>
        <div><strong>{{ __('facility_doctors.authorization_management_unavailable') }}</strong><p>{{ __('facility_doctors.an_active_administrative_role_and_an_accepted') }}</p></div>
    </div>
@endunless

<section class="facility-panel facility-staff-panel">
    <header class="facility-membership-panel-head">
        <div>
            <span class="facility-membership-panel-icon material-symbols-outlined">admin_panel_settings</span>
            <div><h2>{{ __('facility_doctors.staff_authorized_to_manage_appointments') }}</h2><p>{{ __('facility_doctors.choose_what_each_employee_can_do_with') }}</p></div>
        </div>
        <button type="button" class="facility-primary-button" data-doctor-staff-create data-facility-modal-open="doctor-staff-modal" @disabled(! $canManageStaff || $availableStaff->isEmpty())>
            <span class="material-symbols-outlined">person_add</span>
            {{ __('facility_doctors.add_employee') }}
        </button>
    </header>

    @if ($membership->staffAuthorizations->isEmpty())
        <div class="facility-membership-empty">
            <span class="material-symbols-outlined">manage_accounts</span>
            <strong>{{ __('facility_doctors.no_staff_are_authorized_for_this_doctor') }}</strong>
            <p>{{ $availableStaff->isEmpty() ? __('facility_doctors.add_staff_to_the_center_account_first') : __('facility_doctors.add_an_employee_and_grant_only_the') }}</p>
        </div>
    @else
        <div class="facility-doctors-table-wrap">
            <table class="facility-doctors-table facility-staff-table">
                <thead><tr><th>{{ __('facility_doctors.employee') }}</th><th>{{ __('facility_doctors.role_at_the_center') }}</th><th>{{ __('facility_doctors.appointment_permissions') }}</th><th>{{ __('facility_doctors.status') }}</th><th>{{ __('facility_doctors.last_updated') }}</th><th>{{ __('facility_doctors.actions') }}</th></tr></thead>
                <tbody>
                @foreach ($membership->staffAuthorizations as $authorization)
                    <tr>
                        <td>
                            <div class="facility-staff-identity"><span>{{ mb_substr($authorization->facilityUser->name, 0, 1) }}</span><div><strong>{{ $authorization->facilityUser->name }}</strong><small dir="ltr">{{ $authorization->facilityUser->email }}</small></div></div>
                        </td>
                        <td><strong>{{ __('facility.roles.'.$authorization->facilityUser->role) }}</strong></td>
                        <td><div class="facility-staff-permissions">@foreach ($authorization->permissions as $permission)<span>{{ __('facility_doctors.permissions.'.$permission) }}</span>@endforeach</div></td>
                        <td><span class="facility-doctor-status {{ $authorization->is_active ? 'is-active' : 'is-suspended' }}">{{ $authorization->is_active ? __('facility_doctors.active') : __('facility_doctors.revoked') }}</span></td>
                        <td>
                            <strong>{{ $authorization->updated_at->locale(app()->getLocale())->diffForHumans() }}</strong>
                            <small>{{ $authorization->latestEvent?->actor?->name ? __('facility_doctors.by').$authorization->latestEvent->actor->name : __('facility_doctors.preserved_record') }}</small>
                        </td>
                        <td>
                            <div class="facility-doctor-actions">
                                <button type="button" data-doctor-staff-edit data-facility-modal-open="doctor-staff-modal" data-action="{{ route('facility.doctors.staff-authorizations.update', [$membership, $authorization]) }}" data-name="{{ $authorization->facilityUser->name }}" data-permissions='@json($authorization->permissions)' data-active="{{ $authorization->is_active ? '1' : '0' }}" aria-label="{{ __('facility_doctors.edit_permissions_for') }} {{ $authorization->facilityUser->name }}" title="{{ __('facility_doctors.edit_permissions') }}" @disabled(! $canManageStaff)><span class="material-symbols-outlined">edit</span></button>
                                @if ($authorization->is_active)
                                    <form method="POST" action="{{ route('facility.doctors.staff-authorizations.destroy', [$membership, $authorization]) }}" data-facility-ajax data-facility-confirm="{{ __('facility_doctors.revoke_employee_authorization') }}" data-facility-confirm-text="{{ __('facility_doctors.revoke_text', ['name' => $authorization->facilityUser->name]) }}" data-facility-confirm-button="{{ __('facility_doctors.yes_revoke_authorization') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="is-danger" aria-label="{{ __('facility_doctors.revoke_authorization_for') }} {{ $authorization->facilityUser->name }}" title="{{ __('facility_doctors.revoke_authorization') }}" @disabled(! $canManageStaff)><span class="material-symbols-outlined">person_remove</span></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <footer class="facility-membership-panel-footer">
        <span class="material-symbols-outlined">fact_check</span>
        <p>{{ __('facility_doctors.grants_changes_and_revocations_are_recorded_automatically') }}</p>
    </footer>
</section>

<div id="doctor-staff-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-staff-modal-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-staff-modal-title">{{ __('facility_doctors.authorize_employee') }}</h2><p id="doctor-staff-modal-subtitle">{{ __('facility_doctors.choose_an_employee_and_grant_the_minimum') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility_doctors.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="doctor-staff-form" method="POST" action="{{ route('facility.doctors.staff-authorizations.store', $membership) }}" data-store-action="{{ route('facility.doctors.staff-authorizations.store', $membership) }}" data-facility-ajax>
            @csrf
            <input id="doctor-staff-method" type="hidden" name="_method" value="PUT" disabled>
            <div class="facility-onboarding-modal-body">
                <div id="doctor-staff-select-block" class="facility-staff-field">
                    <label for="doctor-staff-user">{{ __('facility_doctors.center_employee') }}</label>
                    <select id="doctor-staff-user" name="facility_user_id" required data-placeholder="{{ __('facility_doctors.search_by_employee_name_or_email') }}">
                        <option value="">{{ __('facility_doctors.choose_employee') }}</option>
                        @foreach ($availableStaff as $staffMember)
                            <option value="{{ $staffMember->id }}">{{ $staffMember->name }} — {{ __('facility.roles.'.$staffMember->role) }} — {{ $staffMember->email }}</option>
                        @endforeach
                    </select>
                </div>
                <div id="doctor-staff-editing" class="facility-staff-editing" hidden><span class="material-symbols-outlined">person</span><div><small>{{ __('facility_doctors.edit_permissions_for') }}</small><strong id="doctor-staff-editing-name"></strong></div></div>

                <fieldset class="facility-staff-permission-fieldset">
                    <legend>{{ __('facility_doctors.appointment_permissions_43') }}</legend>
                    <p>{{ __('facility_doctors.choose_only_the_required_permissions_they_are') }}</p>
                    <div class="facility-staff-permission-grid">
                        @foreach (__('facility_doctors.permissions') as $permission => $label)
                            <label><input type="checkbox" name="permissions[]" value="{{ $permission }}"><span class="material-symbols-outlined">{{ match ($permission) { 'view_appointments' => 'visibility', 'create_appointments' => 'event_available', 'update_appointments' => 'edit_calendar', 'cancel_appointments' => 'event_busy', 'view_documents' => 'description', 'print_documents' => 'print', default => 'how_to_reg' } }}</span><b>{{ $label }}</b></label>
                        @endforeach
                    </div>
                </fieldset>

                <input type="hidden" name="is_active" value="0">
                <label class="facility-schedule-switch facility-staff-active-switch">
                    <input id="doctor-staff-active" type="checkbox" name="is_active" value="1" checked>
                    <span class="facility-staff-switch-track" aria-hidden="true"></span>
                    <div><strong>{{ __('facility_doctors.activate_authorization') }}</strong><small>{{ __('facility_doctors.the_employee_can_use_the_selected_permissions') }}</small></div>
                </label>

                <div class="facility-staff-security-note"><span class="material-symbols-outlined">health_and_safety</span><p><strong>{{ __('facility_doctors.no_clinical_access') }}</strong> {{ __('facility_doctors.this_authorization_does_not_include_diagnoses_prescriptions') }}</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility_doctors.cancel') }}</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">save</span>{{ __('facility_doctors.save_permissions') }}</button></footer>
        </form>
    </section>
</div>
