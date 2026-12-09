<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('facility_doctors.doctor_membership_details_thera') }}</title>
    @include('facility.partials.assets')
    <script>window.facilityDoctorDetailTranslations = {{ Illuminate\Support\Js::from(Illuminate\Support\Arr::only(__('facility_doctors'), ['catalog_note', 'service_subtitle', 'unavailable_service', 'separator', 'breaks_label', 'no_breaks', 'day_off', 'no_working_periods', 'add_day', 'working', 'edit_period', 'delete_period', 'add_another_day', 'a_period_can_have_no_more_than', 'break_start', 'break_end', 'delete_break', 'choose_valid_start_and_end_times_within', 'choose_at_least_one_service_for_the', 'breaks_must_be_within_the_working_period', 'add_working_period', 'edit_working_period', 'two_periods_on_the_same_day_cannot', 'a_week_can_have_no_more_than', 'search_and_choose_services', 'service_option', 'inactive', 'special_period', 'working_hours_start', 'working_hours_end', 'available_services', 'breaks', 'add_break', 'edit_schedule_exception', 'add_exception', 'delete_working_period', 'it_will_be_removed_from_the_current', 'yes_delete', 'save_the_weekly_schedule_changes_before_editing', 'a_day_can_have_no_more_than', 'authorize_employee', 'choose_an_employee_and_grant_the_minimum', 'edit_employee_permissions', 'staff_subtitle', 'employee'])) }};</script>
    <script src="{{ asset('js/facility-doctor-membership.js') }}" defer></script>
    <script src="{{ asset('js/facility-doctor-schedule.js') }}?v={{ filemtime(public_path('js/facility-doctor-schedule.js')) }}" defer></script>
    <script src="{{ asset('js/facility-doctor-staff.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

@php
    $specialtyName = static fn (?App\Models\Specialty $value): string => (app()->isLocale('en') ? ($value?->name_en ?: $value?->name_ar) : $value?->name_ar) ?: __('facility_doctors.not_specified');
    $roleLabel = match ($membership->role) {
        'طبيب معالج' => __('facility_doctors.treating_doctor'),
        'طبيب زائر' => __('facility_doctors.visiting_doctor'),
        default => $membership->role,
    };
    $membershipStatusLabel = match ($membership->membership_status) {
        App\Models\DoctorFacility::STATUS_ACTIVE => __('facility_doctors.active_membership'),
        App\Models\DoctorFacility::STATUS_SUSPENDED => __('facility_doctors.temporarily_suspended'),
        App\Models\DoctorFacility::STATUS_ENDED => __('facility_doctors.ended'),
        App\Models\DoctorFacility::STATUS_REJECTED => __('facility_doctors.rejected'),
        default => __('facility_doctors.awaiting_acceptance'),
    };
    $isConfigurable = in_array($membership->membership_status, [App\Models\DoctorFacility::STATUS_ACTIVE, App\Models\DoctorFacility::STATUS_SUSPENDED], true);
    $activeServicesCount = $membership->services->where('is_active', true)->count();
    $hasOperationalSchedule = (bool) $membership->schedule?->is_active
        && $membership->schedule->daily_capacity > 0
        && $scheduleSummary['days'] > 0;
    $isBookingReady = $canActivateServices && $activeServicesCount > 0 && $hasOperationalSchedule;
@endphp

<main class="facility-main facility-membership-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('facility_doctors.breadcrumb') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('facility_doctors.home') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <a href="{{ route('facility.doctors.index') }}">{{ __('facility_doctors.doctors') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>{{ __('facility_doctors.membership_details') }}</strong>
    </nav>

    <section class="facility-membership-heading">
        <div>
            <span class="facility-doctors-eyebrow">{{ __('facility_doctors.center_management') }}</span>
            <h1>{{ __('facility_doctors.doctor_membership_details') }}</h1>
            <p>{{ __('facility_doctors.manage_the_doctors_relationship_with_the_center') }}</p>
        </div>
        <a href="{{ route('facility.doctors.index') }}" class="facility-secondary-button">
            <span class="material-symbols-outlined">arrow_forward</span>
            {{ __('facility_doctors.back_to_doctors') }}
        </a>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    <section class="facility-membership-hero" aria-label="{{ __('facility_doctors.doctor_information') }}">
        <div class="facility-membership-identity">
            <span class="facility-membership-avatar">{{ mb_substr($membership->doctor->name, 0, 1) }}</span>
            <div>
                <div class="facility-membership-name-line">
                    <h2>{{ $membership->doctor->name }}</h2>
                    <span class="facility-doctor-status is-{{ $membership->membership_status }}">{{ $membershipStatusLabel }}</span>
                </div>
                <p><strong>{{ $specialtyName($specialty) }}</strong><span></span>{{ $roleLabel }}<span></span><b dir="ltr">M-{{ str_pad((string) $membership->id, 6, '0', STR_PAD_LEFT) }}</b></p>
                <small>{{ __('facility_doctors.an_operational_membership_specific_to_this_center') }}</small>
            </div>
        </div>
        <div class="facility-membership-verification {{ $membership->doctor->verification_status === 'verified' ? 'is-verified' : '' }}">
            <span class="material-symbols-outlined">{{ $membership->doctor->verification_status === 'verified' ? 'verified' : 'pending' }}</span>
            <div><strong>{{ $membership->doctor->verification_status === 'verified' ? __('facility_doctors.verified_doctor') : __('facility_doctors.verification_incomplete') }}</strong><small>{{ $membership->doctor->email }}</small></div>
        </div>
    </section>

    <section class="thera-summary facility-membership-metrics" aria-label="{{ __('facility_doctors.membership_summary') }}"><div class="table-responsive" tabindex="0"><table class="thera-data-table thera-summary-table"><thead><tr><th scope="col">{{ __('المؤشر') }}</th><th scope="col">{{ __('القيمة') }}</th></tr></thead><tbody>
        <tr><th scope="row">{{ __('facility_doctors.linked_services') }}</th><td><div><strong>{{ $membership->services->count() }}</strong><small>{{ $activeServicesCount }} {{ __('facility_doctors.available_for_booking') }}</small></div></td></tr>
        <tr><th scope="row">{{ __('facility_doctors.daily_thera_capacity') }}</th><td><div><strong>{{ $membership->schedule?->is_active ? $membership->schedule->daily_capacity : 0 }}</strong><small>{{ $membership->schedule?->is_active ? __('facility_doctors.appointments_per_working_day') : __('facility_doctors.schedule_not_configured_yet') }}</small></div></td></tr>
        <tr><th scope="row">{{ __('facility_doctors.priced_services') }}</th><td><div><strong>{{ $membership->services->where('price_minor', '>', 0)->count() }}</strong><small>{{ __('facility_doctors.prices_specific_to_this_membership') }}</small></div></td></tr>
        <tr><th scope="row">{{ __('facility_doctors.booking_availability') }}</th><td><div><strong>{{ $isBookingReady ? __('facility_doctors.available') : __('facility_doctors.incomplete') }}</strong><small>{{ __('facility_doctors.based_on_membership_services_and_schedule') }}</small></div></td></tr>
    </tbody></table></div></section>

    <nav class="facility-membership-tabs" aria-label="{{ __('facility_doctors.doctor_membership_sections') }}">
        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'summary']) }}" class="{{ $tab === 'summary' ? 'is-active' : '' }}" data-facility-ajax-link><span class="material-symbols-outlined">badge</span>{{ __('facility_doctors.membership_summary') }}</a>
        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']) }}" class="{{ $tab === 'services' ? 'is-active' : '' }}" data-facility-ajax-link><span class="material-symbols-outlined">medical_services</span>{{ __('facility_doctors.services_and_prices') }}</a>
        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']) }}" class="{{ $tab === 'schedule' ? 'is-active' : '' }}" data-facility-ajax-link><span class="material-symbols-outlined">calendar_month</span>{{ __('facility_doctors.working_schedule') }}</a>
        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'staff']) }}" class="{{ $tab === 'staff' ? 'is-active' : '' }}" data-facility-ajax-link><span class="material-symbols-outlined">group</span>{{ __('facility_doctors.authorized_employees_302') }}</a>
    </nav>

    @if ($tab === 'summary')
        @include('facility.doctors.partials.summary')
    @elseif ($tab === 'services')
    @unless ($specialty)
        <div class="facility-alert facility-alert-error" role="alert"><span class="material-symbols-outlined">info</span><div><strong>{{ __('facility_doctors.services_cannot_be_linked_yet') }}</strong><p>{{ __('facility_doctors.set_the_membership_specialty_first_to_display') }}</p></div></div>
    @endunless

    @unless ($canActivateServices)
        <div class="facility-membership-note" role="note">
            <span class="material-symbols-outlined">info</span>
            <p>{{ __('facility_doctors.services_and_prices_can_be_saved_as') }}</p>
        </div>
    @endunless

    <section class="facility-panel facility-membership-services-panel">
        <header class="facility-membership-panel-head">
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">medical_services</span>
                <div><h2>{{ __('facility_doctors.services_and_prices_at_the_center') }}</h2><p>{{ __('facility_doctors.choose_from_the_center_catalog_and_set') }}</p></div>
            </div>
            <button type="button" class="facility-primary-button" data-facility-modal-open="doctor-service-create-modal" @disabled(! $isConfigurable || ! $specialty || $catalogServices->isEmpty())>
                <span class="material-symbols-outlined">add</span>
                {{ __('facility_doctors.link_service') }}
            </button>
        </header>

        @if ($membership->services->isEmpty())
            <div class="facility-membership-empty">
                <span class="material-symbols-outlined">medical_services</span>
                <strong>{{ __('facility_doctors.no_services_linked_to_the_doctor_yet') }}</strong>
                <p>{{ $catalogServices->isEmpty() ? __('facility_doctors.add_services_matching_the_specialty_to_the') : __('facility_doctors.start_by_choosing_a_service_from_the') }}</p>
            </div>
        @else
            <div class="facility-doctors-table-wrap">
                <table class="facility-doctors-table facility-membership-services-table">
                    <thead><tr><th>{{ __('facility_doctors.service') }}</th><th>{{ __('facility_doctors.specialty') }}</th><th>{{ __('facility_doctors.price') }}</th><th>{{ __('facility_doctors.duration') }}</th><th>{{ __('facility_doctors.booking_status') }}</th><th>{{ __('facility_doctors.center_instructions') }}</th><th>{{ __('facility_doctors.actions') }}</th></tr></thead>
                    <tbody>
                    @foreach ($membership->services as $service)
                        <tr>
                            <td><strong>{{ $service->name }}</strong><small>{{ $service->facility_service_id ? __('facility_doctors.linked_to_center_catalog') : __('facility_doctors.created_by_doctor') }}</small></td>
                            <td><strong>{{ $specialtyName($service->facilityService?->specialty ?? $specialty) }}</strong></td>
                            <td><strong dir="ltr">{{ $service->priceForInput() }} {{ $service->currency }}</strong><small>{{ __('facility_doctors.price_for_this_membership') }}</small></td>
                            <td><strong>{{ $service->duration_minutes }} {{ __('facility_doctors.minutes') }}</strong></td>
                            <td><span class="facility-doctor-status {{ $service->is_active ? 'is-active' : 'is-suspended' }}">{{ $service->is_active ? __('facility_doctors.available_277') : __('facility_doctors.inactive_278') }}</span></td>
                            <td><span class="facility-membership-instructions">{{ $service->instructions ?: __('facility_doctors.no_instructions') }}</span></td>
                            <td>
                                <div class="facility-doctor-actions">
                                    <button type="button" data-doctor-service-edit data-facility-modal-open="doctor-service-edit-modal" data-action="{{ route('facility.doctors.services.update', [$membership, $service]) }}" data-name="{{ $service->name }}" data-price="{{ $service->priceForInput() }}" data-currency="{{ $service->currency }}" data-duration="{{ $service->duration_minutes }}" data-instructions="{{ $service->instructions }}" data-active="{{ $service->is_active ? '1' : '0' }}" aria-label="{{ __('facility_doctors.edit') }} {{ $service->name }}" title="{{ __('facility_doctors.edit_service') }}"><span class="material-symbols-outlined">edit</span></button>
                                    <form method="POST" action="{{ route('facility.doctors.services.destroy', [$membership, $service]) }}" data-facility-ajax data-facility-confirm="{{ __('facility_doctors.remove_service_from_doctor') }}" data-facility-confirm-text="{{ __('facility_doctors.remove_service_text', ['name' => $service->name]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="is-danger" aria-label="{{ __('facility_doctors.remove') }} {{ $service->name }}" title="{{ __('facility_doctors.remove_service') }}"><span class="material-symbols-outlined">link_off</span></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <footer class="facility-membership-panel-footer">
            <span class="material-symbols-outlined">info</span>
            <p>{{ __('facility_doctors.create_new_center_services_on_the_services') }}</p>
            <a href="{{ route('facility.onboarding.services.edit') }}">{{ __('facility_doctors.manage_center_catalog') }} <span class="material-symbols-outlined">arrow_back</span></a>
        </footer>
    </section>
    @elseif ($tab === 'schedule')
        @include('facility.doctors.partials.schedule')
    @else
        @include('facility.doctors.partials.staff')
    @endif
</main>

<div id="doctor-service-create-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-service-create-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-service-create-title">{{ __('facility_doctors.link_service_to_doctor') }}</h2><p>{{ __('facility_doctors.catalog_description', ['specialty' => $specialtyName($specialty)]) }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility_doctors.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="doctor-service-create-form" method="POST" action="{{ route('facility.doctors.services.store', $membership) }}" data-facility-ajax>
            @csrf
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full"><label for="doctor-service-catalog">{{ __('facility_doctors.service_from_center_catalog') }}</label><select id="doctor-service-catalog" name="facility_service_id" required data-placeholder="{{ __('facility_doctors.search_for_service') }}"><option value="">{{ __('facility_doctors.choose_service') }}</option>@foreach($catalogServices as $catalogService)<option value="{{ $catalogService->id }}" data-price="{{ $catalogService->priceForDisplay() }}" data-duration="{{ $catalogService->duration_minutes }}" data-currency="{{ $catalogService->currency }}" data-notes="{{ $catalogService->notes }}">{{ $catalogService->name }} — {{ $catalogService->priceForDisplay() }} {{ $catalogService->currency }}</option>@endforeach</select></div>
                <div><label for="doctor-service-create-price">{{ __('facility_doctors.doctor_price') }}</label><div class="facility-membership-money"><input id="doctor-service-create-price" name="price" inputmode="decimal" required placeholder="0.000"><span id="doctor-service-create-currency">JOD</span></div></div>
                <div><label for="doctor-service-create-duration">{{ __('facility_doctors.appointment_duration') }}</label><select id="doctor-service-create-duration" name="duration_minutes" required>@foreach([5,10,15,20,30,45,60,90,120] as $duration)<option value="{{ $duration }}" @selected($duration === 30)>{{ $duration }} {{ __('facility_doctors.minutes') }}</option>@endforeach</select></div>
                <div class="facility-form-full"><label for="doctor-service-create-instructions">{{ __('facility_doctors.instructions_for_this_membership') }}</label><textarea id="doctor-service-create-instructions" name="instructions" rows="3" maxlength="500" placeholder="{{ __('facility_doctors.example_bring_previous_reports_to_the_appointment') }}"></textarea><small id="doctor-service-catalog-note" class="facility-field-help"></small></div>
                <div class="facility-form-full"><input type="hidden" name="is_active" value="0"><label class="facility-service-active"><input type="checkbox" name="is_active" value="1" @disabled(! $canActivateServices)>{{ __('facility_doctors.available_for_thera_booking') }}</label></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility_doctors.cancel') }}</button><button type="submit" class="facility-primary-button">{{ __('facility_doctors.save_link') }}</button></footer>
        </form>
    </section>
</div>

<div id="doctor-service-edit-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-service-edit-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-service-edit-title">{{ __('facility_doctors.edit_doctor_service') }}</h2><p id="doctor-service-edit-subtitle">{{ __('facility_doctors.update_the_price_duration_and_operational_status') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility_doctors.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="doctor-service-edit-form" method="POST" action="" data-facility-ajax>
            @csrf
            @method('PUT')
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div><label for="doctor-service-edit-price">{{ __('facility_doctors.doctor_price') }}</label><div class="facility-membership-money"><input id="doctor-service-edit-price" name="price" inputmode="decimal" required><span id="doctor-service-edit-currency">JOD</span></div></div>
                <div><label for="doctor-service-edit-duration">{{ __('facility_doctors.appointment_duration') }}</label><select id="doctor-service-edit-duration" name="duration_minutes" required>@foreach([5,10,15,20,30,45,60,90,120,180,240] as $duration)<option value="{{ $duration }}">{{ $duration }} {{ __('facility_doctors.minutes') }}</option>@endforeach</select></div>
                <div class="facility-form-full"><label for="doctor-service-edit-instructions">{{ __('facility_doctors.instructions_for_this_membership') }}</label><textarea id="doctor-service-edit-instructions" name="instructions" rows="3" maxlength="500"></textarea></div>
                <div class="facility-form-full"><input type="hidden" name="is_active" value="0"><label class="facility-service-active"><input id="doctor-service-edit-active" type="checkbox" name="is_active" value="1" @disabled(! $canActivateServices)>{{ __('facility_doctors.available_for_thera_booking') }}</label></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility_doctors.cancel') }}</button><button type="submit" class="facility-primary-button">{{ __('facility_doctors.save_changes') }}</button></footer>
        </form>
    </section>
</div>
</body>
</html>
