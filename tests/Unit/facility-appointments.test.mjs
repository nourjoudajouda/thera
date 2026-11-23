import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-appointments.js', import.meta.url), 'utf8');

function setupFilters() {
    const delegatedHandlers = new Map();
    const eventListeners = new Map();
    const navigations = [];
    const form = {
        action: 'http://localhost:8000/medical-center/appointments',
        values: [
            ['search', 'سلمى'],
            ['date', '2026-11-14'],
            ['doctor_facility_id', '7'],
            ['status', 'confirmed'],
            ['arrival', 'not_arrived'],
        ],
    };
    const select = {
        closest(selector) {
            return selector === '[data-facility-appointment-filters]' ? form : null;
        },
    };
    const document = {
        querySelector() {
            return null;
        },
        addEventListener(name, listener) {
            eventListeners.set(name, listener);
        },
    };
    const jquery = () => ({
        off() {
            return this;
        },
        on(event, selector, handler) {
            delegatedHandlers.set(event, handler);

            return this;
        },
        find() {
            return this;
        },
        trigger() {
            return this;
        },
    });
    jquery.fn = { select2() {} };
    class FormData {
        constructor(target) {
            this.values = target.values;
        }

        forEach(callback) {
            this.values.forEach(([key, value]) => callback(value, key));
        }
    }
    const window = {
        jQuery: jquery,
        addEventListener() {},
        location: { origin: 'http://localhost:8000' },
        FacilityAjax: {
            navigate(url, options) {
                navigations.push({ url: String(url), options });
            },
        },
    };

    vm.runInNewContext(source, {
        document,
        window,
        FormData,
        URL,
        String,
    });

    return { delegatedHandlers, form, navigations, select };
}

test('Select2 filter changes navigate with every active filter through Ajax', () => {
    const page = setupFilters();
    const handler = page.delegatedHandlers.get('change.facilityAppointmentFilters');

    handler.call(page.select);

    assert.equal(page.navigations.length, 1);
    assert.equal(page.navigations[0].url, 'http://localhost:8000/medical-center/appointments?search=%D8%B3%D9%84%D9%85%D9%89&date=2026-11-14&doctor_facility_id=7&status=confirmed&arrival=not_arrived');
    assert.equal(page.navigations[0].options.push, true);
});
