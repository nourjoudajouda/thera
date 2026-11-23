(() => {
    'use strict';

    const localize = (arabic, english) => document.documentElement?.lang === 'en' ? english : arabic;

    if (window.FacilityAjax) {
        return;
    }

    let busy = false;

    const readError = async response => {
        const isJson = response.headers.get('content-type')?.includes('application/json');
        const data = isJson ? await response.json() : {};
        const statusMessages = {
            401: localize('انتهت جلسة الدخول. سجّل دخولك مجددًا.', 'Your session expired. Sign in again.'),
            403: localize('لا تملك صلاحية تنفيذ هذا الإجراء.', 'You do not have permission to perform this action.'),
            404: localize('تعذر العثور على السجل المطلوب.', 'The requested record could not be found.'),
            419: localize('انتهت صلاحية الجلسة. حدّث الصفحة قبل المحاولة مجددًا.', 'Your session expired. Refresh the page before trying again.'),
        };
        const error = new Error(statusMessages[response.status] || data.message || localize('تعذر إكمال الطلب. تحقق من الاتصال وحاول مجددًا.', 'Unable to complete the request. Check your connection and try again.'));
        error.errors = data.errors || {};

        throw error;
    };

    const clearErrors = form => {
        form.querySelectorAll('[data-facility-ajax-error]').forEach(node => node.remove());
        form.querySelectorAll('.is-invalid').forEach(node => node.classList.remove('is-invalid'));
        form.querySelectorAll('[data-facility-ajax-error-state]').forEach(node => {
            node.removeAttribute('aria-invalid');
            node.removeAttribute('data-facility-ajax-error-state');

            if (node.dataset.facilityOriginalTitle !== undefined) {
                node.setAttribute('title', node.dataset.facilityOriginalTitle);
                delete node.dataset.facilityOriginalTitle;
            }
        });
    };

    const confirmsDeletion = async form => {
        const title = form.dataset.facilityConfirm || localize('تأكيد الحذف', 'Confirm deletion');
        const text = form.dataset.facilityConfirmText || localize('سيتم حذف هذا العنصر نهائيًا. هل تريد المتابعة؟', 'This item will be permanently deleted. Continue?');

        if (window.TheraAlerts?.confirm) {
            try {
                const result = await window.TheraAlerts.confirm({
                    title,
                    text,
                    confirmButtonText: form.dataset.facilityConfirmButton || localize('نعم، حذف', 'Yes, delete'),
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
        const compactAction = form.hasAttribute('data-facility-compact-action');

        if (!compactAction) {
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
        }

        if (!messages.length && !compactAction) {
            const alert = document.createElement('div');
            alert.className = 'facility-alert facility-alert-error';
            alert.dataset.facilityAjaxError = '';
            alert.setAttribute('role', 'alert');
            alert.innerHTML = '<span class="material-symbols-outlined">error</span><span></span>';
            alert.lastElementChild.textContent = error.message;
            form.prepend(alert);
        }

        if (compactAction) {
            const submit = form.querySelector('[type="submit"]');

            if (submit instanceof HTMLElement) {
                submit.dataset.facilityOriginalTitle = submit.getAttribute('title') || '';
                submit.dataset.facilityAjaxErrorState = '';
                submit.setAttribute('aria-invalid', 'true');
                submit.setAttribute('title', error.message);
            }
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
            throw new Error(localize('تعذر تحديث محتوى الصفحة. حاول مجددًا.', 'Unable to refresh the page content. Try again.'));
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
        window.FacilityDocuments?.refresh();
        window.FacilityNotificationsPage?.refresh();
        window.FacilityServices?.refresh();
        window.FacilitySchedules?.refresh();
        window.FacilityCollections?.refresh();
        window.FacilityPatients?.refresh();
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
            submitter.textContent = localize('جارٍ الحفظ…', 'Saving…');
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

        const intendedMethod = form.querySelector('input[name="_method"]')?.value || form.getAttribute('method') || 'GET';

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
            const actionUrl = new URL(form.getAttribute('action') || window.location.href, window.location.href);
            const response = await fetch(actionUrl, {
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
                throw new Error(localize('تعذر تأكيد نتيجة الحفظ. تحقق من الجلسة قبل المحاولة مجددًا.', 'Unable to confirm whether the changes were saved. Check your session before trying again.'));
            }

            const result = await response.json();
            saved = true;

            if (result.navigate && result.url) {
                await render(result.url, { push: true });
            } else if (result.refresh) {
                await render(result.url || window.location.href);
            }

            window.FacilityNotifications?.refresh();

            window.TheraAlerts?.success(result.message || localize('تم حفظ التغييرات.', 'Changes saved.')).catch(() => {});
        } catch (error) {
            if (saved) {
                window.TheraAlerts?.error(localize('تم الحفظ، لكن تعذر تحديث العرض. لا تعِد إرسال العملية قبل التحقق من البيانات.', 'Saved, but the view could not be refreshed. Check the data before submitting again.')).catch(() => {});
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
