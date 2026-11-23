(() => {
    'use strict';

    const translations = window.facilityReceptionTranslations || {};
    const text = (key, replacements = {}) => Object.entries(replacements).reduce(
        (value, [name, replacement]) => value.replaceAll(`:${name}`, replacement),
        translations[key] || key,
    );
    const detailLabels = {
        patient: text('detail_patient'),
        appointment: text('detail_appointment'),
        doctor: text('detail_doctor'),
        service: text('detail_service'),
        time: text('detail_time'),
        arrival: text('detail_arrival'),
        payment: text('detail_payment'),
        state: text('detail_state'),
    };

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

    const showDetails = button => {
        const list = document.querySelector('[data-reception-details]');
        if (!list) {
            return;
        }

        list.replaceChildren();
        Object.entries(detailLabels).forEach(([key, label]) => {
            const item = document.createElement('div');
            const term = document.createElement('dt');
            const value = document.createElement('dd');
            term.textContent = label;
            value.textContent = button.dataset[key] || '—';
            item.append(term, value);
            list.append(item);
        });
    };

    const confirmOperation = async button => {
        const form = button.closest('form');
        if (!form) {
            return;
        }

        let confirmed;
        if (window.TheraAlerts?.confirm) {
            try {
                const result = await window.TheraAlerts.confirm({
                    title: button.dataset.title,
                    text: button.dataset.text,
                    confirmButtonText: text('confirm'),
                    cancelButtonText: text('cancel'),
                    icon: 'question',
                });
                confirmed = result.isConfirmed;
            } catch (error) {
                confirmed = window.confirm(`${button.dataset.title}\n${button.dataset.text}`);
            }
        } else {
            confirmed = window.confirm(`${button.dataset.title}\n${button.dataset.text}`);
        }

        if (confirmed) {
            form.requestSubmit();
        }
    };

    const manageQueue = async button => {
        const form = button.closest('[data-reception-queue-form]');
        if (!form) {
            return;
        }

        const availableOperations = {
            ...(button.dataset.canMoveUp === 'true' ? { move_up: text('move_up') } : {}),
            ...(button.dataset.canMoveDown === 'true' ? { move_down: text('move_down') } : {}),
            ...(!['late', 'departed'].includes(button.dataset.queueStatus) ? { mark_late: text('mark_late') } : {}),
            ...(button.dataset.arrived === 'true' && button.dataset.queueStatus !== 'departed' ? { mark_departed: text('mark_departed') } : {}),
            ...(['late', 'departed'].includes(button.dataset.queueStatus) ? { restore: text('restore') } : {}),
        };
        const reasons = {
            move_up: [text('reason_operational_priority'), text('reason_doctor_priority'), text('reason_order_correction')],
            move_down: [text('reason_not_present'), text('reason_patient_wait'), text('reason_order_correction')],
            mark_late: [text('reason_not_on_time'), text('reason_not_at_call')],
            mark_departed: [text('reason_left'), text('reason_pause')],
            restore: [text('reason_returned'), text('reason_state_correction')],
        };

        if (window.Swal) {
            const operationOptions = Object.entries(availableOperations).map(([value, label]) => `<option value="${value}">${label}</option>`).join('');
            const firstOperation = Object.keys(availableOperations)[0];
            const reasonOptions = (reasons[firstOperation] || []).map(reason => `<option value="${reason}">${reason}</option>`).join('');
            const result = await window.Swal.fire({
                titleText: text('manage_title', { patient: button.dataset.patient }),
                html: `<label class="fq-queue-dialog-field">${text('operation')}<select id="fq-queue-operation">${operationOptions}</select></label><label class="fq-queue-dialog-field">${text('reason')}<select id="fq-queue-reason">${reasonOptions}</select></label>`,
                showCancelButton: true,
                confirmButtonText: text('save'),
                cancelButtonText: text('cancel'),
                focusCancel: true,
                allowOutsideClick: false,
                buttonsStyling: false,
                customClass: {
                    container: 'thera-alert-container',
                    popup: 'thera-alert-popup',
                    title: 'thera-alert-title',
                    htmlContainer: 'thera-alert-text',
                    actions: 'thera-alert-actions',
                    confirmButton: 'thera-alert-button thera-alert-confirm',
                    cancelButton: 'thera-alert-button thera-alert-cancel',
                },
                didOpen: () => {
                    const operationSelect = document.getElementById('fq-queue-operation');
                    const reasonSelect = document.getElementById('fq-queue-reason');
                    operationSelect?.addEventListener('change', () => {
                        reasonSelect.replaceChildren(...(reasons[operationSelect.value] || []).map(reason => new Option(reason, reason)));
                    });
                },
                preConfirm: () => {
                    const selectedOperation = document.getElementById('fq-queue-operation')?.value;
                    const selectedReason = document.getElementById('fq-queue-reason')?.value;
                    if (!selectedOperation || !selectedReason) {
                        window.Swal.showValidationMessage(text('validation'));
                        return false;
                    }

                    return { operation: selectedOperation, reason: selectedReason };
                },
            });
            if (!result.isConfirmed) {
                return;
            }
            form.elements.operation.value = result.value.operation;
            form.elements.reason.value = result.value.reason;
            form.requestSubmit();
        } else {
            window.alert(text('dialog_error'));
        }
    };

    let searchTimer;
    document.addEventListener('input', event => {
        const form = event.target.closest('[data-facility-reception-filters]');
        if (form && event.target.matches('[name="search"]')) {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => navigateFilters(form), 350);
        }
    });

    document.addEventListener('change', event => {
        const form = event.target.closest('[data-facility-reception-filters]');
        if (form && !event.target.matches('select')) {
            navigateFilters(form);
        }
    });

    document.addEventListener('submit', event => {
        const form = event.target.closest('[data-facility-reception-filters]');
        if (!form || event.defaultPrevented) {
            return;
        }

        event.preventDefault();
        navigateFilters(form);
    });

    document.addEventListener('click', event => {
        const detailsButton = event.target.closest('[data-reception-details-button]');
        if (detailsButton) {
            showDetails(detailsButton);
            return;
        }

        const confirmButton = event.target.closest('[data-reception-confirm]');
        if (confirmButton) {
            confirmOperation(confirmButton);
            return;
        }

        const manageButton = event.target.closest('[data-reception-queue-manage]');
        if (manageButton) {
            manageQueue(manageButton);
            return;
        }

        const resetButton = event.target.closest('[data-facility-reception-reset]');
        if (resetButton) {
            const form = resetButton.closest('[data-facility-reception-filters]');
            form.reset();
            window.jQuery?.(form).find('select').trigger('change.select2');
            window.FacilityAjax?.navigate(form.action, { push: true });
        }
    });

    const bindSelectFilters = () => {
        if (!window.jQuery) {
            return;
        }

        window.jQuery(document)
            .off('change.facilityReceptionFilters', '[data-facility-reception-filters] select')
            .on('change.facilityReceptionFilters', '[data-facility-reception-filters] select', function () {
                const form = this.closest('[data-facility-reception-filters]');
                if (form) {
                    navigateFilters(form);
                }
            });
    };

    bindSelectFilters();
    window.FacilityReception = {
        refresh() {
            window.TheraSelect2?.refresh(document.querySelector('.facility-reception-page'));
            bindSelectFilters();
        },
    };
})();
