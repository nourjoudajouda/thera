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

    const bind = () => {
        const form = document.querySelector('[data-facility-patient-filters]');

        if (!form || form.dataset.bound === 'true') {
            return;
        }

        form.dataset.bound = 'true';
        form.querySelectorAll('select').forEach(field => {
            field.addEventListener('change', () => applyFilters(form));
            window.jQuery?.(field).on('select2:select.facilityPatients select2:clear.facilityPatients', () => applyFilters(form));
        });
        form.querySelector('input[type="search"]')?.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => applyFilters(form), 350);
        });
        form.querySelector('[data-facility-patient-reset]')?.addEventListener('click', () => {
            window.FacilityAjax?.navigate(form.action, { push: true });
        });
        document.querySelectorAll('[data-facility-patient-pagination] a').forEach(link => {
            link.dataset.facilityAjaxLink = '';
        });
    };

    const refresh = () => {
        window.TheraSelect2?.refresh(document);
        bind();
    };

    window.FacilityPatients = { refresh };
    document.addEventListener('DOMContentLoaded', refresh);
})();
