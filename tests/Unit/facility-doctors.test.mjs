import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-doctors.js', import.meta.url), 'utf8');

test('service editing translates the dynamic title and keeps submitted values intact', async () => {
    const script = await readFile(new URL('../../public/js/facility-doctor-membership.js', import.meta.url), 'utf8');
    const listeners = new Map();
    const ids = ['form', 'subtitle', 'price', 'currency', 'duration', 'instructions', 'active'];
    const nodes = Object.fromEntries(ids.map(id => [id, {}]));
    const suffixes = { form: 'form', subtitle: 'subtitle', price: 'price', currency: 'currency', duration: 'duration', instructions: 'instructions', active: 'active' };
    const byId = new Map(Object.entries(suffixes).map(([id, suffix]) => ['doctor-service-edit-' + suffix, nodes[id]]));
    const document = { getElementById: id => byId.get(id), addEventListener: (name, handler) => listeners.set(name, handler) };
    const window = { facilityDoctorDetailTranslations: { service_subtitle: 'Update the price and duration of :name at this center.' } };
    vm.runInNewContext(script, { window, document });
    const button = { dataset: { action: '/service/4', name: '<b>Consultation</b>', price: '25.000', currency: 'JOD', duration: '30', instructions: 'Bring reports', active: '1' } };

    listeners.get('click')({ target: { closest: () => button } });

    assert.equal(nodes.subtitle.textContent, 'Update the price and duration of <b>Consultation</b> at this center.');
    assert.equal(nodes.form.action, '/service/4');
    assert.equal(nodes.price.value, '25.000');
    assert.equal(nodes.duration.value, '30');
    assert.equal(nodes.instructions.value, 'Bring reports');
    assert.equal(nodes.active.checked, true);
});

function setupDoctorInvitation() {
    const delegatedHandlers = new Map();
    const eventListeners = new Map();
    const selectedOption = {
        value: '',
        dataset: {},
    };
    const doctorSelect = { selectedOptions: [selectedOption] };
    const name = { required: true, disabled: false };
    const email = { required: true, disabled: false };
    const manualFields = {
        hidden: false,
        attributes: {},
        setAttribute(key, value) {
            this.attributes[key] = value;
        },
    };
    const selectedDoctorNote = { hidden: true };
    const selectedDoctorName = { textContent: '' };
    const selectedDoctorEmail = { textContent: '' };
    const specialty = {
        value: '',
        querySelector(selector) {
            return selector === 'option[value="4"]' ? {} : null;
        },
    };
    const nodes = new Map([
        ['invitation-doctor-id', doctorSelect],
        ['invitation-doctor-name', name],
        ['invitation-doctor-email', email],
        ['invitation-specialty-id', specialty],
        ['invitation-manual-doctor-fields', manualFields],
        ['invitation-selected-doctor-note', selectedDoctorNote],
        ['invitation-selected-doctor-name', selectedDoctorName],
        ['invitation-selected-doctor-email', selectedDoctorEmail],
    ]);
    const document = {
        readyState: 'complete',
        getElementById(id) {
            return nodes.get(id) ?? null;
        },
        querySelectorAll() {
            return [];
        },
        addEventListener(name, listener) {
            eventListeners.set(name, listener);
        },
    };
    const jquery = () => ({
        off() {
            return this;
        },
        on(events, selector, handler) {
            for (const event of events.split(' ')) {
                delegatedHandlers.set(event.split('.')[0], handler);
            }

            return this;
        },
        trigger() {
            return this;
        },
    });

    vm.runInNewContext(source, {
        document,
        window: { jQuery: jquery },
        String,
    });

    return {
        delegatedHandlers,
        doctorSelect,
        email,
        manualFields,
        name,
        selectedDoctorEmail,
        selectedDoctorName,
        selectedDoctorNote,
        selectedOption,
        specialty,
    };
}

test('selecting a registered doctor hides and disables manual identity fields', () => {
    const page = setupDoctorInvitation();
    page.selectedOption.value = '12';
    page.selectedOption.dataset = {
        name: 'د. أحمد خليل',
        email: 'doctor@thera.test',
        specialty: '4',
    };

    page.delegatedHandlers.get('select2:select')({ currentTarget: page.doctorSelect });

    assert.equal(page.name.required, false);
    assert.equal(page.name.disabled, true);
    assert.equal(page.email.required, false);
    assert.equal(page.email.disabled, true);
    assert.equal(page.manualFields.hidden, true);
    assert.equal(page.selectedDoctorNote.hidden, false);
    assert.equal(page.selectedDoctorName.textContent, 'د. أحمد خليل');
    assert.equal(page.selectedDoctorEmail.textContent, 'doctor@thera.test');
    assert.equal(page.specialty.value, '4');
});

test('choosing an unregistered doctor restores the required identity fields', () => {
    const page = setupDoctorInvitation();
    page.selectedOption.value = '12';
    page.delegatedHandlers.get('change')({ currentTarget: page.doctorSelect });
    page.selectedOption.value = '';

    page.delegatedHandlers.get('change')({ currentTarget: page.doctorSelect });

    assert.equal(page.name.required, true);
    assert.equal(page.name.disabled, false);
    assert.equal(page.email.required, true);
    assert.equal(page.email.disabled, false);
    assert.equal(page.manualFields.hidden, false);
    assert.equal(page.selectedDoctorNote.hidden, true);
});
