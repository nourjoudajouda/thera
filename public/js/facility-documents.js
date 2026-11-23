(() => {
    'use strict';

    let searchTimer;

    const navigate = form => {
        const url = new URL(form.action, window.location.origin);
        new FormData(form).forEach((value, key) => {
            if (value) {
                url.searchParams.set(key, value);
            }
        });
        window.FacilityAjax?.navigate(url, {push: true});
    };

    const bindSelects = () => {
        if (!window.jQuery) {
            return;
        }

        window.jQuery(document)
            .off('change.facilityDocuments', '[data-facility-documents-filters] select')
            .on('change.facilityDocuments', '[data-facility-documents-filters] select', function () {
                navigate(this.closest('[data-facility-documents-filters]'));
            });
    };

    document.addEventListener('input', event => {
        const form = event.target.closest('[data-facility-documents-filters]');
        if (!form || !event.target.matches('[name="search"]')) {
            return;
        }

        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => navigate(form), 350);
    });

    document.addEventListener('change', event => {
        const form = event.target.closest('[data-facility-documents-filters]');
        if (form && event.target.matches('input[type="date"]')) {
            navigate(form);
        }
    });

    document.addEventListener('submit', event => {
        const form = event.target.closest('[data-facility-documents-filters]');
        if (!form || event.defaultPrevented) {
            return;
        }
        event.preventDefault();
        navigate(form);
    });

    document.addEventListener('click', event => {
        if (event.defaultPrevented) {
            return;
        }

        const reset = event.target.closest('[data-facility-documents-reset]');
        if (reset) {
            const form = reset.closest('[data-facility-documents-filters]');
            form.reset();
            window.jQuery?.(form).find('select').trigger('change.select2');
            window.FacilityAjax?.navigate(form.action, {push: true});
            return;
        }

        const paginationLink = event.target.closest('[data-facility-documents-pagination] a');
        if (paginationLink && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && window.FacilityAjax?.navigate) {
            event.preventDefault();
            window.FacilityAjax?.navigate(paginationLink.href, {push: true});
        }
    });

    bindSelects();
    window.FacilityDocuments = {
        refresh() {
            window.TheraSelect2?.refresh(document.querySelector('.facility-documents-page'));
            bindSelects();
        },
    };
})();
