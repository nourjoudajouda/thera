(() => {
    'use strict';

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
                empty.textContent = 'لا توجد أوقات متاحة في هذا التاريخ.';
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

        timeSelect.replaceChildren(option('', slots.length ? 'اختر الوقت' : 'لا توجد أوقات متاحة'));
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
                note.textContent = 'اختر الطبيب والخدمة والتاريخ لعرض الأوقات المتاحة.';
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
            slotsContainer.innerHTML = '<div class="rs-slots-empty">جارٍ تحميل الأوقات...</div>';
            timeSelect.value = '';
            updateReview(form);
        } else {
            timeSelect.disabled = true;
            timeSelect.replaceChildren(option('', 'جارٍ تحميل الأوقات...'));
            refreshSelect(timeSelect);
        }

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                throw new Error('تعذر تحميل الأوقات المتاحة.');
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
        setTimeState(form);
        window.TheraSelect2?.refresh(form);
    };

    const prepareEdit = button => {
        const form = document.getElementById('facility-appointment-edit-form');
        if (!form) {
            return;
        }

        form.reset();
        form.action = button.dataset.action;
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
            newSummary.textContent = selectedTime && date ? `${date} · ${selectedTime}` : 'لم يتم الاختيار بعد';
        }
        review?.classList.toggle('no-slot', !selectedTime);
        if (submit) {
            submit.disabled = !selectedTime || !acknowledged || !reason;
        }
    };

    const lookupPatient = async form => {
        const phone = form.querySelector('[data-appointment-patient-phone]')?.value.trim();
        const service = form.querySelector('[data-appointment-service]')?.value;
        const result = form.querySelector('[data-appointment-patient-lookup]');

        if (!result || !form.dataset.patientLookupUrl || !service || !/^\+?[0-9]{8,15}$/.test(phone || '')) {
            if (result) {
                result.hidden = true;
            }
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
                throw new Error('تعذر البحث عن ملف المريض.');
            }

            const data = await response.json();
            result.hidden = false;
            result.classList.toggle('is-existing', data.exists);
            result.querySelector('p').textContent = data.message;
            if (data.exists && data.name) {
                form.querySelector('[name="patient_name"]').value = data.name;
            }
        } catch (error) {
            result.hidden = false;
            result.classList.remove('is-existing');
            result.querySelector('p').textContent = error.message;
        }
    };

    const prepareStatus = button => {
        const form = document.getElementById('facility-appointment-status-form');
        const action = button.dataset.action;
        if (!form) {
            return;
        }

        form.reset();
        form.action = button.dataset.url;
        form.elements.action.value = action;
        form.elements.revision.value = button.dataset.revision;
        const isCancellation = action === 'cancelled';
        document.getElementById('facility-appointment-status-title').textContent = isCancellation ? 'إلغاء الموعد' : 'تسجيل عدم الحضور';
        document.getElementById('facility-appointment-status-subtitle').textContent = `${button.dataset.name} — سيبقى الموعد محفوظًا في السجل.`;
        form.querySelector('[data-status-submit-label]').textContent = isCancellation ? 'تأكيد الإلغاء' : 'تأكيد عدم الحضور';
    };

    document.addEventListener('change', event => {
        const field = event.target.closest('[data-appointment-service], [data-appointment-date]');
        const form = field?.closest('[data-appointment-form]');
        if (form) {
            loadAvailability(form);
            if (form.dataset.patientLookupUrl) {
                lookupPatient(form);
            }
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

    window.FacilityAppointments = {
        refresh: () => window.TheraSelect2?.refresh(document.querySelector('.facility-appointments-page')),
    };
})();
