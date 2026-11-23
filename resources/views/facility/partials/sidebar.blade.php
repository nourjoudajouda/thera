<aside id="facility-sidebar" class="facility-sidebar" aria-labelledby="facility-sidebar-title">
    <header class="facility-sidebar-header">
        @include('facility.partials.brand')
        <button id="facility-sidebar-pin" class="facility-sidebar-pin facility-desktop-only" type="button" aria-label="{{ __('facility.sidebar.pin') }}" aria-pressed="true" title="{{ __('facility.sidebar.pin_title') }}">
            <span class="material-symbols-outlined">push_pin</span>
        </button>
        <button id="facility-sidebar-close" class="facility-icon-button facility-mobile-only" type="button" aria-label="{{ __('facility.sidebar.close') }}">
            <span class="material-symbols-outlined">close</span>
        </button>
    </header>

    <nav class="facility-navigation">
        <div class="facility-nav-group">
            <p>{{ __('facility.navigation.daily_work') }}</p>
            <a class="facility-nav-link {{ request()->routeIs('facility.dashboard') ? 'is-active' : '' }}" href="{{ route('facility.dashboard') }}">
                <span class="material-symbols-outlined">dashboard</span>
                <span>{{ __('facility.navigation.dashboard') }}</span>
            </a>
            <a class="facility-nav-link {{ request()->routeIs('facility.appointments.*') ? 'is-active' : '' }}" href="{{ route('facility.appointments.index') }}"><span class="material-symbols-outlined">calendar_month</span><span>{{ __('facility.navigation.appointments') }}</span></a>
            <a class="facility-nav-link {{ request()->routeIs('facility.patients.*') ? 'is-active' : '' }}" href="{{ route('facility.patients.index') }}"><span class="material-symbols-outlined">personal_injury</span><span>{{ __('facility.navigation.patients') }}</span></a>
            <a class="facility-nav-link {{ request()->routeIs('facility.reception.*') ? 'is-active' : '' }}" href="{{ route('facility.reception.index') }}"><span class="material-symbols-outlined">how_to_reg</span><span>{{ __('facility.navigation.reception') }}</span></a>
            <a class="facility-nav-link {{ request()->routeIs('facility.check-in-code.*') ? 'is-active' : '' }}" href="{{ route('facility.check-in-code.show') }}"><span class="material-symbols-outlined">qr_code_2</span><span>{{ __('facility.navigation.check_in_code') }}</span></a>
            <a class="facility-nav-link {{ request()->routeIs('facility.documents.*') ? 'is-active' : '' }}" href="{{ route('facility.documents.index') }}"><span class="material-symbols-outlined">description</span><span>{{ __('facility.navigation.documents') }}</span></a>
            <a class="facility-nav-link {{ request()->routeIs('facility.notifications.*') ? 'is-active' : '' }}" href="{{ route('facility.notifications.index') }}"><span class="material-symbols-outlined">notifications</span><span>{{ __('facility.navigation.notifications') }}</span></a>
        </div>

        <div class="facility-nav-group">
            <p>{{ __('facility.navigation.center_management') }}</p>
            <a class="facility-nav-link {{ request()->routeIs('facility.doctors.*', 'facility.doctor-invitations.*') ? 'is-active' : '' }}" href="{{ route('facility.doctors.index') }}"><span class="material-symbols-outlined">stethoscope</span><span>{{ __('facility.navigation.doctors') }}</span></a>
            <a class="facility-nav-link {{ request()->routeIs('facility.services.*') ? 'is-active' : '' }}" href="{{ route('facility.services.index') }}"><span class="material-symbols-outlined">medical_services</span><span>{{ __('facility.navigation.services') }}</span></a>
            <a class="facility-nav-link {{ request()->routeIs('facility.schedules.*') ? 'is-active' : '' }}" href="{{ route('facility.schedules.index') }}"><span class="material-symbols-outlined">event_available</span><span>{{ __('facility.navigation.schedules') }}</span></a>
            <a class="facility-nav-link {{ request()->routeIs('facility.collections.*') ? 'is-active' : '' }}" href="{{ route('facility.collections.index') }}"><span class="material-symbols-outlined">payments</span><span>{{ __('facility.navigation.collections') }}</span></a>
            @if ($facilityUser->canManageFacilityUsers())<a class="facility-nav-link {{ request()->routeIs('facility.operational-departments.*') ? 'is-active' : '' }}" href="{{ route('facility.operational-departments.index') }}"><span class="material-symbols-outlined">hub</span><span>{{ __('facility.navigation.operational_departments') }}</span></a>@endif
        </div>

        <div class="facility-nav-group">
            <p>{{ __('facility.navigation.administration') }}</p>
            @if ($facilityUser->canViewFacilityReports())
                <a class="facility-nav-link {{ request()->routeIs('facility.reports.*') ? 'is-active' : '' }}" href="{{ route('facility.reports.index') }}"><span class="material-symbols-outlined">analytics</span><span>{{ __('التقارير') }}</span></a>
            @endif
            @if ($facilityUser->canManageFacilityUsers())
                <a class="facility-nav-link {{ request()->routeIs('facility.staff.*') ? 'is-active' : '' }}" href="{{ route('facility.staff.index') }}"><span class="material-symbols-outlined">badge</span><span>{{ __('facility.navigation.staff') }}</span></a>
            @else
                <span class="facility-nav-link is-disabled" aria-disabled="true"><span class="material-symbols-outlined">badge</span><span>{{ __('facility.navigation.staff') }}</span></span>
            @endif
            @if ($facilityUser->canViewFacilityAuditLog())
                <a class="facility-nav-link {{ request()->routeIs('facility.audit-log.*') ? 'is-active' : '' }}" href="{{ route('facility.audit-log.index') }}"><span class="material-symbols-outlined">history</span><span>{{ __('facility.navigation.audit_log') }}</span></a>
            @endif
            <a class="facility-nav-link {{ request()->routeIs('facility.onboarding.*') ? 'is-active' : '' }}" href="{{ route('facility.onboarding.profile.edit') }}"><span class="material-symbols-outlined">settings</span><span>{{ __('facility.navigation.settings') }}</span></a>
        </div>
    </nav>

    <footer class="facility-sidebar-account">
        <div class="facility-account-card">
            <div class="facility-account-avatar">
                <div class="facility-avatar">@if($facility->logoUrl())<img src="{{ $facility->logoUrl() }}" alt="{{ __('facility.sidebar.logo_alt', ['facility' => $facility->name]) }}">@else{{ mb_substr($facility->name, 0, 1) }}@endif</div>
                <span class="facility-account-presence" aria-hidden="true"></span>
            </div>

            <div class="facility-account-info">
                <strong>{{ $facility->name }}</strong>
                <span>{{ __("facility.roles.{$facilityUser->role}") }}</span>
                <small>{{ __('facility.sidebar.online') }}</small>
            </div>

            <button
                id="facility-account-menu-button"
                class="facility-account-menu-button"
                type="button"
                aria-label="{{ __('facility.sidebar.open_account_menu') }}"
                aria-controls="facility-account-menu"
                aria-expanded="false"
            >
                <span class="material-symbols-outlined">more_horiz</span>
            </button>
        </div>

        <div id="facility-account-menu" class="facility-account-menu" role="menu" aria-label="{{ __('facility.sidebar.account_menu') }}" hidden>
            <div class="facility-account-menu-heading">
                <strong>{{ __('facility.sidebar.center_account') }}</strong>
                <span>{{ $facilityUser->email }}</span>
            </div>

            <a href="{{ route('facility.onboarding.profile.edit') }}" role="menuitem">
                <span class="material-symbols-outlined">settings</span>
                <span>{{ __('facility.navigation.settings') }}</span>
            </a>

            <form id="facility-sidebar-logout-form" method="POST" action="{{ route('facility.logout') }}">
                @csrf
                <button class="facility-account-logout" type="submit" role="menuitem">
                    <span class="material-symbols-outlined">logout</span>
                    <span>{{ __('facility.sidebar.sign_out') }}</span>
                </button>
            </form>
        </div>
    </footer>
</aside>
<button id="facility-sidebar-backdrop" class="facility-sidebar-backdrop" type="button" aria-label="{{ __('facility.sidebar.close') }}"></button>
