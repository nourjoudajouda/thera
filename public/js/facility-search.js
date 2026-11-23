(() => {
    'use strict';

    const form = document.getElementById('facility-global-search');
    const input = document.getElementById('facility-search-input');
    const results = document.getElementById('facility-search-results');
    const toggle = document.getElementById('facility-search-toggle');
    if (!form || !input || !results) {
        return;
    }
    let timer, controller, request = 0, selected = -1;
    let links = [];
    const close = () => {
        results.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        selected = -1;
    };
    const dismiss = () => {
        window.clearTimeout(timer);
        ++request;
        controller?.abort();
        close();
        form.classList.remove('is-mobile-open');
        toggle?.setAttribute('aria-expanded', 'false');
    };
    const focusSearch = () => {
        form.classList.add('is-mobile-open');
        toggle?.setAttribute('aria-expanded', 'true');
        input.focus();
        input.select();
    };
    toggle?.addEventListener('click', () => {
        if (form.classList.contains('is-mobile-open')) {
            dismiss();
        } else {
            focusSearch();
        }
    });
    const message = text => {
        links = [];
        selected = -1;
        const note = document.createElement('p');
        note.setAttribute('role', 'status');
        note.textContent = text;
        results.replaceChildren(note);
        results.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    };
    const search = async () => {
        const query = input.value.trim();
        const current = ++request;
        controller?.abort();
        if (query.length < 2) {
            close();
            return;
        }
        controller = new AbortController();
        message(form.dataset.loading);
        results.setAttribute('aria-busy', 'true');
        const url = new URL(form.dataset.searchUrl, window.location.href);
        url.searchParams.set('q', query);
        try {
            const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok || response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
                throw new Error(form.dataset.error);
            }
            const data = await response.json();
            if (current !== request) {
                return;
            }
            results.replaceChildren();
            links = [];
            for (const item of data.items) {
                const target = new URL(item.url, window.location.href);
                if (target.origin !== window.location.origin) {
                    continue;
                }
                const link = document.createElement('a');
                link.href = target.href;
                link.id = `facility-search-option-${links.length}`;
                link.setAttribute('role', 'option');
                link.setAttribute('aria-selected', 'false');
                link.tabIndex = -1;
                const icon = document.createElement('span');
                icon.className = 'material-symbols-outlined';
                icon.setAttribute('aria-hidden', 'true');
                icon.textContent = item.kind === 'patient' ? 'person' : 'calendar_month';
                const copy = document.createElement('span');
                for (const [tag, text] of [['small', item.label], ['strong', item.title], ['small', item.subtitle]]) {
                    const node = document.createElement(tag);
                    node.textContent = text;
                    copy.append(node);
                }
                link.append(icon, copy);
                results.append(link);
                links.push(link);
            }
            if (!links.length) {
                message(form.dataset.empty);
            }
        } catch (error) {
            if (current === request && error.name !== 'AbortError') {
                message(form.dataset.error);
            }
        } finally {
            if (current === request) {
                results.removeAttribute('aria-busy');
            }
        }
    };
    input.addEventListener('input', () => {
        window.clearTimeout(timer);
        ++request;
        controller?.abort();
        close();
        timer = window.setTimeout(search, 300);
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            dismiss();
            toggle?.focus();
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && !results.hidden && links.length) {
            event.preventDefault();
            selected = event.key === 'ArrowDown' ? (selected + 1) % links.length : (selected <= 0 ? links.length - 1 : selected - 1);
            links.forEach((link, index) => link.setAttribute('aria-selected', String(index === selected)));
            input.setAttribute('aria-activedescendant', links[selected].id);
            links[selected].scrollIntoView({ block: 'nearest' });
        } else if (event.key === 'Enter' && !results.hidden && links.length) {
            event.preventDefault();
            window.location.assign(links[Math.max(0, selected)].href);
        }
    });
    document.addEventListener('click', event => {
        if (!form.contains(event.target) && !toggle?.contains(event.target)) {
            dismiss();
        }
    });
    document.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            focusSearch();
        }
    });
})();
