/**
 * Homepage parcel tracking: checks the ID, asks /track for the result (rendered on the
 * server, so it is the same as the no-JavaScript page) and shows it in place.
 */
const PATTERN = /^[A-Za-z0-9][A-Za-z0-9\-_/.#]{0,49}$/;

export function mountTracking(form) {
    const input = form.querySelector('#track-id');
    const button = form.querySelector('#track-submit');
    const feedback = form.querySelector('#track-feedback');
    const result = document.getElementById('track-result');
    let controller = null;

    const setError = (message) => {
        feedback.textContent = message || '';
        feedback.classList.toggle('is-error', Boolean(message));
        input.classList.toggle('is-invalid', Boolean(message));
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
    };

    const setBusy = (busy) => {
        button.disabled = busy;
        form.setAttribute('aria-busy', String(busy));
        button.querySelector('.track-submit-text').classList.toggle('d-none', busy);
        button.querySelector('.track-submit-busy').classList.toggle('d-none', !busy);
    };

    input.addEventListener('input', () => { if (input.classList.contains('is-invalid')) setError(''); });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = input.value.trim().replace(/\s+/g, ' ');
        input.value = id;

        if (!id) { setError('Enter your Order ID or Waybill ID.'); input.focus(); return; }
        if (!PATTERN.test(id)) { setError('That doesn\'t look like an Order ID or Waybill ID. Use letters, numbers and dashes only.'); input.focus(); return; }

        setError('');
        setBusy(true);
        controller?.abort();
        controller = new AbortController();

        try {
            const res = await fetch(`${form.action}?id=${encodeURIComponent(id)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            const data = await res.json().catch(() => ({}));

            if (data.found && data.html) {
                result.innerHTML = data.html;
                feedback.textContent = '';
                result.focus({ preventScroll: true });
                result.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
            } else {
                result.innerHTML = '';
                setError(data.message || (res.status === 429 ? 'Too many searches. Please wait a minute and try again.' : 'Something went wrong. Please try again.'));
                input.focus();
            }
        } catch (err) {
            if (err.name !== 'AbortError') setError('We couldn\'t reach the server. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    });
}

/** Sticky navbar: a soft shadow once the page is scrolled; the mobile menu closes after a link is chosen. */
export function mountPublicNav() {
    const wrap = document.querySelector('.public-nav-wrap');
    if (!wrap) return;
    const onScroll = () => wrap.classList.toggle('is-scrolled', window.scrollY > 8);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    const menu = document.getElementById('public-menu');
    menu?.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => {
        if (menu.classList.contains('show')) window.bootstrap?.Collapse.getOrCreateInstance(menu).hide();
    }));
}
