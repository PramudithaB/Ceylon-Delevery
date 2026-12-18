/**
 * Shared interface behaviour for the Admin and Rider layouts:
 * toasts, the confirmation dialog (data-confirm), the page loading bar and the filter bar.
 */
const icons = { success: 'bi-check-lg', error: 'bi-exclamation-triangle-fill', info: 'bi-info-lg' };
const titles = { success: 'Done', error: 'Something went wrong', info: 'Note' };

function dismiss(el) {
    if (!el || el.classList.contains('leaving')) return;
    el.classList.add('leaving');
    el.addEventListener('animationend', () => el.remove(), { once: true });
}

function arm(el) {
    let timer;
    const wait = el.classList.contains('error') ? 12000 : 8000;
    const start = () => { timer = setTimeout(() => dismiss(el), wait); };
    el.addEventListener('mouseenter', () => clearTimeout(timer));
    el.addEventListener('mouseleave', start);
    el.querySelector('[data-toast-close]')?.addEventListener('click', () => dismiss(el));
    start();
}

/** Show a toast. type: success | error | info */
export function toast(type, message, title) {
    const stack = document.getElementById('toast-stack');
    if (!stack) return;
    const el = document.createElement('div');
    el.className = `ui-toast ${type}`;
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.innerHTML = `<span class="ui-toast-icon"><i class="bi ${icons[type] || icons.info}"></i></span>
        <div class="min-w-0"><div class="ui-toast-title"></div><div class="ui-toast-text"></div></div>
        <button type="button" class="btn-close" aria-label="Close" data-toast-close></button>`;
    el.querySelector('.ui-toast-title').textContent = title || titles[type] || titles.info;
    el.querySelector('.ui-toast-text').textContent = message;
    stack.appendChild(el);
    while (stack.children.length > 4) stack.firstElementChild.remove();
    arm(el);
}

/** Ask before doing something. Resolves true when confirmed. */
export function confirm(message, { title = 'Are you sure?', ok = 'Confirm', danger = false } = {}) {
    const el = document.getElementById('ui-confirm');
    if (!el || !window.bootstrap) return Promise.resolve(window.confirm(message));
    el.querySelector('#ui-confirm-title').textContent = title;
    el.querySelector('[data-confirm-text]').textContent = message;
    const button = el.querySelector('[data-confirm-ok]');
    button.textContent = ok;
    button.className = `btn ${danger ? 'btn-danger' : 'btn-ceylon'}`;
    const modal = window.bootstrap.Modal.getOrCreateInstance(el);

    return new Promise((resolve) => {
        let answer = false;
        const yes = () => { answer = true; modal.hide(); };
        button.addEventListener('click', yes, { once: true });
        el.addEventListener('hidden.bs.modal', () => { button.removeEventListener('click', yes); resolve(answer); }, { once: true });
        el.addEventListener('shown.bs.modal', () => button.focus(), { once: true });
        modal.show();
    });
}

function wireConfirm() {
    // <form data-confirm="Cancel this print?" data-confirm-ok="Cancel print" data-confirm-danger>
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        const submitter = e.submitter;
        confirm(form.dataset.confirm, { title: form.dataset.confirmTitle, ok: form.dataset.confirmOk, danger: 'confirmDanger' in form.dataset }).then((yes) => {
            if (!yes) return;
            form.dataset.confirmed = '1';
            form.requestSubmit(submitter && form.contains(submitter) ? submitter : undefined);
            delete form.dataset.confirmed;
        });
    }, true);
    // <a data-confirm="…"> and <button type="button" data-confirm="…">
    document.addEventListener('click', (e) => {
        const el = e.target.closest('a[data-confirm], button[type="button"][data-confirm]');
        if (!el || el.dataset.confirmed) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        confirm(el.dataset.confirm, { title: el.dataset.confirmTitle, ok: el.dataset.confirmOk, danger: 'confirmDanger' in el.dataset }).then((yes) => {
            if (!yes) return;
            el.dataset.confirmed = '1';
            el.click();
            delete el.dataset.confirmed;
        });
    }, true);
}

function wireLoadingBar() {
    const bar = document.getElementById('page-loading');
    if (!bar) return;
    const go = () => bar.classList.add('active');
    window.addEventListener('pageshow', () => bar.classList.remove('active'));
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (a.target || a.hasAttribute('download') || a.dataset.bsToggle || a.getAttribute('href').startsWith('#')) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || /\.(pdf|csv|xlsx)$/i.test(url.pathname) || url.pathname.includes('/export')) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
        go();
    });
    document.addEventListener('submit', (e) => {
        if (!e.defaultPrevented && !e.target.target && (e.target.method || 'get').toLowerCase() !== 'dialog') setTimeout(() => { if (!e.defaultPrevented) go(); });
    });
}

function wireFilterBars() {
    document.querySelectorAll('[data-filter-bar]').forEach((bar) => {
        const period = bar.querySelector('input[name="period"][type="hidden"]');
        // Typing a custom date switches the period to Custom.
        bar.querySelectorAll('input[type="date"]').forEach((input) => input.addEventListener('change', () => {
            if (period) period.value = 'custom';
        }));
        bar.querySelectorAll('[data-autosubmit]').forEach((field) => field.addEventListener('change', () => bar.requestSubmit()));
        const toggle = bar.querySelector('.filter-toggle');
        toggle?.addEventListener('click', () => {
            const open = bar.classList.toggle('open');
            toggle.setAttribute('aria-expanded', String(open));
        });
        // Empty fields stay out of the address.
        bar.addEventListener('submit', () => {
            bar.querySelectorAll('input, select').forEach((f) => { if (f.name && f.value === '' && !f.disabled) f.disabled = true; });
            setTimeout(() => bar.querySelectorAll(':disabled').forEach((f) => { f.disabled = false; }));
        });
    });
}

export function mountUi() {
    document.querySelectorAll('[data-toast]').forEach(arm);
    wireConfirm();
    wireLoadingBar();
    wireFilterBars();
    window.ui = { toast, confirm };
}
