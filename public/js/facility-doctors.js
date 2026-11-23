(() => {
    'use strict';

    const translations = window.facilityDoctorTranslations || {};
    const translate = (key, replacements = {}) => Object.entries(replacements).reduce(
        (message, [placeholder, value]) => message.replace(`:${placeholder}`, value),
        translations[key] || key,
    );

    const normalize = value => String(value || '')
        .normalize('NFKD')
        .replace(/[\u064B-\u065F\u0670]/g, '')
        .toLocaleLowerCase('ar')
        .trim();

    const applyFilters = () => {
        const search = normalize(document.getElementById('facility-doctor-search')?.value);
        const specialty = document.getElementById('facility-doctor-specialty-filter')?.value || 'all';
        const status = document.getElementById('facility-doctor-status-filter')?.value || 'all';
        const records = Array.from(document.querySelectorAll('[data-doctor-record]'));

        records.forEach(record => {
            const matchesSearch = search === '' || normalize(record.dataset.search).includes(search);
            const matchesSpecialty = specialty === 'all' || record.dataset.specialty === specialty;
            const matchesStatus = status === 'all' || record.dataset.status === status;
            record.hidden = !(matchesSearch && matchesSpecialty && matchesStatus);
        });

        const visibleRows = document.querySelectorAll('.facility-doctors-table tbody [data-doctor-record]:not([hidden])').length;
        const count = document.getElementById('facility-doctors-visible-count');
        const empty = document.getElementById('facility-doctors-empty');

        if (count) {
            count.textContent = translate('doctor_count', { count: visibleRows });
        }

        if (empty) {
            empty.hidden = visibleRows > 0;
        }
    };

    const resetFilters = () => {
        const search = document.getElementById('facility-doctor-search');
        const specialty = document.getElementById('facility-doctor-specialty-filter');
        const status = document.getElementById('facility-doctor-status-filter');

        if (search) {
            search.value = '';
        }

        if (specialty) {
            specialty.value = 'all';
        }

        if (status) {
            status.value = 'all';
        }

        window.jQuery?.(specialty).trigger('change.select2');
        window.jQuery?.(status).trigger('change.select2');
        applyFilters();
    };

    const syncSelectedDoctor = select => {
        const option = select?.selectedOptions?.[0];
        const name = document.getElementById('invitation-doctor-name');
        const email = document.getElementById('invitation-doctor-email');
        const specialty = document.getElementById('invitation-specialty-id');
        const manualFields = document.getElementById('invitation-manual-doctor-fields');
        const selectedDoctorNote = document.getElementById('invitation-selected-doctor-note');
        const selectedDoctorName = document.getElementById('invitation-selected-doctor-name');
        const selectedDoctorEmail = document.getElementById('invitation-selected-doctor-email');
        const hasDoctor = Boolean(option?.value);

        if (!name || !email) {
            return;
        }

        name.required = !hasDoctor;
        email.required = !hasDoctor;
        name.disabled = hasDoctor;
        email.disabled = hasDoctor;

        if (manualFields) {
            manualFields.hidden = hasDoctor;
            manualFields.setAttribute('aria-hidden', String(hasDoctor));
        }

        if (selectedDoctorNote) {
            selectedDoctorNote.hidden = !hasDoctor;
        }

        if (hasDoctor) {
            if (selectedDoctorName) {
                selectedDoctorName.textContent = option.dataset.name || '';
            }

            if (selectedDoctorEmail) {
                selectedDoctorEmail.textContent = option.dataset.email || '';
            }

            if (specialty && option.dataset.specialty && specialty.querySelector(`option[value="${option.dataset.specialty}"]`)) {
                specialty.value = option.dataset.specialty;
                window.jQuery?.(specialty).trigger('change.select2');
            }
        }
    };

    const initializeDoctorInvitation = () => {
        syncSelectedDoctor(document.getElementById('invitation-doctor-id'));

        if (!window.jQuery) {
            return;
        }

        window.jQuery(document)
            .off('.facilityDoctors', '#invitation-doctor-id')
            .on(
                'change.facilityDoctors select2:select.facilityDoctors select2:clear.facilityDoctors',
                '#invitation-doctor-id',
                event => syncSelectedDoctor(event.currentTarget),
            );
    };

    const prepareMembershipForm = button => {
        const form = document.getElementById('facility-doctor-membership-form');
        const subtitle = document.getElementById('doctor-membership-subtitle');
        const role = document.getElementById('doctor-membership-role');
        const status = document.getElementById('doctor-membership-status');

        if (!form || !role || !status) {
            return;
        }

        form.action = button.dataset.action;
        role.value = button.dataset.role;
        status.value = button.dataset.status;

        if (subtitle) {
            subtitle.textContent = translate('membership_subtitle', { name: button.dataset.name });
        }

        window.jQuery?.(role).trigger('change.select2');
        window.jQuery?.(status).trigger('change.select2');
    };

    document.addEventListener('input', event => {
        if (event.target.matches('#facility-doctor-search')) {
            applyFilters();
        }
    });

    document.addEventListener('change', event => {
        if (event.target.matches('#facility-doctor-specialty-filter, #facility-doctor-status-filter')) {
            applyFilters();
        }

        if (event.target.matches('#invitation-doctor-id')) {
            syncSelectedDoctor(event.target);
        }
    });

    document.addEventListener('click', event => {
        const editButton = event.target.closest('[data-doctor-membership-edit]');

        if (editButton) {
            prepareMembershipForm(editButton);
            return;
        }

        if (event.target.closest('#facility-doctor-reset-filters')) {
            resetFilters();
        }
    });

    document.addEventListener('reset', event => {
        if (!event.target.matches('#facility-doctor-invitation-form')) {
            return;
        }

        window.setTimeout(() => syncSelectedDoctor(document.getElementById('invitation-doctor-id')), 0);
    });

    const initialize = () => {
        const requestedStatus = window.location?.search
            ? new URLSearchParams(window.location.search).get('status')
            : null;
        const statusFilter = document.getElementById('facility-doctor-status-filter');

        if (['active', 'pending', 'suspended', 'rejected', 'cancelled'].includes(requestedStatus)
            && statusFilter?.querySelector(`option[value="${requestedStatus}"]`)) {
            statusFilter.value = requestedStatus;
            window.jQuery?.(statusFilter).trigger('change.select2');
        }

        applyFilters();
        initializeDoctorInvitation();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
})();
