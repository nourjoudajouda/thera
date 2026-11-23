import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-search.js', import.meta.url), 'utf8');

function page() {
    const documentEvents = new Map(), pending = [], timers = new Map(), navigations = [];
    let timerId = 0;
    const node = () => ({
        attributes: {}, events: new Map(), children: [], hidden: false, value: '', textContent: '',
        classes: new Set(),
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        addEventListener(event, callback) { this.events.set(event, callback); },
        append(...items) { this.children.push(...items); },
        replaceChildren(...items) { this.children = items; },
        focus() { this.focused = true; }, select() { this.selected = true; }, scrollIntoView() {},
        contains(target) { return target === this; },
        get classList() { return { add: name => this.classes.add(name), remove: name => this.classes.delete(name), contains: name => this.classes.has(name) }; },
    });
    const form = node(), input = node(), results = node(), toggle = node();
    form.dataset = { searchUrl: '/medical-center/shell/search', loading: 'Loading', empty: 'No results', error: 'Search failed' };
    const ids = { 'facility-global-search': form, 'facility-search-input': input, 'facility-search-results': results, 'facility-search-toggle': toggle };
    results.hidden = true;
    vm.runInNewContext(source, {
        document: { getElementById: id => ids[id], createElement: node, addEventListener: (event, callback) => documentEvents.set(event, callback) },
        window: {
            location: { href: 'http://localhost/medical-center', origin: 'http://localhost', assign: url => navigations.push(url) },
            setTimeout: callback => { timers.set(++timerId, callback); return timerId; }, clearTimeout: id => timers.delete(id),
        },
        URL, AbortController,
        fetch: (url, options) => new Promise(resolve => pending.push({ url, options, resolve })),
    });
    return {
        input, form, results, toggle, pending, navigations,
        type(value) { input.value = value; input.events.get('input')(); },
        runTimers() { const ready = [...timers.values()]; timers.clear(); ready.forEach(callback => callback()); },
        key(key) { input.events.get('keydown')({ key, preventDefault() {} }); },
        outside() { documentEvents.get('click')({ target: node() }); },
        shortcut() { documentEvents.get('keydown')({ ctrlKey: true, key: 'k', preventDefault() {} }); },
        respond(index, items, ok = true) { pending[index].resolve({ ok, headers: { get: () => 'application/json' }, json: async () => ({ items }) }); },
    };
}
const flush = () => new Promise(resolve => setImmediate(resolve));
const result = title => ({ kind: 'appointment', label: 'Appointment', title, subtitle: 'Doctor · 2026/11/22', url: 'http://localhost/medical-center/appointments?search=%231' });

test('search encodes the query, renders text safely, and supports keyboard selection', async () => {
    const state = page();
    state.type('ليان'); state.runTimers();
    assert.equal(state.pending[0].url.searchParams.get('q'), 'ليان');
    assert.equal(state.pending[0].options.credentials, 'same-origin');
    state.respond(0, [result('<script>unsafe()</script>'), { ...result('External'), url: 'https://example.com' }]);
    await flush();
    assert.equal(state.results.children.length, 1);
    assert.equal(state.results.children[0].children[1].children[1].textContent, '<script>unsafe()</script>');
    state.key('ArrowDown');
    assert.equal(state.input.attributes['aria-activedescendant'], 'facility-search-option-0');
    state.key('Enter');
    assert.equal(state.navigations[0], 'http://localhost/medical-center/appointments?search=%231');
});

test('a slower previous query cannot overwrite the newest results', async () => {
    const state = page();
    state.type('first'); state.runTimers();
    state.type('second'); state.runTimers();
    state.respond(1, [result('Newest')]); await flush();
    state.respond(0, [result('Old')]); await flush();
    assert.equal(state.results.children[0].children[1].children[1].textContent, 'Newest');
});

test('outside clicks and Escape cancel pending work and keep results closed', async () => {
    const state = page();
    state.type('Patient'); state.outside(); state.runTimers();
    assert.equal(state.pending.length, 0);
    state.type('Patient'); state.runTimers(); state.key('Escape');
    state.respond(0, [result('Late response')]); await flush();
    assert.equal(state.results.hidden, true);
    assert.equal(state.input.attributes['aria-expanded'], 'false');
});

test('empty matches, failed requests, short queries, and the mobile shortcut have distinct behavior', async () => {
    const state = page();
    state.type('x'); state.runTimers();
    assert.equal(state.pending.length, 0);
    state.type('Patient'); state.runTimers(); state.respond(0, []); await flush();
    assert.equal(state.results.children[0].textContent, 'No results');
    state.type('Other'); state.runTimers(); state.respond(1, [], false); await flush();
    assert.equal(state.results.children[0].textContent, 'Search failed');
    state.shortcut();
    assert.equal(state.form.classList.contains('is-mobile-open'), true);
    assert.equal(state.input.focused, true);
    state.toggle.events.get('click')();
    assert.equal(state.form.classList.contains('is-mobile-open'), false);
});
