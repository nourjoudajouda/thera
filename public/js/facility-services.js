(() => {
    'use strict';
    const t = (text, values = {}) => window.facilityText?.(text, values) ?? text;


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
        const form = document.querySelector('[data-facility-services-filters]');

        if (!form || form.dataset.bound === 'true') {
            return;
        }

        form.dataset.bound = 'true';
        form.querySelectorAll('select').forEach(field => field.addEventListener('change', () => applyFilters(form)));
        form.querySelector('input[type="search"]')?.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => applyFilters(form), 350);
        });
        form.querySelector('[data-facility-services-reset]')?.addEventListener('click', () => {
            const view = form.querySelector('input[name="view"]')?.value || 'catalog';
            form.reset();
            form.querySelector('input[name="view"]').value = view;
            window.jQuery?.(form).find('select').val('').trigger('change.select2');
            applyFilters(form);
        });
        document.querySelectorAll('[data-facility-services-pagination] a').forEach(link => link.dataset.facilityAjaxLink = '');
    };

    const syncMembership = () => {
        const membership = document.getElementById('doctor-service-membership');
        const catalog = document.getElementById('doctor-service-catalog');
        const form = document.getElementById('doctor-service-create-form');
        const active = document.getElementById('doctor-service-create-active');
        const activationNote = document.getElementById('doctor-service-activation-note');

        if (!membership || !catalog || !form) {
            return;
        }

        const option = membership.selectedOptions[0];
        const specialty = option?.dataset.specialty || '';
        form.action = option?.value
            ? form.dataset.actionTemplate.replace('__MEMBERSHIP__', option.value)
            : '';
        catalog.disabled = !option?.value;

        Array.from(catalog.options).forEach(serviceOption => {
            if (!serviceOption.value) {
                serviceOption.disabled = false;
                return;
            }

            serviceOption.disabled = !specialty || serviceOption.dataset.specialty !== specialty;
        });
        catalog.value = '';
        window.jQuery?.(catalog).trigger('change.select2');

        const canActivate = option?.dataset.canActivate === '1';
        if (active) {
            active.checked = false;
            active.disabled = !canActivate;
        }
        if (activationNote) {
            activationNote.textContent = option?.value && !canActivate
                ? t('يمكن حفظ الخدمة متوقفة فقط حتى تصبح العضوية والطبيب وحجوزات المركز نشطة.')
                : '';
        }
    };

    const bindMembershipSelect = () => {
        if (!window.jQuery) {
            return;
        }

        window.jQuery(document)
            .off('.facilityServices', '#doctor-service-membership')
            .on(
                'change.facilityServices select2:select.facilityServices select2:clear.facilityServices',
                '#doctor-service-membership',
                syncMembership,
            );
    };

    const refresh = () => {
        bindFilters();
        window.TheraSelect2?.refresh(document);
        bindMembershipSelect();
    };

    document.addEventListener('change', event => {
        if (!window.jQuery && event.target.matches('#doctor-service-membership')) {
            syncMembership();
        }
    });
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-facility-modal-open="doctor-service-create-modal"]');

        if (!button || button.disabled) {
            return;
        }

        document.getElementById('doctor-service-create-form')?.reset();
        window.setTimeout(syncMembership, 0);
    });
    document.addEventListener('submit', event => {
        if (event.target.matches('#doctor-service-create-form') && !event.target.action) {
            event.preventDefault();
        }
    }, true);

    window.FacilityServices = { refresh };
    document.addEventListener('DOMContentLoaded', refresh);
})();
