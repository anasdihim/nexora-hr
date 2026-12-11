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
});

for (const button of document.querySelectorAll('[data-calendar-day]')) {
    button.addEventListener('click', () => {
        const target = button.closest('.calendar').querySelector('.calendar-detail');
        target.textContent = button.dataset.calendarDay;
    });
}

const leave = document.querySelector('[data-leave-form]');
if (leave) {
    let pendingPreview;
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
    async function refreshNotices() {
        if (document.hidden) return;
        try {
            const response = await fetch(feed.dataset.noticeUrl, {headers: {Accept: 'application/json'}});
            if (!response.ok) return;
            const {unread} = await response.json();
            if (!Number.isInteger(unread)) return;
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
    setTimeout(refreshNotices, 4000);
    setInterval(refreshNotices, 75000);
    document.addEventListener('visibilitychange', refreshNotices);
}


// Give immediate feedback on ordinary menu clicks; keep native navigation and live Odoo checks.
let routeStatus;
document.querySelector('.sakura-nav')?.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a.nav-link[href]');
    if (!link || link.target || link.hasAttribute('download') || link.href === location.href) return;
    routeStatus ??= document.createElement('div');
    routeStatus.className = 'route-status';
    routeStatus.setAttribute('role', 'status');
    const main = document.querySelector('.main');
    if (!main) return;
    main.prepend(routeStatus);
    routeStatus.textContent = link.querySelector('.nav-label')?.textContent.trim() + ' : chargement…';
});
window.addEventListener('pageshow', () => routeStatus?.remove());
