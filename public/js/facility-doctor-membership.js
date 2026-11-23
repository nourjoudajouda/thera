(() => {
    'use strict';

    const t = (key, values = {}) => Object.entries(values).reduce(
        (text, [name, value]) => text.replaceAll(`:${name}`, String(value)),
        window.facilityDoctorDetailTranslations?.[key] || key,
    );

    const syncCatalogService = select => {
        const option = select?.selectedOptions?.[0];
        const price = document.getElementById('doctor-service-create-price');
        const duration = document.getElementById('doctor-service-create-duration');
        const currency = document.getElementById('doctor-service-create-currency');
        const note = document.getElementById('doctor-service-catalog-note');

        if (!option || !price || !duration) {
            return;
        }

        price.value = option.dataset.price || '';
        duration.value = option.dataset.duration || '30';

        if (currency) {
            currency.textContent = option.dataset.currency || 'JOD';
        }

        if (note) {
            note.textContent = option.value && option.dataset.notes
                ? t('catalog_note', { note: option.dataset.notes })
                : '';
        }

        window.jQuery?.(duration).trigger('change.select2');
    };

    const prepareEdit = button => {
        const form = document.getElementById('doctor-service-edit-form');
        const subtitle = document.getElementById('doctor-service-edit-subtitle');
        const price = document.getElementById('doctor-service-edit-price');
        const currency = document.getElementById('doctor-service-edit-currency');
        const duration = document.getElementById('doctor-service-edit-duration');
        const instructions = document.getElementById('doctor-service-edit-instructions');
        const active = document.getElementById('doctor-service-edit-active');

        if (!form || !price || !duration || !instructions || !active) {
            return;
        }

        form.action = button.dataset.action;
        price.value = button.dataset.price || '';
        duration.value = button.dataset.duration || '30';
        instructions.value = button.dataset.instructions || '';
        active.checked = button.dataset.active === '1';

        if (currency) {
            currency.textContent = button.dataset.currency || 'JOD';
        }

        if (subtitle) {
            subtitle.textContent = t('service_subtitle', { name: button.dataset.name });
        }

        window.jQuery?.(duration).trigger('change.select2');
    };

    document.addEventListener('change', event => {
        if (event.target.matches('#doctor-service-catalog')) {
            syncCatalogService(event.target);
        }
    });

    document.addEventListener('click', event => {
        const editButton = event.target.closest('[data-doctor-service-edit]');

        if (editButton) {
            prepareEdit(editButton);
        }
    });

    document.addEventListener('reset', event => {
        if (event.target.matches('#doctor-service-create-form')) {
            window.setTimeout(() => syncCatalogService(document.getElementById('doctor-service-catalog')), 0);
        }
    });
})();
