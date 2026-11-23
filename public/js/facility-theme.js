(() => {
    'use strict';

    const root = document.documentElement;
    const userId = document.currentScript?.dataset.facilityUserId;
    const storageKey = `thera_facility_theme_${userId}`;
    let theme = 'light';
    if (userId) {
        try {
            theme = localStorage.getItem(storageKey) === 'dark' ? 'dark' : 'light';
        } catch {}
    }

    const applyTheme = () => {
        root.dataset.facilityTheme = theme;
        const toggle = document.getElementById('facility-theme-toggle');
        if (toggle) {
            const dark = theme === 'dark';
            toggle.setAttribute('aria-pressed', String(dark));
            const label = dark ? toggle.dataset.lightLabel : toggle.dataset.darkLabel;
            toggle.setAttribute('aria-label', label);
            toggle.setAttribute('title', label);
            const icon = toggle.querySelector('.material-symbols-outlined');
            if (icon) {
                icon.textContent = dark ? 'dark_mode' : 'light_mode';
            }
        }
    };

    applyTheme();
    document.addEventListener('DOMContentLoaded', applyTheme, { once: true });
    document.addEventListener('click', event => {
        if (!event.target.closest('#facility-theme-toggle')) {
            return;
        }
        theme = theme === 'dark' ? 'light' : 'dark';
        if (userId) {
            try {
                localStorage.setItem(storageKey, theme);
            } catch {}
        }
        applyTheme();
    });
    window.addEventListener('storage', event => {
        if (event.key === storageKey) {
            theme = event.newValue === 'dark' ? 'dark' : 'light';
            applyTheme();
        }
    });
})();
