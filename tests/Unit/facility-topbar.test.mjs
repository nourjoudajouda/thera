import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const themeSource = await readFile(new URL('../../public/js/facility-theme.js', import.meta.url), 'utf8');
const quickSource = await readFile(new URL('../../public/js/facility-quick-actions.js', import.meta.url), 'utf8');

function themePage({ userId = '7', stored = new Map(), blockedStorage = false } = {}) {
    const listeners = new Map(), windowListeners = new Map();
    const root = { dataset: {} };
    const icon = { textContent: '' };
    const toggle = {
        dataset: { darkLabel: 'Dark mode', lightLabel: 'Light mode' }, attributes: {},
        setAttribute(name, value) { this.attributes[name] = value; },
        querySelector: () => icon,
    };
    vm.runInNewContext(themeSource, {
        document: {
            documentElement: root,
            currentScript: { dataset: { facilityUserId: userId } },
            getElementById: () => toggle,
            addEventListener: (event, callback) => listeners.set(event, callback),
        },
        window: { addEventListener: (event, callback) => windowListeners.set(event, callback) },
        localStorage: {
            getItem(key) { if (blockedStorage) { throw new Error('blocked'); } return stored.get(key); },
            setItem(key, value) { if (blockedStorage) { throw new Error('blocked'); } stored.set(key, value); },
        },
    });
    return {
        root, toggle, icon, stored,
        click: () => listeners.get('click')({ target: { closest: () => toggle } }),
        storage: event => windowListeners.get('storage')(event),
    };
}

test('theme toggles, updates its accessible label, and persists after reloading the same account', () => {
    const state = themePage();
    assert.equal(state.root.dataset.facilityTheme, 'light');
    state.click();
    assert.equal(state.root.dataset.facilityTheme, 'dark');
    assert.equal(state.toggle.attributes['aria-pressed'], 'true');
    assert.equal(state.toggle.attributes['aria-label'], 'Light mode');
    assert.equal(state.icon.textContent, 'dark_mode');
    assert.equal(themePage({ stored: state.stored }).root.dataset.facilityTheme, 'dark');
    assert.equal(themePage({ userId: '8', stored: state.stored }).root.dataset.facilityTheme, 'light');
    state.click();
    assert.equal(state.root.dataset.facilityTheme, 'light');
    assert.equal(state.toggle.attributes['aria-label'], 'Dark mode');
});

test('unavailable browser storage does not prevent switching the display theme', () => {
    const state = themePage({ blockedStorage: true });
    state.click();
    assert.equal(state.root.dataset.facilityTheme, 'dark');
    state.click();
    assert.equal(state.root.dataset.facilityTheme, 'light');
});

test('theme changes in other tabs synchronize only for the same account', () => {
    const state = themePage();
    state.storage({ key: 'thera_facility_theme_8', newValue: 'dark' });
    assert.equal(state.root.dataset.facilityTheme, 'light');
    state.storage({ key: 'thera_facility_theme_7', newValue: 'dark' });
    assert.equal(state.root.dataset.facilityTheme, 'dark');
});

function quickPage({ action = 'appointment', disabled = false } = {}) {
    const documentListeners = new Map(), buttonListeners = new Map(), tasks = [], replacedUrls = [];
    let opened = 0;
    const firstLink = { focus() { this.focused = true; } };
    const menu = { hidden: true, querySelector: () => firstLink };
    const toggle = {
        attributes: {},
        addEventListener: (event, callback) => buttonListeners.set(event, callback),
        setAttribute(name, value) { this.attributes[name] = value; },
        focus() { this.focused = true; },
    };
    const root = { contains: target => target.inside === true };
    const create = { disabled, click() { opened++; } };
    const ids = { 'facility-quick-add-toggle': toggle, 'facility-quick-add-menu': menu, 'facility-quick-add-root': root };
    vm.runInNewContext(quickSource, {
        document: {
            getElementById: id => ids[id],
            addEventListener: (event, callback) => documentListeners.set(event, callback),
            querySelector: selector => {
                assert.equal(typeof selector, 'string');
                return selector === '[data-appointment-create]' ? create : null;
            },
        },
        window: {
            location: { href: `http://localhost/medical-center/appointments?date=2026-11-22&quick_add=${action}` },
            history: { state: null, replaceState: (state, title, url) => replacedUrls.push(String(url)) },
            setTimeout: callback => tasks.push(callback),
        },
        URL,
    });
    return {
        toggle, menu, firstLink, replacedUrls, opened: () => opened,
        click: () => buttonListeners.get('click')(),
        outside: () => documentListeners.get('click')({ target: { inside: false } }),
        escape: () => documentListeners.get('keydown')({ key: 'Escape' }),
        arrowDown: () => buttonListeners.get('keydown')({ key: 'ArrowDown', preventDefault() {} }),
        ready() { documentListeners.get('DOMContentLoaded')(); tasks.forEach(callback => callback()); },
    };
}

test('quick add opens and closes, and supports ArrowDown and Escape with focus restoration', () => {
    const state = quickPage();
    state.click();
    assert.equal(state.menu.hidden, false);
    assert.equal(state.toggle.attributes['aria-expanded'], 'true');
    state.outside();
    assert.equal(state.menu.hidden, true);
    state.arrowDown();
    assert.equal(state.menu.hidden, false);
    assert.equal(state.firstLink.focused, true);
    state.escape();
    assert.equal(state.menu.hidden, true);
    assert.equal(state.toggle.focused, true);
});

test('a quick add destination opens its existing form after loading and preserves other filters', () => {
    const state = quickPage();
    assert.equal(state.opened(), 0);
    state.ready();
    assert.equal(state.opened(), 1);
    const url = new URL(state.replacedUrls[0]);
    assert.equal(url.searchParams.get('date'), '2026-11-22');
    assert.equal(url.searchParams.has('quick_add'), false);
});

test('disabled or unrecognized quick actions do not open any form', () => {
    for (const options of [{ disabled: true }, { action: 'unknown' }, { action: '__proto__' }, { action: 'constructor' }]) {
        const state = quickPage(options);
        state.ready();
        assert.equal(state.opened(), 0);
        assert.equal(state.replacedUrls.length, 0);
    }
});
