(() => {
    'use strict';
    const t = (text, values = {}) => window.facilityText?.(text, values) ?? text;


    const button = document.getElementById('facility-document-print-button');
    button?.addEventListener('click', async () => {
        if (button.disabled) {
            return;
        }

        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(button.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) {
                throw new Error(t('تعذر تسجيل طلب الطباعة. تحقق من الجلسة والصلاحية ثم حاول مجددًا.'));
            }

            await document.fonts?.ready;
            await Promise.all(Array.from(document.images).map(async image => {
                if (image.decode) {
                    await image.decode();
                }
                if (!image.complete || image.naturalWidth === 0) {
                    throw new Error(t('لم يكتمل تحميل الشعار أو الختم. أعد فتح المعاينة قبل الطباعة.'));
                }
            }));
            window.print();
        } catch (error) {
            window.TheraAlerts?.error(error.message || t('تعذر فتح الطباعة.'));
        } finally {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
    });
})();
