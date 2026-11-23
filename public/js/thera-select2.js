(() => {
    const technicalSelector = [
        '[data-select2="off"]',
        '[data-dropdown-select]',
        '[data-patient-picker-url]',
        '[data-thera-patient-picker-url]',
        '.select2-hidden-accessible',
        '.swal2-select',
        '.swal2-popup select',
        '.hidden',
        '[aria-hidden="true"]',
    ].join(',');

    const normalizeLegacySelect = select => {
        if (!select.classList.contains('thera-native-select-hidden')) {
            return;
        }

        const legacyWrapper = select.closest('.thera-custom-select');

        if (legacyWrapper?.parentNode) {
            legacyWrapper.parentNode.insertBefore(select, legacyWrapper);
            legacyWrapper.remove();
        }

        select.classList.remove('thera-native-select-hidden');
    };

    const shouldSkip = select => {
        if (!(select instanceof HTMLSelectElement) || select.matches(technicalSelector)) {
            return true;
        }

        return select.closest('template, .swal2-container') !== null;
    };

    const placeholderFor = select => {
        if (select.dataset.placeholder) {
            return select.dataset.placeholder;
        }

        const emptyOption = Array.from(select.options).find(option => option.value === '');

        return emptyOption?.textContent?.trim() || undefined;
    };

    const initialize = select => {
        normalizeLegacySelect(select);

        if (shouldSkip(select) || !window.jQuery?.fn?.select2) {
            return;
        }

        const field = window.jQuery(select);

        if (field.hasClass('select2-hidden-accessible')) {
            return;
        }

        const dialog = select.closest('.modal, .offcanvas, [role="dialog"]');
        const placeholder = placeholderFor(select);
        const isEnglish = document.documentElement.lang === 'en';

        field.select2({
            dir: document.documentElement.dir || 'rtl',
            width: '100%',
            minimumResultsForSearch: 0,
            dropdownParent: window.jQuery(dialog || document.body),
            ...(placeholder ? { placeholder } : {}),
            language: {
                noResults: () => isEnglish ? 'No matching results' : 'لا توجد نتائج مطابقة',
                searching: () => isEnglish ? 'Searching...' : 'جارٍ البحث...',
                inputTooShort: () => isEnglish ? 'Type to search' : 'اكتب للبحث',
            },
        });
    };

    const initializeWithin = root => {
        if (root instanceof HTMLSelectElement) {
            initialize(root);
            return;
        }

        root.querySelectorAll?.('select').forEach(initialize);
    };

    const refresh = root => {
        initializeWithin(root || document);

        window.jQuery?.(root || document)
            .find('select.select2-hidden-accessible')
            .trigger('change.select2');
    };

    const start = () => {
        window.refreshTheraSelects = () => refresh(document);
        refresh(document);

        const observer = new MutationObserver(mutations => {
            mutations.forEach(mutation => {
                mutation.addedNodes.forEach(node => {
                    if (node instanceof Element) {
                        initializeWithin(node);
                    }
                });
            });
        });

        observer.observe(document.body, { childList: true, subtree: true });

        document.addEventListener('reset', event => {
            window.setTimeout(() => refresh(event.target), 0);
        }, true);
    };

    window.TheraSelect2 = { initialize, refresh };
    window.refreshTheraSelects = () => refresh(document);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true });
    } else {
        start();
    }
})();
