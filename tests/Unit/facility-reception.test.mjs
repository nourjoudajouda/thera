import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-reception.js', import.meta.url), 'utf8');
const alertTemplate = await readFile(new URL('../../resources/views/alerts.blade.php', import.meta.url), 'utf8');

test('manual queue management offers valid operations and predefined reasons before submitting', () => {
    assert.match(source, /data-reception-queue-manage/);
    assert.match(source, /fq-queue-operation/);
    assert.match(source, /fq-queue-reason/);
    assert.match(source, /text\('reason_operational_priority'\)/);
    assert.match(source, /text\('reason_not_present'\)/);
    assert.match(source, /button\.dataset\.canMoveUp === 'true'/);
    assert.match(source, /form\.elements\.reason\.value = result\.value\.reason/);
    assert.doesNotMatch(source, /window\.prompt/);
    assert.doesNotMatch(alertTemplate, /\.thera-alert-popup select/);
    assert.match(alertTemplate, /\.thera-alert-popup > \.swal2-select/);
});

test('translated queue reasons are shown and the chosen reason is submitted', async () => {
    const listeners = new Map();
    const dialogs = [];
    let submissions = 0;
    const form = { elements: { operation: {}, reason: {} }, requestSubmit() { submissions++; } };
    const button = { dataset: { canMoveUp: 'true', canMoveDown: 'false', queueStatus: '', arrived: 'true', patient: 'Jordan' }, closest() { return form; } };
    const document = { addEventListener: (event, handler) => listeners.set(event, handler) };
    const window = {
        facilityReceptionTranslations: {
            move_up: 'Move patient up',
            reason_operational_priority: 'Approved operational priority',
            reason_doctor_priority: 'Doctor requested priority',
            reason_order_correction: 'Correct entry order',
        },
        Swal: { async fire(options) { dialogs.push(options); return { isConfirmed: true, value: { operation: 'move_up', reason: 'Approved operational priority' } }; } },
    };
    vm.runInNewContext(source, { window, document });

    listeners.get('click')({ target: { closest: selector => selector === '[data-reception-queue-manage]' ? button : null } });
    await new Promise(resolve => setImmediate(resolve));

    assert.match(dialogs[0].html, /Approved operational priority/);
    assert.match(dialogs[0].html, /value="move_up"/);
    assert.doesNotMatch(dialogs[0].html, /value="move_down"/);
    assert.equal(form.elements.operation.value, 'move_up');
    assert.equal(form.elements.reason.value, 'Approved operational priority');
    assert.equal(submissions, 1);
});

function setupFilters() {
    const delegatedHandlers = new Map();
    const navigations = [];
    const form = {
        action: 'http://localhost:8000/medical-center/reception',
        values: [['search', 'ليان'], ['date', '2026-11-12'], ['doctor_facility_id', '7'], ['state', 'ready']],
    };
    const select = { closest: selector => selector === '[data-facility-reception-filters]' ? form : null };
    const document = { addEventListener() {}, querySelector() { return null; } };
    const jquery = () => ({
        off() { return this; },
        on(event, selector, handler) { delegatedHandlers.set(event, handler); return this; },
    });
    class FormData {
        constructor(target) { this.values = target.values; }
        forEach(callback) { this.values.forEach(([key, value]) => callback(value, key)); }
    }
    const window = {
        jQuery: jquery,
        location: { origin: 'http://localhost:8000' },
        FacilityAjax: { navigate(url, options) { navigations.push({ url: String(url), options }); } },
        clearTimeout() {},
        setTimeout() {},
    };

    vm.runInNewContext(source, { document, window, FormData, URL, Object, String });

    return { delegatedHandlers, navigations, select };
}

test('Select2 reception filters navigate instantly through Ajax', () => {
    const page = setupFilters();
    const handler = page.delegatedHandlers.get('change.facilityReceptionFilters');

    handler.call(page.select);

    assert.equal(page.navigations.length, 1);
    assert.equal(page.navigations[0].url, 'http://localhost:8000/medical-center/reception?search=%D9%84%D9%8A%D8%A7%D9%86&date=2026-11-12&doctor_facility_id=7&state=ready');
    assert.equal(page.navigations[0].options.push, true);
});
