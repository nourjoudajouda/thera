import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-doctor-schedule.js', import.meta.url), 'utf8');

function page() {
    const listeners = new Map();
    const pending = [];
    const times = { disabled: false, options: [], replaceChildren(...items) { this.options = items; }, append(item) { this.options.push(item); } };
    const note = {};
    const date = { value: '2026-11-23' };
    const action = { value: 'rescheduled' };
    const containers = [date, times].map(field => ({ hidden: false, querySelectorAll: () => [field] }));
    const form = {
        elements: { date, time: times, action },
        dataset: { availabilityUrl: '/medical-center/appointments/availability', service: '12', appointment: '34' },
        querySelector: () => note,
        querySelectorAll: () => containers,
    };
    vm.runInNewContext(source, {
        document: { readyState: 'complete', documentElement: { lang: 'ar' }, getElementById: () => null, addEventListener: (name, callback) => listeners.set(name, callback) },
        window: { location: { origin: 'http://localhost' } },
        URL,
        Option: class { constructor(label, value) { this.label = label; this.value = value; } },
        fetch: url => new Promise(resolve => pending.push({ url, resolve })),
    });
    const change = name => listeners.get('change')({ target: { name, closest: () => form, matches: () => false } });

    return { change, pending, times, note, date, action, containers };
}

const flush = () => new Promise(resolve => setImmediate(resolve));
const response = slots => ({ ok: true, json: async () => ({ slots, note: 'Available' }) });

test('resolution loads available times for its own appointment and ignores older date responses', async () => {
    const state = page();
    state.change('date');
    assert.equal(state.pending[0].url.searchParams.get('appointment'), '34');
    assert.equal(state.pending[0].url.searchParams.get('doctor_service_id'), '12');
    state.date.value = '2026-11-24';
    state.change('date');
    state.pending[1].resolve(response(['11:00']));
    await flush();
    state.pending[0].resolve(response(['10:00']));
    await flush();

    assert.deepEqual(state.times.options.map(option => option.value), ['', '11:00']);
    assert.equal(state.times.disabled, false);
});

test('cancellation disables new-date fields and keeps them disabled when availability completes', async () => {
    const state = page();
    state.change('date');
    state.action.value = 'cancelled';
    state.change('action');
    assert.equal(state.date.disabled, true);
    assert.equal(state.containers.every(container => container.hidden), true);
    state.pending[0].resolve(response(['10:00']));
    await flush();
    assert.equal(state.times.disabled, true);
    state.action.value = 'rescheduled';
    state.change('action');
    assert.equal(state.date.disabled, false);
    assert.equal(state.times.disabled, false);
});
