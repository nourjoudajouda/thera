(() => {
    'use strict';

    if (window.FacilityAjax) {
        return;
    }

    let busy = false;

    const readError = async response => {
        const isJson = response.headers.get('content-type')?.includes('application/json');
        const data = isJson ? await response.json() : {};
        const statusMessages = {
            401: 'انتهت جلسة الدخول. سجّل دخولك مجددًا.',
            403: 'لا تملك صلاحية تنفيذ هذا الإجراء.',
            404: 'تعذر العثور على السجل المطلوب.',
            419: 'انتهت صلاحية الجلسة. حدّث الصفحة قبل المحاولة مجددًا.',
        };
        const error = new Error(statusMessages[response.status] || data.message || 'تعذر إكمال الطلب. تحقق من الاتصال وحاول مجددًا.');
        error.errors = data.errors || {};

        throw error;
    };

    const clearErrors = form => {
        form.querySelectorAll('[data-facility-ajax-error]').forEach(node => node.remove());
        form.querySelectorAll('.is-invalid').forEach(node => node.classList.remove('is-invalid'));
    };

    const confirmsDeletion = async form => {
        const title = form.dataset.facilityConfirm || 'تأكيد الحذف';
        const text = form.dataset.facilityConfirmText || 'سيتم حذف هذا العنصر نهائيًا. هل تريد المتابعة؟';

        if (window.TheraAlerts?.confirm) {
            try {
                const result = await window.TheraAlerts.confirm({
                    title,
                    text,
                    confirmButtonText: form.dataset.facilityConfirmButton || 'نعم، حذف',
                    icon: 'warning',
                });

                return result.isConfirmed;
            } catch (error) {
                return window.confirm(`${title}\n${text}`);
            }
        }

        return window.confirm(`${title}\n${text}`);
    };

    const fieldFor = (form, name) => {
        const normalizedName = name.replace(/\.([^.]+)/g, '[$1]');

        return Array.from(form.elements).find(element => element.name === name || element.name === normalizedName);
    };

    const showError = (error, form) => {
        const messages = Object.values(error.errors || {}).flat();

        for (const [name, fieldMessages] of Object.entries(error.errors || {})) {
            const field = fieldFor(form, name);

            if (!(field instanceof HTMLElement)) {
                continue;
            }

            field.classList.add('is-invalid');
            const message = document.createElement('span');
            message.className = 'facility-field-error';
            message.dataset.facilityAjaxError = '';
            message.textContent = fieldMessages[0];
            const select2 = field.nextElementSibling?.classList.contains('select2') ? field.nextElementSibling : null;
            (select2 || field).insertAdjacentElement('afterend', message);
        }

        if (!messages.length) {
            const alert = document.createElement('div');
            alert.className = 'facility-alert facility-alert-error';
            alert.dataset.facilityAjaxError = '';
            alert.setAttribute('role', 'alert');
            alert.innerHTML = '<span class="material-symbols-outlined">error</span><span></span>';
            alert.lastElementChild.textContent = error.message;
            form.prepend(alert);
        }

        const text = messages.length ? messages.join('\n') : error.message;
        window.TheraAlerts?.error(text).catch(() => {});
        form.querySelector('.is-invalid, [data-facility-ajax-error]')?.scrollIntoView({ block: 'nearest' });
    };

    const destroySelect2 = root => {
        if (!window.jQuery?.fn.select2 || !root) {
            return;
        }

        window.jQuery(root).find('.select2-hidden-accessible').each(function () {
            window.jQuery(this).select2('destroy');
        });
    };

    const render = async (url, { push = false } = {}) => {
        const targetUrl = new URL(url, window.location.href);
        const response = await fetch(targetUrl, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            await readError(response);
        }

        const documentFragment = new DOMParser().parseFromString(await response.text(), 'text/html');
        const currentMain = document.querySelector('main.facility-main');
        const nextMain = documentFragment.querySelector('main.facility-main');

        if (!currentMain || !nextMain) {
            throw new Error('تعذر تحديث محتوى الصفحة. حاول مجددًا.');
        }

        destroySelect2(currentMain);
        document.querySelectorAll('.facility-onboarding-modal').forEach(modal => {
            destroySelect2(modal);
            modal.remove();
        });
        currentMain.replaceWith(nextMain);
        documentFragment.querySelectorAll('.facility-onboarding-modal').forEach(modal => document.body.append(modal));
        document.body.classList.remove('facility-menu-open');
        document.title = documentFragment.title;

        if (push) {
            window.history.pushState(null, '', targetUrl);
        }

        window.TheraSelect2?.refresh(document);
        window.FacilityOnboardingServices?.refresh();
        window.FacilityDoctorSchedule?.refresh();
        window.FacilityDoctorStaff?.refresh();
        window.FacilityAppointments?.refresh();
        window.FacilityReception?.refresh();
    };

    const lock = (form, submitter) => {
        busy = true;
        form.setAttribute('aria-busy', 'true');
        const controls = Array.from(form.elements).filter(control => !control.disabled);
        controls.forEach(control => {
            control.disabled = true;
        });
        const originalContent = submitter?.innerHTML;

        if (submitter) {
            submitter.textContent = 'جارٍ الحفظ…';
        }

        return () => {
            busy = false;
            form.removeAttribute('aria-busy');
            controls.forEach(control => {
                control.disabled = false;
            });

            if (submitter && submitter.isConnected) {
                submitter.innerHTML = originalContent;
            }
        };
    };

    const navigate = async (url, options = {}) => {
        if (busy) {
            return;
        }

        busy = true;

        try {
            await render(url, options);
        } catch (error) {
            window.TheraAlerts?.error(error.message).catch(() => {});
        } finally {
            busy = false;
        }
    };

    window.FacilityAjax = {
        navigate,
        refresh: url => navigate(url || window.location.href),
    };

    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-facility-ajax-link]');

        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        const url = new URL(link.href, window.location.href);

        if (url.origin !== window.location.origin) {
            return;
        }

        event.preventDefault();
        navigate(url, { push: true });
    });

    document.addEventListener('submit', async event => {
        const form = event.target;

        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || !form.matches('[data-facility-ajax]')) {
            return;
        }

        event.preventDefault();

        if (busy) {
            return;
        }

        const intendedMethod = form.querySelector('input[name="_method"]')?.value || form.method;

        if (intendedMethod.toUpperCase() === 'DELETE' && !await confirmsDeletion(form)) {
            return;
        }

        clearErrors(form);
        const formData = new FormData(form);

        if (event.submitter?.name) {
            formData.set(event.submitter.name, event.submitter.value);
        }

        const unlock = lock(form, event.submitter);
        let saved = false;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                await readError(response);
            }

            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('تعذر تأكيد نتيجة الحفظ. تحقق من الجلسة قبل المحاولة مجددًا.');
            }

            const result = await response.json();
            saved = true;

            if (result.navigate && result.url) {
                await render(result.url, { push: true });
            } else if (result.refresh) {
                await render(result.url || window.location.href);
            }

            window.TheraAlerts?.success(result.message || 'تم حفظ التغييرات.').catch(() => {});
        } catch (error) {
            if (saved) {
                window.TheraAlerts?.error('تم الحفظ، لكن تعذر تحديث العرض. لا تعِد إرسال العملية قبل التحقق من البيانات.').catch(() => {});
            } else {
                showError(error, form);
            }
        } finally {
            unlock();
        }
    });

    window.addEventListener('popstate', () => {
        if (window.location.pathname.startsWith('/medical-center/onboarding/')) {
            navigate(window.location.href);
        }
    });
})();
