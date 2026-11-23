(() => {
    'use strict';
    const t = (text, values = {}) => window.facilityText?.(text, values) ?? text;


    const formElements = () => ({
        form: document.getElementById('facility-user-form'),
        method: document.getElementById('facility-user-method'),
        name: document.getElementById('facility-user-name'),
        email: document.getElementById('facility-user-email'),
        phone: document.getElementById('facility-user-phone'),
        role: document.getElementById('facility-user-role'),
        status: document.getElementById('facility-user-status'),
        password: document.getElementById('facility-user-password'),
        confirmation: document.getElementById('facility-user-password-confirmation'),
        passwordRequired: document.getElementById('facility-user-password-required'),
        confirmationRequired: document.getElementById('facility-user-confirmation-required'),
        passwordHelp: document.getElementById('facility-user-password-help'),
        title: document.getElementById('facility-user-modal-title'),
        subtitle: document.getElementById('facility-user-modal-subtitle'),
    });

    const setPasswordRequired = (nodes, required) => {
        nodes.password.required = required;
        nodes.confirmation.required = required;
        nodes.passwordRequired.hidden = !required;
        nodes.confirmationRequired.hidden = !required;
        nodes.passwordHelp.textContent = required
            ? t('شارك كلمة المرور الأولية مع الموظف بطريقة آمنة.')
            : t('اترك الحقل فارغًا للإبقاء على كلمة المرور الحالية.');
    };

    const prepareCreate = () => {
        const nodes = formElements();

        if (!nodes.form) {
            return;
        }

        nodes.form.reset();
        nodes.form.action = nodes.form.dataset.storeAction;
        nodes.method.disabled = true;
        nodes.status.value = 'active';
        setPasswordRequired(nodes, true);
        nodes.title.textContent = t('إضافة موظف');
        nodes.subtitle.textContent = t('أنشئ حساب دخول مستقلًا وحدد دور الموظف داخل المركز.');
        window.jQuery?.(nodes.role).trigger('change.select2');
        window.jQuery?.(nodes.status).trigger('change.select2');
    };

    const prepareEdit = button => {
        const nodes = formElements();

        if (!nodes.form) {
            return;
        }

        nodes.form.reset();
        nodes.form.action = button.dataset.action;
        nodes.method.disabled = false;
        nodes.name.value = button.dataset.name || '';
        nodes.email.value = button.dataset.email || '';
        nodes.phone.value = button.dataset.phone || '';
        nodes.role.value = button.dataset.role || '';
        nodes.status.value = button.dataset.status || 'active';
        setPasswordRequired(nodes, false);
        nodes.title.textContent = t('تعديل حساب الموظف');
        nodes.subtitle.textContent = t('تحديث بيانات ودور :name داخل المركز.', { name: button.dataset.name || t('الموظف') });
        window.jQuery?.(nodes.role).trigger('change.select2');
        window.jQuery?.(nodes.status).trigger('change.select2');
    };

    const normalize = value => value.trim().toLocaleLowerCase('ar');

    const filterRows = () => {
        const query = normalize(document.getElementById('facility-team-search')?.value || '');
        const role = document.getElementById('facility-team-role-filter')?.value || 'all';
        const status = document.getElementById('facility-team-status-filter')?.value || 'all';
        const rows = Array.from(document.querySelectorAll('[data-facility-user-record]'));
        let visible = 0;

        rows.forEach(row => {
            const matches = normalize(row.dataset.search || '').includes(query)
                && (role === 'all' || row.dataset.role === role)
                && (status === 'all' || row.dataset.status === status);
            row.hidden = !matches;
            visible += matches ? 1 : 0;
        });

        const count = document.getElementById('facility-team-visible-count');
        const empty = document.getElementById('facility-team-empty-row');

        if (count) {
            count.textContent = t(':count حسابات', { count: visible });
        }

        if (empty) {
            empty.hidden = visible !== 0;
        }
    };

    document.addEventListener('click', event => {
        const createButton = event.target.closest('[data-facility-user-create]');
        const editButton = event.target.closest('[data-facility-user-edit]');

        if (createButton) {
            prepareCreate();
        }

        if (editButton) {
            prepareEdit(editButton);
        }

        if (event.target.closest('#facility-team-reset-filters')) {
            const search = document.getElementById('facility-team-search');
            const role = document.getElementById('facility-team-role-filter');
            const status = document.getElementById('facility-team-status-filter');

            search.value = '';
            role.value = 'all';
            status.value = 'all';
            window.jQuery?.(role).trigger('change.select2');
            window.jQuery?.(status).trigger('change.select2');
            filterRows();
        }
    });

    document.addEventListener('input', event => {
        if (event.target.matches('#facility-team-search')) {
            filterRows();
        }
    });
    document.addEventListener('change', event => {
        if (event.target.matches('#facility-team-role-filter, #facility-team-status-filter')) {
            filterRows();
        }
    });
})();
