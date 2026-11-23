(() => {
    'use strict';

    const toggle = document.getElementById('facility-quick-add-toggle');
    const menu = document.getElementById('facility-quick-add-menu');
    const root = document.getElementById('facility-quick-add-root');
    const setOpen = open => {
        if (!toggle || !menu) {
            return;
        }
        menu.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    };

    toggle?.addEventListener('click', () => setOpen(menu?.hidden ?? false));
    document.addEventListener('click', event => {
        if (!root?.contains(event.target) || event.target.closest('[data-facility-quick-action]')) {
            setOpen(false);
        }
    }, true);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menu && !menu.hidden) {
            setOpen(false);
            toggle.focus();
        }
    });
    toggle?.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setOpen(true);
            menu?.querySelector('a')?.focus();
        }
    });

    const openRequestedAction = () => {
        const url = new URL(window.location.href);
        const selectors = {
            appointment: '[data-appointment-create]',
            doctor: '[data-facility-modal-open="doctor-invitation-modal"]',
            staff: '[data-facility-user-create]',
            service: '[data-facility-modal-open="service-modal"]',
        };
        const action = url.searchParams.get('quick_add');
        const selector = Object.hasOwn(selectors, action) ? selectors[action] : null;
        const button = selector ? document.querySelector(selector) : null;
        if (!button || button.disabled) {
            return;
        }
        button.click();
        url.searchParams.delete('quick_add');
        window.history.replaceState(window.history.state, '', url);
    };
    document.addEventListener('DOMContentLoaded', () => window.setTimeout(openRequestedAction, 0), { once: true });
})();
