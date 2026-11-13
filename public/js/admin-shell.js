(() => {
    'use strict';

    const root = document.documentElement;
    const body = document.body;
    const sidebar = document.getElementById('admin-sidebar');
    const overlay = document.getElementById('admin-sidebar-overlay');
    const menuButton = document.getElementById('admin-mobile-menu');
    const closeButton = document.getElementById('admin-sidebar-close');
    const pinButton = document.getElementById('admin-sidebar-pin');
    const themeButton = document.getElementById('admin-theme-toggle');
    const themeIcon = document.getElementById('admin-theme-icon');
    const sidebarStorageKey = 'thera_admin_sidebar_collapsed';
    const themeStorageKey = 'thera_admin_theme';

    const markMaterialSymbolsReady = () => root.classList.add('material-symbols-ready');

    if (document.fonts?.load) {
        document.fonts.load('20px "Material Symbols Outlined"').then(markMaterialSymbolsReady).catch(() => {});
    } else {
        window.addEventListener('load', markMaterialSymbolsReady, { once: true });
    }

    const closeSidebar = () => {
        sidebar?.classList.remove('is-open');
        overlay?.classList.remove('is-visible');
        overlay?.setAttribute('aria-hidden', 'true');
        menuButton?.setAttribute('aria-expanded', 'false');
    };

    const openSidebar = () => {
        sidebar?.classList.add('is-open');
        overlay?.classList.add('is-visible');
        overlay?.setAttribute('aria-hidden', 'false');
        menuButton?.setAttribute('aria-expanded', 'true');
    };

    menuButton?.addEventListener('click', openSidebar);
    closeButton?.addEventListener('click', closeSidebar);
    overlay?.addEventListener('click', closeSidebar);

    const applySidebarState = isCollapsed => {
        body.classList.toggle('admin-sidebar-collapsed', isCollapsed);
        pinButton?.setAttribute('aria-pressed', String(isCollapsed));
        pinButton?.setAttribute('aria-label', isCollapsed ? 'إظهار القائمة الجانبية' : 'طي القائمة الجانبية');
        pinButton?.setAttribute('title', isCollapsed ? 'إظهار القائمة الجانبية' : 'طي القائمة الجانبية');
    };

    applySidebarState(localStorage.getItem(sidebarStorageKey) === 'true');

    pinButton?.addEventListener('click', () => {
        const isCollapsed = !body.classList.contains('admin-sidebar-collapsed');
        applySidebarState(isCollapsed);
        localStorage.setItem(sidebarStorageKey, String(isCollapsed));
    });

    const applyTheme = isDim => {
        body.classList.toggle('admin-dim', isDim);

        if (themeIcon) {
            themeIcon.textContent = isDim ? 'dark_mode' : 'light_mode';
        }
    };

    applyTheme(localStorage.getItem(themeStorageKey) === 'dim');

    themeButton?.addEventListener('click', () => {
        const isDim = !body.classList.contains('admin-dim');
        applyTheme(isDim);
        localStorage.setItem(themeStorageKey, isDim ? 'dim' : 'light');
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 980) {
            closeSidebar();
        }
    });

    const activeLink = sidebar?.querySelector('[aria-current="page"]');
    const navigation = sidebar?.querySelector('.admin-sidebar-navigation');

    requestAnimationFrame(() => {
        if (!activeLink || !navigation) {
            return;
        }

        const navigationBounds = navigation.getBoundingClientRect();
        const activeBounds = activeLink.getBoundingClientRect();

        if (activeBounds.top < navigationBounds.top || activeBounds.bottom > navigationBounds.bottom) {
            navigation.scrollTop += activeBounds.top - navigationBounds.top - Math.max(0, (navigation.clientHeight - activeLink.offsetHeight) / 2);
        }
    });
})();
