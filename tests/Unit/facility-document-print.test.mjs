import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-document-print.js', import.meta.url), 'utf8');
const english = JSON.parse(await readFile(new URL('../../lang/en.json', import.meta.url), 'utf8'));

function page({ locale = 'ar', response = { ok: true, headers: { get: () => 'application/json' } }, images = [], pending } = {}) {
    let click;
    const calls = [], errors = [], sequence = [];
    const button = {
        disabled: false, dataset: { url: '/medical-center/documents/visits/9/print' },
        addEventListener: (event, callback) => { click = callback; },
        setAttribute() {}, removeAttribute() {},
    };
    vm.runInNewContext(source, {
        document: {
            getElementById: () => button,
            querySelector: () => ({ content: 'csrf-token' }),
            fonts: { ready: Promise.resolve() }, images,
        },
        window: {
            print: () => sequence.push('print'),
            facilityText: text => locale === 'en' ? english[text] ?? text : text,
            TheraAlerts: { error: message => errors.push(message) },
        },
        fetch: async (url, options) => {
            calls.push({ url, options });
            sequence.push('audit');
            return pending ?? response;
        },
    });

    return { click: () => click(), button, calls, errors, sequence };
}

test('center printing records an authenticated audit before opening the print dialog', async () => {
    const state = page();
    await state.click();
    assert.deepEqual(state.sequence, ['audit', 'print']);
    assert.equal(state.calls[0].url, '/medical-center/documents/visits/9/print');
    assert.equal(state.calls[0].options.method, 'POST');
    assert.equal(state.calls[0].options.credentials, 'same-origin');
    assert.equal(state.calls[0].options.headers['X-CSRF-TOKEN'], 'csrf-token');
    assert.equal(state.button.disabled, false);
    assert.deepEqual(state.errors, []);
});

for (const locale of ['ar', 'en']) {
    for (const failure of ['permission', 'login']) {
        test(`${locale}: ${failure} failure stops printing and shows the localized error`, async () => {
            const state = page({ locale, response: { ok: failure === 'login', headers: { get: () => failure === 'login' ? 'text/html' : 'application/json' } } });
            await state.click();
            assert.deepEqual(state.sequence, ['audit']);
            assert.deepEqual(state.errors, [locale === 'en'
                ? 'Unable to record the print request. Check your session and permissions, then try again.'
                : 'تعذر تسجيل طلب الطباعة. تحقق من الجلسة والصلاحية ثم حاول مجددًا.']);
            assert.equal(state.button.disabled, false);
        });
    }
}

test('a missing logo or stamp prevents printing an incomplete document', async () => {
    const state = page({ locale: 'en', images: [{ complete: true, naturalWidth: 0 }] });
    await state.click();
    assert.deepEqual(state.sequence, ['audit']);
    assert.equal(state.errors.length, 1);
    assert.equal(state.button.disabled, false);
});

test('repeated clicks while the audit request is pending submit only once', async () => {
    let resolve;
    const state = page({ pending: new Promise(callback => { resolve = callback; }) });
    const printing = state.click();
    await state.click();
    assert.equal(state.calls.length, 1);
    assert.equal(state.button.disabled, true);
    resolve({ ok: true, headers: { get: () => 'application/json' } });
    await printing;
    assert.deepEqual(state.sequence, ['audit', 'print']);
    assert.equal(state.button.disabled, false);
});
