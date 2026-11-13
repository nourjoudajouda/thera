import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-reception.js', import.meta.url), 'utf8');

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
