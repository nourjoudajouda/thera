(() => {
    'use strict';

    let searchTimer;

    const refresh = () => {
        const form = document.querySelector('[data-facility-notifications-filters]');

        if (!form || form.dataset.bound === 'true') {
            return;
        }

        form.dataset.bound = 'true';
        const apply = () => {
            const data = new FormData(form);
            const url = new URL(form.action, window.location.href);

            for (const [key, value] of data.entries()) {
                if (String(value).trim()) {
                    url.searchParams.set(key, value);
                }
            }

            window.FacilityAjax?.navigate(url, { push: true });
        };

        form.querySelectorAll('select, input[type="date"]').forEach(field => field.addEventListener('change', apply));
        form.querySelector('input[type="search"]')?.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(apply, 350);
        });
        form.querySelector('[data-facility-notifications-reset]')?.addEventListener('click', () => {
            form.reset();
            window.jQuery?.(form).find('select').val('').trigger('change.select2');
            apply();
        });

        document.querySelectorAll('[data-facility-notifications-pagination] a').forEach(link => link.dataset.facilityAjaxLink = '');
    };

    window.FacilityNotificationsPage = { refresh };
    document.addEventListener('DOMContentLoaded', refresh);
})();
