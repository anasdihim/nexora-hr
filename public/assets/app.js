let stopPage;
function mountPage() {
    stopPage?.();
    const lifetime = new AbortController();
    const {signal} = lifetime;
    stopPage = () => lifetime.abort();
    const themeButtons = document.querySelectorAll('[data-set-theme]');
    function updateThemeButtons() {
        for (const button of themeButtons) {
            button.setAttribute('aria-pressed', String(button.dataset.setTheme === window.nexoraTheme.get()));
        }
    }
    for (const button of themeButtons) {
        button.addEventListener('click', () => {
            window.nexoraTheme.set(button.dataset.setTheme);
            updateThemeButtons();
        });
    }
    updateThemeButtons();
    document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
        window.nexoraTheme.set(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
    });

    for (const form of document.querySelectorAll('form[data-busy]')) {
        form.addEventListener('submit', (event) => {
            if (form.dataset.submitting) {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');
            event.submitter?.classList.add('loading');
        });
    }
    window.addEventListener('pageshow', () => {
        for (const form of document.querySelectorAll('form[data-submitting]')) {
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
            form.querySelector('.loading')?.classList.remove('loading');
        }
    }, {signal});

    for (const button of document.querySelectorAll('[data-calendar-day]')) {
        button.addEventListener('click', () => {
            const target = button.closest('.calendar').querySelector('.calendar-detail');
            target.textContent = button.dataset.calendarDay;
        });
    }

    const leave = document.querySelector('[data-leave-form]');
    if (leave) {
        let pendingPreview;
        signal.addEventListener('abort', () => pendingPreview?.abort(), {once:true});
        let sequence = 0;
        const type = leave.elements.namedItem('type');
        const hint = leave.querySelector('[data-duration] span');
        function syncType() {
            const selected = type.selectedOptions[0];
            const unit = selected?.dataset.unit;
            const hours = leave.querySelector('[data-hour-fields]');
            const periods = leave.querySelector('[data-period-fields]');
            hours.hidden = unit !== 'hour';
            periods.hidden = unit !== 'half_day';
            for (const input of hours.querySelectorAll('input')) {
                input.required = unit === 'hour';
            }
            const proof = leave.querySelector('[data-proof-field]');
            proof.hidden = selected?.dataset.proof !== '1';
            proof.querySelector('input').required = !proof.hidden;
        }
        async function previewDuration() {
            const current = ++sequence;
            pendingPreview?.abort();
            if (!type.value || !leave.elements.namedItem('from').value || !leave.elements.namedItem('to').value
                || [...leave.querySelectorAll('[data-hour-fields] input')].some((input) => input.required && !input.value)) {
                hint.textContent = 'La durée est calculée par Odoo.';
                return;
            }
            pendingPreview = new AbortController();
            const body = new FormData(leave);
            body.delete('receipt');
            body.delete('reason');
            body.set('action', 'preview');
            hint.textContent = 'Calcul en cours…';
            try {
                const response = await fetch('index.php?page=preview', {
                    method: 'POST', body, signal: pendingPreview.signal,
                });
                const result = await response.json();
                if (current === sequence) {
                    hint.textContent = result.duration || result.error || 'Durée indisponible.';
                }
            } catch (error) {
                if (error.name !== 'AbortError' && current === sequence) {
                    hint.textContent = 'Le calcul de la durée est indisponible.';
                }
            }
        }
        syncType();
        leave.addEventListener('change', (event) => {
            if (event.target === type) syncType();
            if (['type', 'from', 'to', 'from_period', 'to_period', 'hour_from', 'hour_to'].includes(event.target.name)) {
                previewDuration();
            }
        });
        previewDuration();
    }

    const feed = document.querySelector('[data-notice-url]');
    const expense = document.querySelector('[data-expense-form]');
    if (expense) {
        const category = expense.elements.namedItem('category');
        const amount = expense.querySelector('[data-expense-amount]');
        const quantity = expense.querySelector('[data-expense-quantity]');
        function syncPrice() {
            const fixed = category.selectedOptions[0]?.dataset.fixed === '1';
            amount.hidden = fixed;
            amount.querySelector('input').required = !fixed;
            quantity.hidden = !fixed;
            quantity.querySelector('input').required = fixed;
        }
        category.addEventListener('change', syncPrice);
        syncPrice();
    }
    if (feed) {
        let lastNoticeCheck = Date.now();
        async function refreshNotices() {
            const now = Date.now();
            if (document.hidden || now - lastNoticeCheck < 12000) return;
            lastNoticeCheck = now;
            try {
                const response = await fetch(feed.dataset.noticeUrl, {headers: {Accept: 'application/json'}, signal});
                if (!response.ok) return;
                const {unread} = await response.json();
                if (signal.aborted || !Number.isInteger(unread)) return;
                const badge = document.querySelector('[data-notice-count]');
                const dot = document.querySelector('[data-notice-dot]');
                if (badge) {
                    badge.hidden = unread === 0;
                    badge.textContent = String(unread);
                    badge.setAttribute('aria-label', unread + ' notifications non lues');
                }
                if (dot) dot.hidden = unread === 0;
            } catch {
                // Keep the last confirmed count for transient network errors.
            }
        }
        const firstNotice = setTimeout(refreshNotices, 15000);
        const noticePoll = setInterval(refreshNotices, 90000);
        document.addEventListener('visibilitychange', refreshNotices, {signal});
        signal.addEventListener('abort', () => {
            clearTimeout(firstNotice);
            clearInterval(noticePoll);
        }, {once:true});
    }
}
mountPage();

// Keep native navigation for forms, exports, restricted pages and modified clicks.
const fastPages = {
    dashboard: 'Tableau de bord',
    leaves: 'Mes congés',
    expenses: 'Mes dépenses',
    allocations: 'Mes allocations',
};
let pendingNavigation;
let renderedRoute = location.pathname + location.search;
const snapshots = new Map();
const SNAPSHOT_MAX_AGE = 120000;
const snapshotClock = new Intl.DateTimeFormat('fr-FR', {timeStyle:'medium'});

function snapshotKey(url) {
    const page = url.searchParams.get('page');
    return !url.hash && [...url.searchParams].length === 1 && Object.hasOwn(fastPages, page)
        ? url.pathname + url.search : null;
}

function rememberSnapshot(url, root, page) {
    const key = snapshotKey(url);
    if (!key) return;
    const main = root.querySelector('#content');
    if (!main || root.querySelector('.connection.online') === null ||
        main.querySelector('.alert.error') || page !== url.searchParams.get('page')) {
        snapshots.delete(key);
        return;
    }
    const copy = main.cloneNode(true);
    copy.querySelectorAll('form, input, select, textarea, .alert, script, iframe, object, embed').forEach(node => node.remove());
    copy.querySelectorAll('a[href]').forEach(node => node.removeAttribute('href'));
    copy.querySelectorAll('button').forEach(node => { node.disabled = true; });
    const now = Date.now();
    for (const [path, saved] of snapshots) {
        if (now - saved.confirmedAt >= SNAPSHOT_MAX_AGE) snapshots.delete(path);
    }
    snapshots.set(key, {copy, confirmedAt:now});
}

function getSnapshot(url) {
    const key = snapshotKey(url);
    const saved = snapshots.get(key);
    snapshots.delete(key);
    return saved && Date.now() - saved.confirmedAt < SNAPSHOT_MAX_AGE ? saved : undefined;
}

function paintSnapshot(main, snapshot) {
    const notice = document.createElement('p');
    notice.className = 'route-snapshot-note';
    notice.setAttribute('role', 'status');
    notice.textContent = 'Dernières données confirmées à ' + snapshotClock.format(snapshot.confirmedAt)
        + ' · Actualisation Odoo en cours';
    main.replaceChildren(notice, ...snapshot.copy.childNodes);
    main.dataset.snapshot = '1';
}

function clearSnapshotView() {
    const main = document.querySelector('#content[data-snapshot]');
    if (!main) return;
    delete main.dataset.snapshot;
    main.replaceChildren();
}

document.addEventListener('click', async (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('.sakura-nav a.nav-link[href]');
    if (!link || link.target || link.hasAttribute('download')) return;
    const dest = new URL(link.href);
    const page = dest.searchParams.get('page');
    if (dest.origin !== location.origin || dest.pathname !== location.pathname || dest.hash ||
        !Object.hasOwn(fastPages, page) || dest.href === location.href) return;

    const main = document.querySelector('#content');
    const template = document.querySelector('#route-placeholder');
    if (!main || !template) return;
    event.preventDefault();
    pendingNavigation?.abort();
    const controller = new AbortController();
    pendingNavigation = controller;
    stopPage?.();

    const start = event.timeStamp;
    const metrics = document.documentElement.dataset;
    delete metrics.nexoraPreviewMs;
    delete metrics.nexoraFreshMs;
    const snapshot = getSnapshot(dest);
    if (snapshot) {
        paintSnapshot(main, snapshot);
    } else {
        const preview = template.content.cloneNode(true);
        preview.querySelector('h1').textContent = fastPages[page];
        preview.querySelector('[role=status]').textContent = 'Chargement des données Odoo…';
        delete main.dataset.snapshot;
        main.replaceChildren(preview);
    }
    main.setAttribute('aria-busy', 'true');
    window.scrollTo(0, 0);
    // The second animation frame follows a rendering opportunity for the first.
    if (snapshot) {
        requestAnimationFrame(() => requestAnimationFrame(() => {
            if (!controller.signal.aborted && main.isConnected && main.dataset.snapshot) {
                metrics.nexoraPreviewMs = String(Math.round(performance.now() - start));
            }
        }));
    }

    try {
        const response = await fetch(dest.href, {signal: controller.signal, cache: 'no-store'});
        if (controller.signal.aborted) return;
        if (!response.ok || response.redirected || !response.headers.get('Content-Type')?.includes('text/html')) {
            snapshots.clear();
            clearSnapshotView();
            location.assign(response.redirected && new URL(response.url).origin === location.origin ? response.url : dest.href);
            return;
        }
        const received = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (controller.signal.aborted) return;
        const shell = received.querySelector('.app-shell');
        if (!shell || received.body.dataset.page !== page) {
            snapshots.clear();
            clearSnapshotView();
            location.assign(dest.href);
            return;
        }

        // Replace with fresh server-rendered HTML, including the menu's live role and CSRF state.
        const fresh = document.importNode(shell, true);
        history.pushState(null, '', dest);
        renderedRoute = dest.pathname + dest.search;
        document.title = received.title;
        document.body.dataset.page = page;
        document.querySelector('.app-shell').replaceWith(fresh);
        mountPage();
        rememberSnapshot(dest, document, page);
        const title = fresh.querySelector('h1');
        title?.setAttribute('tabindex', '-1');
        title?.focus({preventScroll: true});
        pendingNavigation = undefined;
        requestAnimationFrame(() => requestAnimationFrame(() => {
            if (fresh.isConnected && !pendingNavigation) {
                metrics.nexoraFreshMs = String(Math.round(performance.now() - start));
            }
        }));
    } catch {
        if (!controller.signal.aborted) {
            snapshots.clear();
            clearSnapshotView();
            location.assign(dest.href);
        }
    }
});

window.addEventListener('popstate', () => {
    if (location.pathname + location.search === renderedRoute) return;
    pendingNavigation?.abort();
    location.reload();
});
window.addEventListener('pagehide', () => {
    snapshots.clear();
    clearSnapshotView();
    pendingNavigation?.abort();
});
window.addEventListener('pageshow', (event) => {
    if (event.persisted && pendingNavigation) location.reload();
});
const sessionEvents = typeof BroadcastChannel === 'function' ? new BroadcastChannel('nexora-auth-state') : null;
document.addEventListener('submit', (event) => {
    const action = event.submitter?.name === 'action' ? event.submitter.value :
        event.target.querySelector?.('input[name="action"]')?.value;
    if (action !== 'login' && action !== 'logout') return;
    snapshots.clear();
    clearSnapshotView();
    pendingNavigation?.abort();
    sessionEvents?.postMessage('changed');
}, true);
sessionEvents?.addEventListener('message', (event) => {
    if (event.data !== 'changed') return;
    snapshots.clear();
    if (!pendingNavigation) return;
    pendingNavigation.abort();
    clearSnapshotView();
    location.reload();
});
rememberSnapshot(new URL(location.href), document, document.body.dataset.page);
