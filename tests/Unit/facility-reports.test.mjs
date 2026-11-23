import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-reports.js', import.meta.url), 'utf8');

function page() {
    const listeners = new Map();
    const windowListeners = new Map();
    const from = { id: 'report-from', value: '2026-11-01', defaultValue: '2026-11-01' };
    const to = { id: 'report-to', value: '2026-11-22', defaultValue: '2026-11-22' };
    const period = { textContent: '' };
    const hint = { hidden: true };
    vm.runInNewContext(source, {
        document: {
            getElementById: id => id === 'report-from' ? from : to,
            querySelector: selector => selector === '[data-report-period]' ? period : hint,
            addEventListener: (event, callback) => listeners.set(event, callback),
        },
        window: { addEventListener: (event, callback) => windowListeners.set(event, callback) },
    });

    return { from, to, period, hint, edit: (event, target) => listeners.get(event)({ target }), restore: () => windowListeners.get('pageshow')() };
}

test('selected period follows edits to both dates before applying filters', () => {
    const state = page();
    assert.equal(state.period.textContent, '2026-11-01 — 2026-11-22');
    assert.equal(state.hint.hidden, true);

    state.from.value = '2026-10-15';
    state.edit('input', state.from);
    assert.equal(state.period.textContent, '2026-10-15 — 2026-11-22');
    assert.equal(state.hint.hidden, false);

    state.to.value = '2026-12-03';
    state.edit('change', state.to);
    assert.equal(state.period.textContent, '2026-10-15 — 2026-12-03');
});

test('clearing a date shows a placeholder and restoring the applied range hides the pending hint', () => {
    const state = page();
    state.from.value = '';
    state.edit('input', state.from);
    assert.equal(state.period.textContent, '— — 2026-11-22');
    assert.equal(state.hint.hidden, false);

    state.from.value = state.from.defaultValue;
    state.edit('change', state.from);
    assert.equal(state.hint.hidden, true);
});

test('browser history restoration refreshes the selected period from restored inputs', () => {
    const state = page();
    state.to.value = '2026-11-30';
    state.restore();
    assert.equal(state.period.textContent, '2026-11-01 — 2026-11-30');
    assert.equal(state.hint.hidden, false);
});
