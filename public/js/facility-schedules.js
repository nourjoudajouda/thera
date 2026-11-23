(() => {
    'use strict';

    let searchTimer;

    const applyFilters = form => {
        const url = new URL(form.action, window.location.href);

        for (const [key, value] of new FormData(form).entries()) {
            if (String(value).trim()) {
                url.searchParams.set(key, value);
            }
        }

        window.FacilityAjax?.navigate(url, { push: true });
    };

    const bindFilters = () => {
        const form = document.querySelector('[data-facility-schedules-filters]');

        if (!form || form.dataset.bound === 'true') {
            return;
        }

        form.dataset.bound = 'true';
        form.querySelectorAll('select, input[type="date"]').forEach(field => {
            field.addEventListener('change', () => applyFilters(form));
            window.jQuery?.(field).on('select2:select.facilitySchedules select2:clear.facilitySchedules', () => applyFilters(form));
        });
        form.querySelector('input[type="search"]')?.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => applyFilters(form), 350);
        });
        form.querySelector('[data-facility-schedules-reset]')?.addEventListener('click', () => {
            window.FacilityAjax?.navigate(form.action, { push: true });
        });
    };

    const refresh = () => {
        window.TheraSelect2?.refresh(document);
        bindFilters();
    };

    window.FacilitySchedules = { refresh };
    document.addEventListener('DOMContentLoaded', refresh);
})();
