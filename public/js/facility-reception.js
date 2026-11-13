(() => {
    'use strict';

    const detailLabels = {
        patient: 'المريض',
        appointment: 'رقم الحجز',
        doctor: 'الطبيب',
        service: 'الخدمة',
        time: 'موعد الحجز',
        arrival: 'وقت الوصول',
        payment: 'حالة التحصيل',
        state: 'حالة الانتظار',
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
                    confirmButtonText: 'نعم، متابعة',
                    cancelButtonText: 'إلغاء',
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
