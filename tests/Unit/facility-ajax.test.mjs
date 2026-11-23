import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-ajax.js', import.meta.url), 'utf8');

test('a field named action does not shadow the form endpoint', async () => {
    const listeners = new Map();
    const requests = [];

    class FakeHTMLElement {}

    class FakeForm extends FakeHTMLElement {
        constructor() {
            super();
            this.dataset = {};
            this.elements = [];
        }

        get action() {
            return { toString: () => '/shadowed-by-input' };
        }

        getAttribute(name) {
            return {
                action: '/medical-center/appointments/178/status',
                method: 'POST',
            }[name] ?? null;
        }

        hasAttribute(name) {
            return name === 'data-facility-ajax';
        }

        matches(selector) {
            return selector === '[data-facility-ajax]';
        }

        querySelector(selector) {
            if (selector === 'input[name="_method"]') {
                return { value: 'PATCH' };
            }

            return null;
        }

        querySelectorAll() {
            return [];
        }

        setAttribute() {}

        removeAttribute() {}
    }

    class FakeFormData {
        set() {}
    }

    const document = {
        addEventListener(name, listener) {
            listeners.set(name, listener);
        },
        querySelectorAll() {
            return [];
        },
    };
    const window = {
        addEventListener() {},
        history: { pushState() {} },
        location: {
            href: 'http://localhost:8000/medical-center/appointments',
            origin: 'http://localhost:8000',
            pathname: '/medical-center/appointments',
        },
        TheraAlerts: {
            success: () => Promise.resolve(),
        },
    };

    vm.runInNewContext(source, {
        document,
        window,
        URL,
        FormData: FakeFormData,
        HTMLFormElement: FakeForm,
        HTMLElement: FakeHTMLElement,
        fetch: async url => {
            requests.push(String(url));

            return {
                ok: true,
                headers: { get: () => 'application/json' },
                json: async () => ({ message: 'تم الحفظ.' }),
            };
        },
    });

    const form = new FakeForm();
    await listeners.get('submit')({
        button: 0,
        ctrlKey: false,
        defaultPrevented: false,
        metaKey: false,
        preventDefault() {},
        shiftKey: false,
        submitter: null,
        target: form,
    });

    assert.deepEqual(requests, ['http://localhost:8000/medical-center/appointments/178/status']);
});
