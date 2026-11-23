(() => {
    'use strict';
    const t = (text, values = {}) => window.facilityText?.(text, values) ?? text;


    const closeModal = modal => {
        if (!modal) {
            return;
        }

        modal.hidden = true;
        document.body.classList.remove('facility-menu-open');
    };

    const openModal = modal => {
        if (!modal) {
            return;
        }

        modal.hidden = false;
        document.body.classList.add('facility-menu-open');
        window.TheraSelect2?.refresh(modal);
        modal.querySelector('input:not([type="hidden"]), select')?.focus();
    };

    const prepareNewService = () => {
        const form = document.getElementById('facility-service-form');

        if (!form) {
            return;
        }

        form.reset();
        form.action = form.dataset.storeAction;
        document.getElementById('facility-service-method').disabled = true;
        document.getElementById('service-modal-title').textContent = t('إضافة خدمة طبية');
        document.getElementById('service-duration').value = '30';
        document.getElementById('service-active').checked = true;
        window.jQuery?.('#service-specialty, #service-duration').trigger('change.select2');
    };

    const prepareServiceEdit = button => {
        const form = document.getElementById('facility-service-form');

        if (!form) {
            return;
        }

        form.action = button.dataset.action;
        document.getElementById('facility-service-method').disabled = false;
        document.getElementById('service-modal-title').textContent = t('تعديل خدمة طبية');
        document.getElementById('service-name').value = button.dataset.name;
        document.getElementById('service-specialty').value = button.dataset.specialty;
        document.getElementById('service-duration').value = button.dataset.duration;
        document.getElementById('service-price').value = button.dataset.price;
        document.getElementById('service-notes').value = button.dataset.notes || '';
        document.getElementById('service-active').checked = button.dataset.active === '1';
        window.jQuery?.('#service-specialty, #service-duration').trigger('change.select2');
    };

    document.addEventListener('click', event => {
        const closeButton = event.target.closest('[data-facility-modal-close]');

        if (closeButton) {
            closeModal(closeButton.closest('.facility-onboarding-modal'));
            return;
        }

        const editButton = event.target.closest('[data-service-edit]');

        if (editButton) {
            prepareServiceEdit(editButton);
            openModal(document.getElementById('service-modal'));
            return;
        }

        const openButton = event.target.closest('[data-facility-modal-open]');

        if (!openButton || openButton.disabled) {
            return;
        }

        if (openButton.dataset.facilityModalOpen === 'service-modal') {
            prepareNewService();
        }

        openModal(document.getElementById(openButton.dataset.facilityModalOpen));
    });

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') {
            return;
        }

        document.querySelectorAll('.facility-onboarding-modal:not([hidden])').forEach(closeModal);
    });

    window.FacilityOnboardingServices = {
        refresh: () => window.TheraSelect2?.refresh(document),
    };
})();
