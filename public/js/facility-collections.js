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

    const bindTransferProof = () => {
        const form = document.querySelector('#fcl-payment-form');

        if (!form || form.dataset.proofBound === 'true') {
            return;
        }

        const method = form.querySelector('[name="method"]');
        const field = form.querySelector('[data-fcl-proof-field]');
        const input = form.querySelector('[data-fcl-proof-input]');
        const preview = form.querySelector('[data-fcl-proof-preview]');
        const previewImage = preview?.querySelector('img');
        const fileName = form.querySelector('[data-fcl-proof-name]');
        const clearButton = form.querySelector('[data-fcl-proof-clear]');
        let previewUrl;

        if (!method || !field || !input || !preview || !previewImage || !fileName) {
            return;
        }

        form.dataset.proofBound = 'true';

        const clearProof = () => {
            input.value = '';
            fileName.textContent = t('اختر صورة الحوالة');
            preview.hidden = true;
            previewImage.removeAttribute('src');

            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = undefined;
            }
        };
        const updateMethod = () => {
            const needsProof = method.value === 'bank_transfer';
            field.hidden = !needsProof;
            input.required = needsProof;

            if (!needsProof) {
                clearProof();
            }
        };

        method.addEventListener('change', updateMethod);
        window.jQuery?.(method).on('select2:select.facilityCollectionProof', updateMethod);
        input.addEventListener('change', () => {
            const file = input.files?.[0];

            if (!file) {
                clearProof();
                return;
            }

            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }

            previewUrl = URL.createObjectURL(file);
            previewImage.src = previewUrl;
            preview.hidden = false;
            fileName.textContent = file.name;
        });
        clearButton?.addEventListener('click', clearProof);
        updateMethod();
    };

    const bind = () => {
        const form = document.querySelector('[data-facility-collections-filters]');

        if (!form || form.dataset.bound === 'true') {
            return;
        }

        form.dataset.bound = 'true';
        form.querySelectorAll('select, input[type="date"]').forEach(field => {
            field.addEventListener('change', () => applyFilters(form));
            window.jQuery?.(field).on('select2:select.facilityCollections select2:clear.facilityCollections', () => applyFilters(form));
        });
        form.querySelector('input[type="search"]')?.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => applyFilters(form), 350);
        });
        form.querySelector('[data-facility-collections-reset]')?.addEventListener('click', () => {
            window.FacilityAjax?.navigate(form.action, { push: true });
        });
        document.querySelectorAll('[data-facility-collections-pagination] a').forEach(link => {
            link.dataset.facilityAjaxLink = '';
        });
    };

    const refresh = () => {
        window.TheraSelect2?.refresh(document);
        bind();
        bindTransferProof();
    };

    window.FacilityCollections = { refresh };
    document.addEventListener('DOMContentLoaded', refresh);
})();
