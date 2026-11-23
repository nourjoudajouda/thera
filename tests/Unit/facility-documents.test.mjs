import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-documents.js', import.meta.url), 'utf8');

function page({ alreadyHandled = false, ctrlKey = false, helperAvailable = true } = {}) {
    const listeners = new Map();
    const navigations = [];
    const event = {
        button: 0, ctrlKey, metaKey: false, shiftKey: false, altKey: false,
        defaultPrevented: alreadyHandled,
        target: { closest: selector => selector === '[data-facility-documents-pagination] a' ? { href: 'http://localhost/medical-center/documents?type=prescription&page=2' } : null },
        preventDefault() { this.defaultPrevented = true; },
    };
    vm.runInNewContext(source, {
        document: { addEventListener: (name, callback) => listeners.set(name, callback) },
        window: helperAvailable ? { FacilityAjax: { navigate: (url, options) => navigations.push({ url, push: options.push }) } } : {},
    });
    listeners.get('click')(event);
    return { event, navigations };
}

test('document pagination keeps filters and records one navigation', () => {
    const { event, navigations } = page();
    assert.equal(event.defaultPrevented, true);
    assert.deepEqual(navigations, [{ url: 'http://localhost/medical-center/documents?type=prescription&page=2', push: true }]);
});

test('the document handler does not repeat navigation already handled by the shared navigator', () => {
    assert.deepEqual(page({ alreadyHandled: true }).navigations, []);
});

test('modified pagination clicks preserve opening a separate tab', () => {
    const { event, navigations } = page({ ctrlKey: true });
    assert.equal(event.defaultPrevented, false);
    assert.deepEqual(navigations, []);
});

test('document links retain native navigation when the AJAX helper is unavailable', () => {
    assert.equal(page({ helperAvailable: false }).event.defaultPrevented, false);
});
