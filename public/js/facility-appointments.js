(() => {
    'use strict';

    const translations = window.facilityAppointmentTranslations || {};
    const text = (key, replacements = {}) => Object.entries(replacements).reduce(
        (value, [name, replacement]) => value.replaceAll(`:${name}`, replacement),
        translations[key] || key,
    );
    let select2DependencyPromise;

    const loadExternalScript = source => new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = source;
        script.async = false;
        script.dataset.facilitySelect2Fallback = '';
        script.addEventListener('load', resolve, { once: true });
        script.addEventListener('error', () => reject(new Error(text('select_library_error'))), { once: true });
        document.head.append(script);
    });

    const ensureSelect2Dependencies = () => {
        if (window.jQuery?.fn?.select2) {
            return Promise.resolve();
        }

        if (select2DependencyPromise) {
            return select2DependencyPromise;
        }

        if (!document.querySelector('[data-facility-select2-fallback-style]')) {
            const stylesheet = document.createElement('link');
            stylesheet.rel = 'stylesheet';
            stylesheet.href = 'https://unpkg.com/select2@4.1.0-rc.0/dist/css/select2.min.css';
            stylesheet.dataset.facilitySelect2FallbackStyle = '';
            document.head.append(stylesheet);
        }

        select2DependencyPromise = (async () => {
            if (!window.jQuery) {
                await loadExternalScript('https://unpkg.com/jquery@3.7.1/dist/jquery.min.js');
            }
            if (!window.jQuery?.fn?.select2) {
                await loadExternalScript('https://unpkg.com/select2@4.1.0-rc.0/dist/js/select2.min.js');
            }
        })();

        return select2DependencyPromise;
    };

    const option = (value, label) => {
        const node = document.createElement('option');
        node.value = value;
        node.textContent = label;

        return node;
    };

    const refreshSelect = select => {
        if (window.jQuery?.fn.select2 && select.classList.contains('select2-hidden-accessible')) {
            window.jQuery(select).trigger('change.select2');
        }
    };

    const setPatientEmailRequirement = (form, required) => {
        const field = form.querySelector('[data-appointment-patient-email-field]');
        const input = form.querySelector('[data-appointment-patient-email]');
        if (!field || !input) {
            return;
        }

        field.hidden = !required;
        input.disabled = !required;
        input.required = required;
        if (!required) {
            input.value = '';
        }
    };

    const loadInitialPatientOptions = async form => {
        const picker = form.querySelector('[data-thera-patient-picker-url]');
        const serviceId = form.querySelector('[data-appointment-service]')?.value;
        const existingPatientMode = form.querySelector('[data-appointment-patient-mode]')?.value === 'thera';
        if (!picker || !serviceId || !existingPatientMode) {
            return;
        }

        if (picker.dataset.loadedServiceId === serviceId || picker.dataset.loadingServiceId === serviceId) {
            return;
        }

        picker.dataset.loadingServiceId = serviceId;
        const selectedValue = picker.value;
        const selectedLabel = picker.selectedOptions[0]?.textContent || '';

        try {
            const url = new URL(form.dataset.theraPatientsUrl, window.location.origin);
            url.searchParams.set('doctor_service_id', serviceId);
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                throw new Error(text('patients_load_error'));
            }

            const data = await response.json();
            if (form.querySelector('[data-appointment-service]')?.value !== serviceId) {
                return;
            }

            picker.replaceChildren(option('', ''));
            (data.results || []).forEach(patient => picker.append(option(patient.id, patient.text)));
            if (selectedValue && !Array.from(picker.options).some(item => item.value === selectedValue)) {
                picker.append(option(selectedValue, selectedLabel));
            }
            picker.value = selectedValue;
            picker.dataset.loadedServiceId = serviceId;
            refreshSelect(picker);
        } catch (error) {
            if (!picker.options.length || picker.options.length === 1) {
                picker.replaceChildren(option('', error.message));
                refreshSelect(picker);
            }
        } finally {
            delete picker.dataset.loadingServiceId;
        }
    };

    const updatePatientSelectionState = form => {
        const picker = form.querySelector('[data-thera-patient-picker-url]');
        const mode = form.querySelector('[data-appointment-patient-mode]');
        const existingPatientFields = form.querySelector('[data-appointment-existing-patient-fields]');
        const newPatientFields = form.querySelector('[data-appointment-new-patient-fields]');
        const lookupResult = form.querySelector('[data-appointment-patient-lookup]');
        if (!picker || !mode || !existingPatientFields || !newPatientFields) {
            return;
        }

        const existingPatientMode = mode.value === 'thera';
        existingPatientFields.hidden = !existingPatientMode;
        picker.required = existingPatientMode;
        newPatientFields.hidden = existingPatientMode;
        newPatientFields.disabled = existingPatientMode;
        setPatientEmailRequirement(form, !existingPatientMode);
        form.querySelectorAll('[data-appointment-patient-mode-choice]').forEach(button => {
            const selected = button.dataset.appointmentPatientModeChoice === mode.value;
            button.classList.toggle('is-active', selected);
            button.setAttribute('aria-pressed', String(selected));
        });
        if (existingPatientMode && lookupResult) {
            lookupResult.hidden = true;
        }

        syncPatientPickerService(form);
    };

    const syncPatientPickerService = form => {
        const picker = form.querySelector('[data-thera-patient-picker-url]');
        const service = form.querySelector('[data-appointment-service]');
        if (!picker || !service) {
            return;
        }

        const existingPatientMode = form.querySelector('[data-appointment-patient-mode]')?.value === 'thera';
        picker.disabled = !existingPatientMode || !service.value;
        window.jQuery?.(picker).trigger('change.select2');
        loadInitialPatientOptions(form);
    };

    const initializePatientPicker = form => {
        const picker = form.querySelector('[data-thera-patient-picker-url]');
        if (!picker || !window.jQuery?.fn.select2 || window.jQuery(picker).hasClass('select2-hidden-accessible')) {
            syncPatientPickerService(form);
            updatePatientSelectionState(form);
            return;
        }

        const field = window.jQuery(picker);
        const dialog = picker.closest('[role="dialog"]');
        field.select2({
            dir: document.documentElement.dir,
            width: '100%',
            allowClear: true,
            minimumInputLength: 0,
            placeholder: picker.dataset.placeholder,
            dropdownParent: window.jQuery(dialog || document.body),
            language: {
                noResults: () => text('patient_no_results'),
                searching: () => text('patient_searching'),
                errorLoading: () => text('patient_search_error'),
            },
            ajax: {
                url: form.dataset.theraPatientsUrl,
                dataType: 'json',
                delay: 350,
                cache: false,
                data: params => ({
                    q: (params.term || '').trim(),
                    doctor_service_id: form.querySelector('[data-appointment-service]')?.value,
                }),
            },
        }).on('change.facilityTheraPatient select2:clear.facilityTheraPatient', () => updatePatientSelectionState(form));

        syncPatientPickerService(form);
        updatePatientSelectionState(form);
    };

    const setTimeState = (form, slots = [], selectedTime = '') => {
        const timeSelect = form.querySelector('[data-appointment-time]');

        if (!timeSelect) {
            return;
        }

        const slotsContainer = form.querySelector('[data-appointment-slots]');
        if (slotsContainer) {
            timeSelect.value = slots.includes(selectedTime) ? selectedTime : '';
            slotsContainer.replaceChildren();

            if (!slots.length) {
                const empty = document.createElement('div');
                empty.className = 'rs-slots-empty';
                empty.textContent = text('no_slots');
                slotsContainer.append(empty);
            } else {
                slots.forEach(time => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'rs-slot';
                    button.dataset.appointmentSlot = time;
                    button.textContent = time;
                    button.setAttribute('aria-pressed', String(time === timeSelect.value));
                    slotsContainer.append(button);
                });
            }

            updateReview(form);
            return;
        }

        timeSelect.replaceChildren(option('', slots.length ? text('choose_time') : text('no_available_times')));
        slots.forEach(time => timeSelect.append(option(time, time)));
        timeSelect.disabled = slots.length === 0;
        timeSelect.value = slots.includes(selectedTime) ? selectedTime : '';
        refreshSelect(timeSelect);
    };

    const loadAvailability = async (form, selectedTime = '') => {
        const service = form.querySelector('[data-appointment-service]')?.value;
        const date = form.querySelector('[data-appointment-date]')?.value;
        const note = form.querySelector('[data-appointment-availability-note] p');

        if (!service || !date) {
            setTimeState(form);
            if (note) {
                note.textContent = text('choose_service_date');
            }
            return;
        }

        const url = new URL(form.dataset.availabilityUrl, window.location.origin);
        url.searchParams.set('doctor_service_id', service);
        url.searchParams.set('date', date);
        const appointmentId = form.querySelector('[data-appointment-id]')?.value;
        if (appointmentId) {
            url.searchParams.set('appointment', appointmentId);
        }

        const timeSelect = form.querySelector('[data-appointment-time]');
        const slotsContainer = form.querySelector('[data-appointment-slots]');
        if (slotsContainer) {
            const loading = document.createElement('div');
            loading.className = 'rs-slots-empty';
            loading.textContent = text('loading_times');
            slotsContainer.replaceChildren(loading);
            timeSelect.value = '';
            updateReview(form);
        } else {
            timeSelect.disabled = true;
            timeSelect.replaceChildren(option('', text('loading_times')));
            refreshSelect(timeSelect);
        }

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                throw new Error(text('times_load_error'));
            }

            const data = await response.json();
            setTimeState(form, data.slots || [], selectedTime);
            if (note) {
                note.textContent = `${data.status} — ${data.note || ''}`;
            }
        } catch (error) {
            setTimeState(form);
            if (note) {
                note.textContent = error.message;
            }
        }
    };

    const prepareCreate = () => {
        const form = document.querySelector('#facility-appointment-create-modal [data-appointment-form]');
        if (!form) {
            return;
        }

        form.reset();
        const requestKey = form.querySelector('[name="request_key"]');
        if (requestKey && window.crypto?.randomUUID) {
            requestKey.value = window.crypto.randomUUID();
        }
        const patientPicker = form.querySelector('[data-thera-patient-picker-url]');
        if (patientPicker) {
            window.jQuery?.(patientPicker).val('').trigger('change');
        }
        updatePatientSelectionState(form);
        setTimeState(form);
        window.TheraSelect2?.refresh(form);
    };

    const prepareEdit = button => {
        const form = document.getElementById('facility-appointment-edit-form');
        if (!form) {
            return;
        }

        form.reset();
        form.setAttribute('action', button.dataset.action);
        form.querySelector('[data-appointment-id]').value = button.dataset.appointment;
        form.querySelector('[data-appointment-revision]').value = button.dataset.revision;
        form.querySelector('[data-appointment-patient]').textContent = `${button.dataset.name} — #${button.dataset.appointment}`;
        form.querySelector('[data-appointment-current]').textContent = button.dataset.currentLabel;
        form.querySelector('[data-appointment-doctor-service]').textContent = `${button.dataset.doctorName} — ${button.dataset.serviceName}`;
        form.querySelector('[data-appointment-status-label]').textContent = button.dataset.statusLabel;
        form.querySelector('[data-appointment-doctor]').textContent = button.dataset.doctorName;
        form.querySelector('[data-appointment-service]').value = button.dataset.service;
        form.querySelector('[data-appointment-date]').value = button.dataset.date;
        form.querySelector('[name="notes"]').value = button.dataset.notes || '';
        form.querySelector('[name="reason"]').value = '';
        form.querySelector('[data-appointment-acknowledge]').checked = false;
        form.querySelector('[data-appointment-old-summary]').textContent = button.dataset.currentLabel;
        updateReview(form);
        loadAvailability(form, button.dataset.time);
    };

    const updateReview = form => {
        const selectedTime = form.querySelector('[data-appointment-time]')?.value;
        const date = form.querySelector('[data-appointment-date]')?.value;
        const review = form.querySelector('[data-appointment-review]');
        const newSummary = form.querySelector('[data-appointment-new-summary]');
        const acknowledged = form.querySelector('[data-appointment-acknowledge]')?.checked;
        const reason = form.querySelector('[name="reason"]')?.value.trim();
        const submit = form.querySelector('[data-appointment-reschedule-submit]');

        if (newSummary) {
            newSummary.textContent = selectedTime && date ? `${date} · ${selectedTime}` : text('not_selected');
        }
        review?.classList.toggle('no-slot', !selectedTime);
        if (submit) {
            submit.disabled = !selectedTime || !acknowledged || !reason;
        }
    };

    const lookupPatient = async form => {
        if (form.querySelector('[data-appointment-patient-mode]')?.value === 'thera') {
            const result = form.querySelector('[data-appointment-patient-lookup]');
            if (result) {
                result.hidden = true;
            }
            return;
        }

        const phone = form.querySelector('[data-appointment-patient-phone]')?.value.trim();
        const service = form.querySelector('[data-appointment-service]')?.value;
        const result = form.querySelector('[data-appointment-patient-lookup]');

        if (!result || !form.dataset.patientLookupUrl || !service || !/^\+?[0-9]{8,15}$/.test(phone || '')) {
            if (result) {
                result.hidden = true;
            }
            setPatientEmailRequirement(form, true);
            return;
        }

        const url = new URL(form.dataset.patientLookupUrl, window.location.origin);
        url.searchParams.set('doctor_service_id', service);
        url.searchParams.set('phone', phone);

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) {
                throw new Error(text('patient_lookup_error'));
            }

            const data = await response.json();
            result.hidden = false;
            result.classList.toggle('is-existing', data.exists);
            result.querySelector('p').textContent = data.message;
            setPatientEmailRequirement(form, data.requires_email !== false);
            if (data.exists && data.name) {
                form.querySelector('[name="patient_name"]').value = data.name;
            }
        } catch (error) {
            result.hidden = false;
            result.classList.remove('is-existing');
            result.querySelector('p').textContent = error.message;
            setPatientEmailRequirement(form, true);
        }
    };

    const prepareStatus = button => {
        const form = document.getElementById('facility-appointment-status-form');
        const action = button.dataset.action;
        if (!form) {
            return;
        }

        form.reset();
        form.setAttribute('action', button.dataset.url);
        form.elements.action.value = action;
        form.elements.revision.value = button.dataset.revision;
        const isCancellation = action === 'cancelled';
        document.getElementById('facility-appointment-status-title').textContent = isCancellation ? text('cancel_title') : text('no_show_title');
        document.getElementById('facility-appointment-status-subtitle').textContent = text('status_subtitle', { patient: button.dataset.name });
        form.querySelector('[data-status-submit-label]').textContent = isCancellation ? text('confirm_cancel') : text('confirm_no_show');
    };

    document.addEventListener('change', event => {
        const field = event.target.closest('[data-appointment-service], [data-appointment-date]');
        const form = field?.closest('[data-appointment-form]');
        if (form) {
            loadAvailability(form);
            syncPatientPickerService(form);
            if (form.dataset.patientLookupUrl) {
                lookupPatient(form);
            }
        }

        const patientPicker = event.target.closest('[data-thera-patient-picker-url]');
        const patientForm = patientPicker?.closest('[data-appointment-form]');
        if (patientForm) {
            updatePatientSelectionState(patientForm);
        }

        const filters = event.target.closest('[data-facility-appointment-filters]');
        if (filters && !event.target.matches('select')) {
            navigateFilters(filters);
        }

        const rescheduleForm = event.target.closest('#facility-appointment-edit-form');
        if (rescheduleForm && event.target.matches('[data-appointment-acknowledge]')) {
            updateReview(rescheduleForm);
        }
    });

    let searchTimer;
    document.addEventListener('input', event => {
        const filters = event.target.closest('[data-facility-appointment-filters]');
        if (filters && event.target.matches('[name="search"]')) {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => navigateFilters(filters), 350);
        }

        const rescheduleForm = event.target.closest('#facility-appointment-edit-form');
        if (rescheduleForm && event.target.matches('[name="reason"]')) {
            updateReview(rescheduleForm);
        }
    });

    document.addEventListener('focusout', event => {
        const phone = event.target.closest('[data-appointment-patient-phone]');
        const form = phone?.closest('[data-appointment-form]');
        if (form) {
            lookupPatient(form);
        }
    });

    document.addEventListener('click', event => {
        const createButton = event.target.closest('[data-appointment-create]');
        if (createButton) {
            prepareCreate();
            return;
        }

        const patientModeButton = event.target.closest('[data-appointment-patient-mode-choice]');
        if (patientModeButton) {
            const form = patientModeButton.closest('[data-appointment-form]');
            const mode = form?.querySelector('[data-appointment-patient-mode]');
            if (!form || !mode) {
                return;
            }

            mode.value = patientModeButton.dataset.appointmentPatientModeChoice;
            if (mode.value === 'new_thera') {
                const picker = form.querySelector('[data-thera-patient-picker-url]');
                window.jQuery?.(picker).val('').trigger('change');
            }
            updatePatientSelectionState(form);
            return;
        }

        const editButton = event.target.closest('[data-appointment-edit]');
        if (editButton) {
            prepareEdit(editButton);
            return;
        }

        const statusButton = event.target.closest('[data-appointment-status]');
        if (statusButton) {
            prepareStatus(statusButton);
            return;
        }

        const slotButton = event.target.closest('[data-appointment-slot]');
        if (slotButton) {
            const form = slotButton.closest('[data-appointment-form]');
            form.querySelector('[data-appointment-time]').value = slotButton.dataset.appointmentSlot;
            form.querySelectorAll('[data-appointment-slot]').forEach(button => button.setAttribute('aria-pressed', String(button === slotButton)));
            updateReview(form);
            return;
        }

        const resetButton = event.target.closest('[data-appointment-filters-reset]');
        if (resetButton) {
            const filters = resetButton.closest('[data-facility-appointment-filters]');
            filters.reset();
            window.jQuery?.(filters).find('select').trigger('change.select2');
            window.FacilityAjax?.navigate(filters.action, { push: true });
            return;
        }

        const pageLink = event.target.closest('[data-facility-appointment-pagination] a');
        if (pageLink && !event.defaultPrevented) {
            event.preventDefault();
            window.FacilityAjax?.navigate(pageLink.href, { push: true });
        }
    });

    document.addEventListener('submit', event => {
        const form = event.target.closest('[data-facility-appointment-filters]');
        if (!form || event.defaultPrevented) {
            return;
        }

        event.preventDefault();
        navigateFilters(form);
    });

    const navigateFilters = form => {
        const data = new FormData(form);
        const url = new URL(form.action, window.location.origin);
        data.forEach((value, key) => {
            if (value) {
                url.searchParams.set(key, value);
            }
        });
        window.FacilityAjax?.navigate(url, { push: true });
    };

    if (window.jQuery) {
        window.jQuery(document)
            .off('change.facilityAppointmentFilters', '[data-facility-appointment-filters] select')
            .on('change.facilityAppointmentFilters', '[data-facility-appointment-filters] select', function () {
                const filters = this.closest('[data-facility-appointment-filters]');
                if (filters) {
                    navigateFilters(filters);
                }
            });
    }

    const initializeAppointmentSelects = () => {
        const root = document.querySelector('.facility-appointments-page');
        root?.querySelectorAll('[data-appointment-form]').forEach(initializePatientPicker);
        window.TheraSelect2?.refresh(root);
    };

    const refresh = () => {
        initializeAppointmentSelects();
        if (!window.jQuery?.fn?.select2) {
            ensureSelect2Dependencies()
                .then(() => {
                    window.TheraSelect2?.refresh(document);
                    initializeAppointmentSelects();
                })
                .catch(() => {});
        }
    };

    window.FacilityAppointments = { refresh };
    refresh();
    window.addEventListener('load', refresh, { once: true });
})();
