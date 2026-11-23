(() => {
    'use strict';

    const t = (key, values = {}) => Object.entries(values).reduce(
        (text, [name, value]) => text.replaceAll(`:${name}`, String(value)),
        window.facilityDoctorDetailTranslations?.[key] || key,
    );

    const byId = id => document.getElementById(id);
    const clone = value => JSON.parse(JSON.stringify(value));
    const cleanPeriods = rows => Array.isArray(rows)
        ? rows.filter(row => row && typeof row === 'object')
            .map(row => ({
                weekday: Number(row.weekday),
                start: String(row.start || ''),
                end: String(row.end || ''),
                service_ids: Array.isArray(row.service_ids) ? row.service_ids.map(Number) : [],
                breaks: Array.isArray(row.breaks)
                    ? row.breaks.map(item => ({ start: String(item.start || ''), end: String(item.end || '') }))
                    : [],
            }))
        : [];
    const make = (tag, text, className = '') => {
        const node = document.createElement(tag);
        node.className = className;
        if (text !== undefined) {
            node.textContent = text;
        }

        return node;
    };

    let pageState = null;
    let periods = [];
    let specialPeriods = [];
    let editingPeriodIndex = null;
    let initialSignature = '';

    const openModal = modal => {
        if (!modal) {
            return;
        }

        modal.hidden = false;
        document.body.classList.add('facility-menu-open');
        window.TheraSelect2?.refresh(modal);
    };

    const closeModal = modal => {
        if (!modal) {
            return;
        }

        modal.hidden = true;
        document.body.classList.remove('facility-menu-open');
    };

    const serviceNames = ids => ids
        .map(id => pageState.services.find(service => service.id === Number(id))?.name || t('unavailable_service'))
        .join(t('separator'));

    const breaksText = breaks => breaks.length
        ? t('breaks_label', { breaks: breaks.map(item => `${item.start}–${item.end}`).join(t('separator')) })
        : t('no_breaks');

    const signature = () => JSON.stringify([
        periods,
        byId('facility-schedule-capacity')?.value,
        Boolean(byId('facility-schedule-active')?.checked),
    ]);

    const isDirty = () => initialSignature !== '' && signature() !== initialSignature;

    const syncPayload = () => {
        const input = byId('facility-schedule-periods-payload');
        if (input) {
            input.value = JSON.stringify(periods);
        }
    };

    const calculateSummary = () => {
        const minutes = time => {
            const [hour, minute] = time.split(':').map(Number);
            return (hour * 60) + minute;
        };
        const totalMinutes = periods.reduce((sum, period) => {
            const breakMinutes = period.breaks.reduce(
                (breakSum, item) => breakSum + minutes(item.end) - minutes(item.start),
                0,
            );

            return sum + minutes(period.end) - minutes(period.start) - breakMinutes;
        }, 0);

        if (byId('facility-schedule-days')) {
            byId('facility-schedule-days').textContent = new Set(periods.map(period => period.weekday)).size;
            byId('facility-schedule-hours').textContent = String(Math.round(totalMinutes / 6) / 10);
            byId('facility-schedule-breaks-count').textContent = periods.reduce((sum, period) => sum + period.breaks.length, 0);
        }
    };

    const actionButton = (icon, label, action, index, day) => {
        const button = make('button');
        button.type = 'button';
        button.dataset[action] = '';
        if (index !== undefined) {
            button.dataset.index = String(index);
        }
        if (day !== undefined) {
            button.dataset.day = String(day);
        }
        button.disabled = !pageState.canEdit;
        button.title = label;
        button.setAttribute('aria-label', label);
        button.append(make('span', icon, 'material-symbols-outlined'));

        return button;
    };

    const renderWeek = () => {
        const body = byId('facility-schedule-week-body');
        if (!body || !pageState) {
            return;
        }

        body.replaceChildren();
        pageState.days.forEach((dayLabel, dayNumber) => {
            const dayPeriods = periods
                .map((period, index) => ({ period, index }))
                .filter(item => item.period.weekday === dayNumber)
                .sort((first, second) => first.period.start.localeCompare(second.period.start));

            if (!dayPeriods.length) {
                const row = make('tr');
                const day = make('td');
                day.append(make('strong', dayLabel));
                row.append(day, make('td', t('day_off')), make('td', '—'), make('td', '—'), make('td', t('no_working_periods')));
                const actions = make('td');
                const actionBox = make('div', undefined, 'facility-doctor-actions');
                actionBox.append(actionButton('add', t('add_day', { day: dayLabel }), 'schedulePeriodCreate', undefined, dayNumber));
                actions.append(actionBox);
                row.append(actions);
                body.append(row);
                return;
            }

            dayPeriods.forEach(({ period, index }, periodPosition) => {
                const row = make('tr');
                const day = make('td');
                day.append(make('strong', periodPosition === 0 ? dayLabel : ''));
                const status = make('td');
                status.append(make('span', t('working'), 'facility-doctor-status is-active'));
                const start = make('td');
                start.append(make('strong', period.start));
                const end = make('td');
                end.append(make('strong', period.end));
                const details = make('td');
                details.append(
                    make('strong', serviceNames(period.service_ids)),
                    make('small', breaksText(period.breaks)),
                );
                const actions = make('td');
                const actionBox = make('div', undefined, 'facility-doctor-actions');
                actionBox.append(
                    actionButton('edit', t('edit_period'), 'schedulePeriodEdit', index),
                    actionButton('delete', t('delete_period'), 'schedulePeriodRemove', index),
                );
                if (periodPosition === dayPeriods.length - 1) {
                    actionBox.append(actionButton('add', t('add_another_day', { day: dayLabel }), 'schedulePeriodCreate', undefined, dayNumber));
                }
                actions.append(actionBox);
                row.append(day, status, start, end, details, actions);
                body.append(row);
            });
        });

        syncPayload();
        calculateSummary();
    };

    const addBreakRow = (container, item = { start: '', end: '' }) => {
        if (!container || container.children.length >= 10) {
            window.TheraAlerts?.info(t('a_period_can_have_no_more_than')).catch(() => {});
            return;
        }

        const row = make('div', undefined, 'facility-schedule-break-row');
        const start = document.createElement('input');
        start.type = 'time';
        start.value = item.start;
        start.dataset.breakStart = '';
        start.setAttribute('aria-label', t('break_start'));
        const end = document.createElement('input');
        end.type = 'time';
        end.value = item.end;
        end.dataset.breakEnd = '';
        end.setAttribute('aria-label', t('break_end'));
        const remove = make('button', undefined, 'is-danger');
        remove.type = 'button';
        remove.dataset.scheduleBreakRemove = '';
        remove.setAttribute('aria-label', t('delete_break'));
        remove.append(make('span', 'delete', 'material-symbols-outlined'));
        row.append(start, end, remove);
        container.append(row);
    };

    const readBreaks = container => Array.from(container?.querySelectorAll('.facility-schedule-break-row') || [])
        .map(row => ({
            start: row.querySelector('[data-break-start]').value,
            end: row.querySelector('[data-break-end]').value,
        }));

    const validatePeriod = period => {
        if (!period.start || !period.end || period.end <= period.start) {
            window.TheraAlerts?.error(t('choose_valid_start_and_end_times_within')).catch(() => {});
            return false;
        }
        if (!period.service_ids.length) {
            window.TheraAlerts?.error(t('choose_at_least_one_service_for_the')).catch(() => {});
            return false;
        }

        let lastEnd = period.start;
        for (const item of [...period.breaks].sort((first, second) => first.start.localeCompare(second.start))) {
            if (!item.start || !item.end || item.end <= item.start || item.start < lastEnd || item.end > period.end) {
                window.TheraAlerts?.error(t('breaks_must_be_within_the_working_period')).catch(() => {});
                return false;
            }
            lastEnd = item.end;
        }

        return true;
    };

    const openPeriod = (index = null, day = 0) => {
        editingPeriodIndex = index;
        const period = index === null
            ? { weekday: Number(day), start: '', end: '', service_ids: [], breaks: [] }
            : clone(periods[index]);
        byId('facility-schedule-period-title').textContent = index === null ? t('add_working_period') : t('edit_working_period');
        byId('facility-schedule-period-day').value = String(period.weekday);
        byId('facility-schedule-period-start').value = period.start;
        byId('facility-schedule-period-end').value = period.end;
        window.jQuery?.(byId('facility-schedule-period-day')).trigger('change.select2');
        window.jQuery?.(byId('facility-schedule-period-services')).val(period.service_ids.map(String)).trigger('change');
        const breaks = byId('facility-schedule-period-breaks');
        breaks.replaceChildren();
        period.breaks.forEach(item => addBreakRow(breaks, item));
        openModal(byId('facility-schedule-period-modal'));
    };

    const applyPeriod = () => {
        const period = {
            weekday: Number(byId('facility-schedule-period-day').value),
            start: byId('facility-schedule-period-start').value,
            end: byId('facility-schedule-period-end').value,
            service_ids: Array.from(byId('facility-schedule-period-services').selectedOptions).map(option => Number(option.value)),
            breaks: readBreaks(byId('facility-schedule-period-breaks')),
        };

        if (!validatePeriod(period)) {
            return;
        }

        const overlaps = periods.some((other, index) => index !== editingPeriodIndex
            && other.weekday === period.weekday
            && other.start < period.end
            && other.end > period.start);
        if (overlaps) {
            window.TheraAlerts?.error(t('two_periods_on_the_same_day_cannot')).catch(() => {});
            return;
        }

        if (editingPeriodIndex === null) {
            if (periods.length >= 28) {
                window.TheraAlerts?.info(t('a_week_can_have_no_more_than')).catch(() => {});
                return;
            }
            periods.push(period);
        } else {
            periods[editingPeriodIndex] = period;
        }

        renderWeek();
        closeModal(byId('facility-schedule-period-modal'));
    };

    const createServiceSelect = selectedIds => {
        const select = document.createElement('select');
        select.multiple = true;
        select.dataset.specialServices = '';
        select.dataset.placeholder = t('search_and_choose_services');
        pageState.services.forEach(service => {
            const option = document.createElement('option');
            option.value = String(service.id);
            option.textContent = t('service_option', { name: service.name, duration: service.duration, state: service.is_active ? '' : t('inactive') });
            option.selected = selectedIds.includes(service.id);
            select.append(option);
        });

        return select;
    };

    const renderSpecialPeriods = () => {
        const container = byId('facility-schedule-special-periods');
        if (!container) {
            return;
        }
        container.replaceChildren();
        specialPeriods.forEach((period, index) => {
            const card = make('section', undefined, 'facility-schedule-special-card');
            card.dataset.specialIndex = String(index);
            const header = make('div');
            header.append(make('strong', t('special_period', { number: index + 1 })));
            const remove = make('button', undefined, 'facility-schedule-icon-button is-danger');
            remove.type = 'button';
            remove.dataset.scheduleSpecialRemove = '';
            remove.dataset.index = String(index);
            remove.append(make('span', 'delete', 'material-symbols-outlined'));
            header.append(remove);
            const fields = make('div', undefined, 'facility-form-grid');
            const startBox = make('div');
            startBox.append(make('label', t('working_hours_start')));
            const start = document.createElement('input');
            start.type = 'time';
            start.value = period.start;
            start.dataset.specialStart = '';
            startBox.append(start);
            const endBox = make('div');
            endBox.append(make('label', t('working_hours_end')));
            const end = document.createElement('input');
            end.type = 'time';
            end.value = period.end;
            end.dataset.specialEnd = '';
            endBox.append(end);
            const servicesBox = make('div', undefined, 'facility-form-full');
            servicesBox.append(make('label', t('available_services')));
            servicesBox.append(createServiceSelect(period.service_ids));
            const breaksBox = make('div', undefined, 'facility-form-full facility-schedule-breaks-block');
            const breaksHeader = make('div');
            breaksHeader.append(make('label', t('breaks')));
            const addBreak = make('button', t('add_break'), 'facility-secondary-button');
            addBreak.type = 'button';
            addBreak.dataset.scheduleSpecialBreakAdd = '';
            breaksHeader.append(addBreak);
            const breakList = make('div');
            breakList.dataset.specialBreaks = '';
            period.breaks.forEach(item => addBreakRow(breakList, item));
            breaksBox.append(breaksHeader, breakList);
            fields.append(startBox, endBox, servicesBox, breaksBox);
            card.append(header, fields);
            container.append(card);
            window.TheraSelect2?.refresh(card);
        });
    };

    const readSpecialPeriods = () => Array.from(document.querySelectorAll('[data-special-index]')).map(card => ({
        weekday: 0,
        start: card.querySelector('[data-special-start]').value,
        end: card.querySelector('[data-special-end]').value,
        service_ids: Array.from(card.querySelector('[data-special-services]').selectedOptions).map(option => Number(option.value)),
        breaks: readBreaks(card.querySelector('[data-special-breaks]')),
    }));

    const toggleSpecialHours = () => {
        const isSpecial = byId('facility-schedule-exception-type')?.value === 'special_hours';
        const section = byId('facility-schedule-special-hours');
        if (!section) {
            return;
        }
        section.hidden = !isSpecial;
        if (isSpecial && specialPeriods.length === 0) {
            specialPeriods = [{ weekday: 0, start: '', end: '', service_ids: [], breaks: [] }];
            renderSpecialPeriods();
        }
    };

    const prepareException = button => {
        const form = byId('facility-schedule-exception-form');
        const method = byId('facility-schedule-exception-method');
        form.reset();
        specialPeriods = [];

        if (button?.matches('[data-schedule-exception-edit]')) {
            form.action = button.dataset.action;
            method.disabled = false;
            byId('facility-schedule-exception-title').textContent = t('edit_schedule_exception');
            byId('facility-schedule-exception-date').value = button.dataset.date;
            byId('facility-schedule-exception-type').value = button.dataset.type;
            byId('facility-schedule-exception-note').value = button.dataset.note || '';
            try {
                specialPeriods = cleanPeriods(JSON.parse(button.dataset.periods || '[]'));
            } catch {
                specialPeriods = [];
            }
        } else {
            form.action = form.dataset.storeAction;
            method.disabled = true;
            byId('facility-schedule-exception-title').textContent = t('add_exception');
            byId('facility-schedule-exception-type').value = 'leave';
        }

        window.jQuery?.(byId('facility-schedule-exception-type')).trigger('change.select2');
        renderSpecialPeriods();
        toggleSpecialHours();
        openModal(byId('facility-schedule-exception-modal'));
    };

    const initialize = () => {
        const stateNode = byId('facility-schedule-state');
        if (!stateNode) {
            pageState = null;
            return;
        }

        try {
            pageState = JSON.parse(stateNode.textContent);
        } catch {
            pageState = null;
            return;
        }

        periods = cleanPeriods(pageState.periods);
        specialPeriods = [];
        renderWeek();
        initialSignature = signature();
    };

    document.addEventListener('click', async event => {
        if (!pageState) {
            return;
        }

        const createPeriod = event.target.closest('[data-schedule-period-create]');
        if (createPeriod && !createPeriod.disabled) {
            openPeriod(null, Number(createPeriod.dataset.day || 0));
            return;
        }

        const editPeriod = event.target.closest('[data-schedule-period-edit]');
        if (editPeriod) {
            openPeriod(Number(editPeriod.dataset.index));
            return;
        }

        const removePeriod = event.target.closest('[data-schedule-period-remove]');
        if (removePeriod) {
            const result = await window.TheraAlerts.confirm({
                title: t('delete_working_period'),
                text: t('it_will_be_removed_from_the_current'),
                confirmButtonText: t('yes_delete'),
                icon: 'warning',
            });
            if (result.isConfirmed) {
                periods.splice(Number(removePeriod.dataset.index), 1);
                renderWeek();
            }
            return;
        }

        if (event.target.closest('[data-schedule-period-apply]')) {
            applyPeriod();
            return;
        }

        if (event.target.closest('[data-schedule-break-add]')) {
            addBreakRow(byId('facility-schedule-period-breaks'));
            return;
        }

        const removeBreak = event.target.closest('[data-schedule-break-remove]');
        if (removeBreak) {
            removeBreak.closest('.facility-schedule-break-row')?.remove();
            return;
        }

        const exceptionButton = event.target.closest('[data-schedule-exception-create], [data-schedule-exception-edit]');
        if (exceptionButton && !exceptionButton.disabled) {
            if (isDirty()) {
                window.TheraAlerts?.info(t('save_the_weekly_schedule_changes_before_editing')).catch(() => {});
                return;
            }
            prepareException(exceptionButton);
            return;
        }

        if (event.target.closest('[data-schedule-special-add]')) {
            specialPeriods = readSpecialPeriods();
            if (specialPeriods.length >= 4) {
                window.TheraAlerts?.info(t('a_day_can_have_no_more_than')).catch(() => {});
                return;
            }
            specialPeriods.push({ weekday: 0, start: '', end: '', service_ids: [], breaks: [] });
            renderSpecialPeriods();
            return;
        }

        const removeSpecial = event.target.closest('[data-schedule-special-remove]');
        if (removeSpecial) {
            specialPeriods = readSpecialPeriods();
            specialPeriods.splice(Number(removeSpecial.dataset.index), 1);
            renderSpecialPeriods();
            return;
        }

        const addSpecialBreak = event.target.closest('[data-schedule-special-break-add]');
        if (addSpecialBreak) {
            addBreakRow(addSpecialBreak.closest('.facility-schedule-breaks-block').querySelector('[data-special-breaks]'));
        }
    });

    document.addEventListener('change', event => {
        const resolution = event.target.closest('[data-schedule-resolution]');
        if (resolution) {
            const cancelling = resolution.elements.action.value === 'cancelled';
            resolution.querySelectorAll('[data-resolution-date], [data-resolution-time]').forEach(container => {
                container.hidden = cancelling;
                container.querySelectorAll('input, select').forEach(field => field.disabled = cancelling);
            });
            if (event.target.name === 'date' && !cancelling) {
                loadResolutionSlots(resolution);
            }
        }
        if (event.target.matches('#facility-schedule-exception-type')) {
            specialPeriods = readSpecialPeriods();
            toggleSpecialHours();
        }
    });

    const resolutionRequests = new WeakMap();
    const loadResolutionSlots = async form => {
        const request = {};
        resolutionRequests.set(form, request);
        const date = form.elements.date.value;
        const times = form.elements.time;
        const note = form.querySelector('[data-resolution-note]');
        times.replaceChildren(new Option('—', ''));
        if (!date) {
            return;
        }
        const url = new URL(form.dataset.availabilityUrl, window.location.origin);
        url.searchParams.set('doctor_service_id', form.dataset.service);
        url.searchParams.set('appointment', form.dataset.appointment);
        url.searchParams.set('date', date);
        times.disabled = true;
        try {
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error(document.documentElement.lang === 'en' ? 'Unable to load available times.' : 'تعذر تحميل الأوقات المتاحة.');
            }
            const data = await response.json();
            if (resolutionRequests.get(form) !== request || form.elements.date.value !== date) {
                return;
            }
            data.slots.forEach(time => times.append(new Option(time, time)));
            note.textContent = data.note;
        } catch (error) {
            if (resolutionRequests.get(form) === request) {
                note.textContent = error.message;
            }
        } finally {
            if (resolutionRequests.get(form) === request) {
                times.disabled = form.elements.action.value === 'cancelled';
            }
        }
    };

    document.addEventListener('submit', event => {
        if (event.target.matches('[data-schedule-resolution]') && isDirty()) {
            event.preventDefault();
            event.stopImmediatePropagation();
            window.TheraAlerts?.info(t('save_the_weekly_schedule_changes_before_editing')).catch(() => {});
            return;
        }
        if (!event.target.matches('#facility-schedule-exception-form')) {
            return;
        }

        if (byId('facility-schedule-exception-type').value === 'special_hours') {
            specialPeriods = readSpecialPeriods();
            if (!specialPeriods.length || specialPeriods.some(period => !validatePeriod(period))) {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }
            byId('facility-schedule-exception-periods-payload').value = JSON.stringify(specialPeriods);
        } else {
            byId('facility-schedule-exception-periods-payload').value = '[]';
        }
    }, true);

    window.FacilityDoctorSchedule = { refresh: initialize };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
})();
