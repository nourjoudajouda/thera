(() => {
    'use strict';

    const t = (key, values = {}) => Object.entries(values).reduce(
        (text, [name, value]) => text.replaceAll(`:${name}`, String(value)),
        window.facilityDoctorDetailTranslations?.[key] || key,
    );

    const elements = () => ({
        form: document.getElementById('doctor-staff-form'),
        method: document.getElementById('doctor-staff-method'),
        user: document.getElementById('doctor-staff-user'),
        selectBlock: document.getElementById('doctor-staff-select-block'),
        editing: document.getElementById('doctor-staff-editing'),
        editingName: document.getElementById('doctor-staff-editing-name'),
        active: document.getElementById('doctor-staff-active'),
        title: document.getElementById('doctor-staff-modal-title'),
        subtitle: document.getElementById('doctor-staff-modal-subtitle'),
    });

    const setPermissions = (form, permissions) => {
        form.querySelectorAll('input[name="permissions[]"]').forEach(input => {
            input.checked = permissions.includes(input.value);
        });
    };

    const prepareCreate = () => {
        const nodes = elements();

        if (!nodes.form || !nodes.method || !nodes.user || !nodes.active) {
            return;
        }

        nodes.form.reset();
        nodes.form.action = nodes.form.dataset.storeAction;
        nodes.method.disabled = true;
        nodes.user.disabled = false;
        nodes.user.required = true;
        nodes.user.value = '';
        nodes.selectBlock.hidden = false;
        nodes.editing.hidden = true;
        nodes.active.checked = true;
        nodes.title.textContent = t('authorize_employee');
        nodes.subtitle.textContent = t('choose_an_employee_and_grant_the_minimum');
        window.jQuery?.(nodes.user).trigger('change.select2');
    };

    const prepareEdit = button => {
        const nodes = elements();

        if (!nodes.form || !nodes.method || !nodes.user || !nodes.active) {
            return;
        }

        nodes.form.reset();
        nodes.form.action = button.dataset.action;
        nodes.method.disabled = false;
        nodes.user.required = false;
        nodes.user.disabled = true;
        nodes.selectBlock.hidden = true;
        nodes.editing.hidden = false;
        nodes.editingName.textContent = button.dataset.name || '';
        nodes.active.checked = button.dataset.active === '1';
        nodes.title.textContent = t('edit_employee_permissions');
        nodes.subtitle.textContent = t('staff_subtitle', { name: button.dataset.name || t('employee') });

        try {
            setPermissions(nodes.form, JSON.parse(button.dataset.permissions || '[]'));
        } catch (error) {
            setPermissions(nodes.form, []);
        }
    };

    document.addEventListener('click', event => {
        const createButton = event.target.closest('[data-doctor-staff-create]');
        const editButton = event.target.closest('[data-doctor-staff-edit]');

        if (createButton) {
            prepareCreate();
        }

        if (editButton) {
            prepareEdit(editButton);
        }
    });

    window.FacilityDoctorStaff = {
        refresh: () => {},
    };
})();
