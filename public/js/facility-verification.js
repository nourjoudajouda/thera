(() => {
    'use strict';

    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-verification-upload-trigger]');

        if (!trigger) {
            return;
        }

        trigger.closest('[data-verification-upload-form]')?.querySelector('input[type="file"]')?.click();
    });

    document.addEventListener('change', event => {
        const input = event.target;

        if (!(input instanceof HTMLInputElement) || !input.matches('[data-verification-upload-form] input[type="file"]')) {
            return;
        }

        if (input.files?.length) {
            input.closest('form')?.requestSubmit();
        }
    });
})();
