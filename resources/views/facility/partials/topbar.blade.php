<header class="facility-topbar">
    <div class="facility-topbar-primary">
        <button id="facility-sidebar-toggle" class="facility-icon-button facility-mobile-only" type="button" aria-label="{{ __('facility.topbar.open_menu') }}" aria-controls="facility-sidebar" aria-expanded="false">
            <span class="material-symbols-outlined">menu</span>
        </button>
        <div class="facility-quick-add-root" id="facility-quick-add-root">
            <button id="facility-quick-add-toggle" class="facility-add-button" type="button" aria-label="{{ __('facility.topbar.add') }}" aria-expanded="false" aria-controls="facility-quick-add-menu" @disabled($facilityQuickActions === []) @if($facilityQuickActions === []) title="{{ __('facility.topbar.no_add_permission') }}" @endif>
                <span class="material-symbols-outlined" aria-hidden="true">add</span>
                <span>{{ __('facility.topbar.add') }}</span>
                <span class="material-symbols-outlined facility-add-chevron" aria-hidden="true">expand_more</span>
            </button>
            <nav id="facility-quick-add-menu" class="facility-quick-add-menu" aria-label="{{ __('facility.topbar.quick_actions') }}" hidden>
                @foreach($facilityQuickActions as $action)
                    <a href="{{ $action['url'] }}" data-facility-quick-action="{{ $action['key'] }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $action['icon'] }}</span><span>{{ $action['label'] }}</span></a>
                @endforeach
            </nav>
        </div>
        <button id="facility-search-toggle" class="facility-icon-button facility-mobile-only" type="button" aria-label="{{ __('facility.topbar.search') }}" aria-expanded="false" aria-controls="facility-global-search"><span class="material-symbols-outlined" aria-hidden="true">search</span></button>
        <form class="facility-search" id="facility-global-search" role="search" method="GET" action="{{ route('facility.patients.index') }}" data-search-url="{{ route('facility.shell.search') }}" data-loading="{{ __('facility.topbar.search_loading') }}" data-empty="{{ __('facility.topbar.search_empty') }}" data-error="{{ __('facility.topbar.search_error') }}">
            <span class="material-symbols-outlined" aria-hidden="true">search</span>
            <input id="facility-search-input" type="search" name="search" maxlength="100" autocomplete="off" aria-label="{{ __('facility.topbar.search') }}" placeholder="{{ __('facility.topbar.search_placeholder') }}" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="facility-search-results">
            <div id="facility-search-results" class="facility-search-results" role="listbox" aria-label="{{ __('facility.topbar.search_results') }}" hidden></div>
        </form>
    </div>
    <div class="facility-topbar-actions">
        <button id="facility-theme-toggle" class="facility-icon-button" type="button" aria-label="{{ __('facility.topbar.theme') }}" aria-pressed="false" data-dark-label="{{ __('facility.topbar.theme') }}" data-light-label="{{ __('facility.topbar.light_theme') }}"><span class="material-symbols-outlined" aria-hidden="true">light_mode</span></button>
        <button id="facility-language-toggle" class="facility-language-button" type="button" aria-label="{{ __('facility.language.change') }}" aria-pressed="{{ app()->isLocale('en') ? 'true' : 'false' }}" data-language-url="{{ route('facility.language.update') }}" data-target-locale="{{ app()->isLocale('ar') ? 'en' : 'ar' }}" data-csrf-token="{{ csrf_token() }}" data-language-error="{{ __('facility.language.error') }}"><span class="material-symbols-outlined">translate</span><span id="facility-language-label">{{ __('facility.language.label') }}</span></button>
        <div class="facility-notifications-root" data-facility-notifications-root data-empty-message="{{ __('facility.topbar.no_notifications') }}" data-load-error="{{ __('facility.topbar.load_error') }}" data-update-error="{{ __('facility.topbar.update_error') }}">
            <button id="facility-notifications-toggle" class="facility-icon-button" type="button" aria-label="{{ __('facility.topbar.notifications') }}" aria-expanded="false" aria-controls="facility-notifications-menu" data-notifications-url="{{ route('facility.shell.notifications') }}" data-read-url="{{ route('facility.shell.notifications.read') }}" data-csrf-token="{{ csrf_token() }}">
                <span class="material-symbols-outlined">notifications</span>
                <span id="facility-notifications-dot" class="facility-notifications-dot" hidden></span>
                <span id="facility-notifications-count" class="facility-notifications-count" hidden></span>
            </button>
            <section id="facility-notifications-menu" class="facility-notifications-menu" aria-label="{{ __('facility.topbar.notifications') }}" hidden>
                <header><div><strong>{{ __('facility.topbar.notifications') }}</strong><small>{{ __('facility.topbar.notification_updates') }}</small></div><button type="button" data-facility-notifications-read-all>{{ __('facility.topbar.mark_all_read') }}</button></header>
                <div id="facility-notifications-list" class="facility-notifications-list" aria-live="polite"><p>{{ __('facility.topbar.loading_notifications') }}</p></div>
                <footer><a href="{{ route('facility.notifications.index') }}">{{ __('facility.topbar.view_all_notifications') }}</a></footer>
            </section>
        </div>
    </div>
</header>
