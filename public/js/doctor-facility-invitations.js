(() => {
    'use strict';

    const statusContent = {
        accepted: {
            label: 'تم القبول',
            result: 'تم إنشاء العضوية، ويمكن للمركز الآن استكمال الخدمات والدوام المرتبطين بها.',
        },
        rejected: {
            label: 'تم الرفض',
            result: 'رفضت هذه الدعوة، ولم تُنشأ عضوية للمركز.',
        },
    };

    const errorMessage = async response => {
        const payload = await response.json().catch(() => ({}));
        const errors = Object.values(payload.errors || {}).flat();

        return errors[0] || payload.message || 'تعذر معالجة الدعوة. أعد المحاولة.';
    };

    const updateCount = (status, amount) => {
        const node = document.querySelector(`[data-invitation-count="${status}"]`);

        if (node) {
            node.textContent = String(Math.max(0, Number(node.textContent) + amount));
        }
    };

    const updateRow = (form, status) => {
        const row = form.closest('[data-invitation-row]');
        const content = statusContent[status];

        if (!row || !content) {
            return;
        }

        row.classList.remove('is-pending');
        row.classList.add(`is-${status}`);
        row.dataset.status = status;
        row.querySelector('[data-invitation-status]').textContent = content.label;

        const actionsCell = row.querySelector('[data-invitation-actions-cell]');
        const result = document.createElement('span');
        result.className = 'doctor-invitation-result';
        result.dataset.invitationResult = '';
        result.textContent = status === 'accepted' ? 'تم إنشاء العضوية' : 'لم تُنشأ عضوية';
        actionsCell.replaceChildren(result);
        updateCount('pending', -1);
        updateCount(status, 1);
    };

    document.addEventListener('submit', async event => {
        const form = event.target.closest('[data-doctor-invitation-response]');

        if (!form) {
            return;
        }

        event.preventDefault();

        const confirmation = await window.TheraAlerts.confirm({
            title: form.dataset.confirmTitle,
            text: form.dataset.confirmText,
            confirmButtonText: form.dataset.response === 'accepted' ? 'نعم، قبول الدعوة' : 'نعم، رفض الدعوة',
            icon: form.dataset.response === 'accepted' ? 'question' : 'warning',
        });

        if (!confirmation.isConfirmed) {
            return;
        }

        const buttons = form.closest('[data-invitation-actions]')?.querySelectorAll('button') || [];
        buttons.forEach(button => { button.disabled = true; });

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok || response.redirected) {
                throw new Error(await errorMessage(response));
            }

            const payload = await response.json();
            updateRow(form, payload.status);
            window.refreshDoctorShell?.();
            await window.TheraAlerts.success(payload.message);
        } catch (error) {
            buttons.forEach(button => { button.disabled = false; });
            await window.TheraAlerts.error(error.message || 'تعذر معالجة الدعوة. أعد المحاولة.');
        }
    });
})();
