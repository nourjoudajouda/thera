(() => {
    'use strict';

    const updatePeriod = () => {
        const from = document.getElementById('report-from');
        const to = document.getElementById('report-to');
        const period = document.querySelector('[data-report-period]');
        const hint = document.querySelector('[data-report-period-hint]');

        if (!from || !to || !period) {
            return;
        }

        period.textContent = `${from.value || '—'} — ${to.value || '—'}`;
        if (hint) {
            hint.hidden = from.value === from.defaultValue && to.value === to.defaultValue;
        }
    };

    ['input', 'change'].forEach(event => {
        document.addEventListener(event, ({ target }) => {
            if (target.id === 'report-from' || target.id === 'report-to') {
                updatePeriod();
            }
        });
    });
    window.addEventListener('pageshow', updatePeriod);
    updatePeriod();
})();
