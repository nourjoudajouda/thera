(() => {
    'use strict';

    const root = document.documentElement;
    const markMaterialSymbolsReady = fonts => {
        if (!Array.isArray(fonts) || fonts.length > 0) {
            root.classList.add('material-symbols-ready');
        }
    };

    if (document.fonts?.load) {
        document.fonts.load('20px "Material Symbols Outlined"')
            .then(markMaterialSymbolsReady)
            .catch(() => {});
    } else {
        window.addEventListener('load', () => root.classList.add('material-symbols-ready'), { once: true });
    }

    const sidebar = document.getElementById('facility-sidebar');
    const toggle = document.getElementById('facility-sidebar-toggle');
    const close = document.getElementById('facility-sidebar-close');
    const backdrop = document.getElementById('facility-sidebar-backdrop');
    const sidebarPin = document.getElementById('facility-sidebar-pin');
    const desktopSidebar = window.matchMedia('(min-width: 901px)');
    let isSidebarCollapsed = localStorage.getItem('thera_facility_sidebar_pinned') === 'false';

    const setSidebarOpen = (isOpen) => {
        sidebar?.classList.toggle('is-open', isOpen);
        backdrop?.classList.toggle('is-visible', isOpen);
        toggle?.setAttribute('aria-expanded', String(isOpen));
        document.body.classList.toggle('facility-menu-open', isOpen);
    };

    toggle?.addEventListener('click', () => setSidebarOpen(true));
    close?.addEventListener('click', () => setSidebarOpen(false));
    backdrop?.addEventListener('click', () => setSidebarOpen(false));

    const updateSidebarLayout = () => {
        const shouldCollapse = isSidebarCollapsed && desktopSidebar.matches;

        document.body.classList.toggle('facility-sidebar-collapsed', shouldCollapse);
        sidebarPin?.setAttribute('aria-pressed', String(!shouldCollapse));
    };

    sidebarPin?.addEventListener('click', () => {
        isSidebarCollapsed = !isSidebarCollapsed;
        localStorage.setItem('thera_facility_sidebar_pinned', isSidebarCollapsed ? 'false' : 'true');
        updateSidebarLayout();
    });

    sidebar?.addEventListener('mouseenter', () => {
        if (isSidebarCollapsed && desktopSidebar.matches) {
            sidebar.classList.add('is-hovered');
        }
    });
    sidebar?.addEventListener('mouseleave', () => sidebar.classList.remove('is-hovered'));
    desktopSidebar.addEventListener('change', updateSidebarLayout);
    updateSidebarLayout();

    const accountMenuButton = document.getElementById('facility-account-menu-button');
    const accountMenu = document.getElementById('facility-account-menu');

    const setAccountMenuOpen = (isOpen) => {
        if (!accountMenu || !accountMenuButton) {
            return;
        }

        accountMenu.hidden = !isOpen;
        accountMenu.classList.toggle('is-open', isOpen);
        accountMenuButton.setAttribute('aria-expanded', String(isOpen));
    };

    accountMenuButton?.addEventListener('click', (event) => {
        event.stopPropagation();
        setAccountMenuOpen(accountMenuButton.getAttribute('aria-expanded') !== 'true');
    });

    accountMenu?.addEventListener('click', (event) => event.stopPropagation());
    document.addEventListener('click', () => setAccountMenuOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || accountMenuButton?.getAttribute('aria-expanded') !== 'true') {
            return;
        }

        setAccountMenuOpen(false);
        accountMenuButton.focus();
    });

    const notificationsToggle = document.getElementById('facility-notifications-toggle');
    const notificationsMenu = document.getElementById('facility-notifications-menu');
    const notificationsList = document.getElementById('facility-notifications-list');
    const notificationsDot = document.getElementById('facility-notifications-dot');

    const notificationText = (tag, text) => {
        const node = document.createElement(tag);
        node.textContent = text;

        return node;
    };

    const setNotificationsOpen = isOpen => {
        if (!notificationsMenu || !notificationsToggle) {
            return;
        }

        notificationsMenu.hidden = !isOpen;
        notificationsToggle.setAttribute('aria-expanded', String(isOpen));
    };

    const markNotificationsRead = async () => {
        if (!notificationsToggle?.dataset.readUrl) {
            return;
        }

        const response = await fetch(notificationsToggle.dataset.readUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': notificationsToggle.dataset.csrfToken,
            },
            body: '{}',
        });

        if (response.ok && notificationsDot) {
            notificationsDot.hidden = true;
        }
    };

    const loadNotifications = async ({ markRead = false } = {}) => {
        if (!notificationsToggle?.dataset.notificationsUrl || !notificationsList) {
            return;
        }

        try {
            const response = await fetch(notificationsToggle.dataset.notificationsUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });

            if (!response.ok || response.redirected) {
                throw new Error('تعذر تحميل الإشعارات.');
            }

            const data = await response.json();
            notificationsList.replaceChildren();

            if (!data.items.length) {
                notificationsList.append(notificationText('p', 'لا توجد تحديثات جديدة على دعوات الأطباء.'));
            }

            data.items.forEach(item => {
                const url = new URL(item.url, window.location.href);

                if (url.origin !== window.location.origin) {
                    return;
                }

                const link = document.createElement('a');
                link.href = url;
                link.className = `is-${item.tone}${item.read ? '' : ' is-unread'}`;
                const icon = notificationText('span', item.icon);
                icon.className = 'material-symbols-outlined';
                const copy = document.createElement('span');
                copy.append(notificationText('strong', item.label), notificationText('small', item.time));
                link.append(icon, copy);
                notificationsList.append(link);
            });

            if (notificationsDot) {
                notificationsDot.hidden = data.unread_total === 0;
            }

            if (markRead && data.unread_total > 0) {
                await markNotificationsRead();
            }
        } catch (error) {
            notificationsList.replaceChildren(notificationText('p', error.message));
        }
    };

    notificationsToggle?.addEventListener('click', async event => {
        event.stopPropagation();
        const shouldOpen = notificationsMenu?.hidden ?? false;
        setNotificationsOpen(shouldOpen);

        if (shouldOpen) {
            setAccountMenuOpen(false);
            await loadNotifications({ markRead: true });
        }
    });
    notificationsMenu?.addEventListener('click', event => event.stopPropagation());
    document.addEventListener('click', () => setNotificationsOpen(false));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            setNotificationsOpen(false);
        }
    });

    loadNotifications();
    window.setInterval(loadNotifications, 60000);

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-password-toggle]');

        if (!button) {
            return;
        }

        const input = document.getElementById(button.dataset.passwordToggle);

        if (!input) {
            return;
        }

        const shouldShow = input.type === 'password';
        input.type = shouldShow ? 'text' : 'password';
        button.setAttribute('aria-label', shouldShow ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');

        const icon = button.querySelector('.material-symbols-outlined');
        if (icon) {
            icon.textContent = shouldShow ? 'visibility_off' : 'visibility';
        }
    });
})();
