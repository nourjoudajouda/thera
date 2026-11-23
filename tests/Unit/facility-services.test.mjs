import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-services.js', import.meta.url), 'utf8');

function setupDoctorServiceLinking() {
    const delegatedHandlers = new Map();
    const eventListeners = new Map();
    const selectedOption = {
        value: '',
        dataset: {},
    };
    const membership = { selectedOptions: [selectedOption] };
    const matchingService = {
        value: '9',
        disabled: false,
        dataset: { specialty: '62' },
    };
    const otherService = {
        value: '3',
        disabled: false,
        dataset: { specialty: '57' },
    };
    const catalog = {
        disabled: true,
        options: [
            { value: '', disabled: false, dataset: {} },
            matchingService,
            otherService,
        ],
        value: '',
    };
    const form = {
        action: '',
        dataset: { actionTemplate: '/medical-center/doctors/__MEMBERSHIP__/services' },
    };
    const active = { checked: false, disabled: false };
    const activationNote = { textContent: '' };
    const nodes = new Map([
        ['doctor-service-membership', membership],
        ['doctor-service-catalog', catalog],
        ['doctor-service-create-form', form],
        ['doctor-service-create-active', active],
        ['doctor-service-activation-note', activationNote],
    ]);
    const document = {
        getElementById(id) {
            return nodes.get(id) ?? null;
        },
        querySelector() {
            return null;
        },
        addEventListener(name, listener) {
            eventListeners.set(name, listener);
        },
    };
    const jquery = target => ({
        off() {
            return this;
        },
        on(events, selector, handler) {
            if (target === document) {
                for (const event of events.split(' ')) {
                    delegatedHandlers.set(event.split('.')[0], handler);
                }
            }

            return this;
        },
        trigger() {
            return this;
        },
    });

    vm.runInNewContext(source, {
        document,
        window: {
            jQuery: jquery,
            TheraSelect2: { refresh() {} },
        },
        URL,
        FormData,
        String,
    });
    eventListeners.get('DOMContentLoaded')();

    return {
        active,
        activationNote,
        catalog,
        delegatedHandlers,
        form,
        matchingService,
        otherService,
        selectedOption,
    };
}

test('selecting a doctor through Select2 enables matching catalog services', () => {
    const page = setupDoctorServiceLinking();
    page.selectedOption.value = '7';
    page.selectedOption.dataset = {
        specialty: '62',
        canActivate: '1',
    };

    page.delegatedHandlers.get('select2:select')();

    assert.equal(page.catalog.disabled, false);
    assert.equal(page.matchingService.disabled, false);
    assert.equal(page.otherService.disabled, true);
    assert.equal(page.form.action, '/medical-center/doctors/7/services');
    assert.equal(page.active.disabled, false);
});

test('clearing the doctor through Select2 disables the catalog selector', () => {
    const page = setupDoctorServiceLinking();

    page.delegatedHandlers.get('select2:clear')();

    assert.equal(page.catalog.disabled, true);
    assert.equal(page.form.action, '');
});
