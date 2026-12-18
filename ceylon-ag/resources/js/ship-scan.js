/**
 * Scanner box: In Warehouse → Shipping; on Shipping the Returned / Rescheduled modes;
 * on Rescheduled the To Shipping / Return modes.
 *
 * USB/Bluetooth scanners type the code and press Enter. Each code is queued and sent in
 * order, the box is cleared at once so the next label can be scanned straight away, and
 * a successful scan removes the parcel's row from the list on the page.
 * With modes (data-modes on the root), nothing can be scanned until a mode is chosen; the
 * mode then stays on (also across a page refresh) until the other one is chosen. Each mode
 * button carries its own colour, title and hint (data-colour, data-title, data-hint).
 */

export function mountShipScan(root) {
    const form = root.querySelector('#ship-form');
    const input = root.querySelector('#ship-code');
    const result = root.querySelector('#ship-result');
    const log = root.querySelector('#ship-log');
    const ready = root.querySelector('#scanner-ready');
    const okCount = root.querySelector('#ship-ok-count');
    const badCount = root.querySelector('#ship-bad-count');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const modes = root.dataset.modes ? root.dataset.modes.split(' ') : null;
    const modeKey = root.dataset.modeKey || 'ceylon-ag:shipping-scan-mode';
    // In Warehouse: every scan is assigned to the chosen rider, so a rider must be chosen first.
    const riderSelect = root.querySelector('#rider-select');
    const riderKey = root.dataset.riderKey;
    let mode = null;

    const queue = [];
    let busy = false;
    let ok = 0;
    let bad = 0;

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const code = input.value.trim();
        input.value = '';
        input.focus();
        if (!code) return;
        queue.push(code);
        drain();
    });

    async function drain() {
        if (busy) return;
        busy = true;
        setReady(false);
        while (queue.length) {
            await send(queue.shift());
        }
        busy = false;
        setReady(true);
    }

    async function send(code) {
        let data;
        try {
            const res = await fetch(root.dataset.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ code, ...(mode ? { mode } : {}), ...(riderSelect ? { rider_id: riderSelect.value } : {}) }),
            });
            data = await res.json().catch(() => ({}));
            if (!res.ok) {
                data = { ok: false, label: res.status === 422 ? 'Refused' : 'Not sent', errors: data.errors, message: res.status === 419 ? 'Your session expired. Reload the page and scan again.' : (data.message || `The server answered ${res.status}.`) };
            }
        } catch {
            data = { ok: false, label: 'Not sent', message: `No connection. ${code} was not moved: scan it again.` };
        }

        show(code, data);
        if (data.ok) removeRow(data.unit);
        if (!data.ok && data.errors?.rider_id) {
            // The rider was deactivated meanwhile: make the Admin choose again.
            riderSelect.value = '';
            setRider();
        }
    }

    function show(code, data) {
        const u = data.unit;
        data.ok ? ok++ : bad++;
        okCount.textContent = `${ok} ${modes ? 'done' : 'shipped'}`;
        badCount.textContent = `${bad} refused`;
        beep(data.ok);

        const details = u ? `
            <div class="row g-2 mt-1 small">
                <div class="col-sm-6"><span class="text-secondary">Item ID</span> <span class="font-monospace fw-semibold">${esc(u.item_id)}</span></div>
                <div class="col-sm-6"><span class="text-secondary">Waybill</span> <span class="font-monospace">${esc(u.waybill_id)}</span></div>
                ${u.customer_name ? `<div class="col-sm-6"><span class="text-secondary">Customer</span> <strong>${esc(u.customer_name)}</strong> · ${esc(u.phone || '')}</div>` : ''}
                ${u.city ? `<div class="col-sm-6"><span class="text-secondary">City</span> <strong>${esc(u.city)}</strong></div>` : ''}
                ${u.address ? `<div class="col-12"><span class="text-secondary">Address</span> ${esc(u.address)}</div>` : ''}
                ${u.description ? `<div class="col-sm-8"><span class="text-secondary">Order</span> ${esc(u.order_number || '')} · ${esc(u.description)}</div>` : ''}
                ${u.cod_amount !== null ? `<div class="col-sm-4"><span class="text-secondary">COD</span> <strong>Rs ${esc(u.cod_amount)}</strong></div>` : ''}
            </div>` : '';

        result.className = `ship-result mt-3 alert ${data.ok ? 'alert-success' : (data.result === 'duplicate' ? 'alert-warning' : 'alert-danger')}`;
        result.innerHTML = `<div class="d-flex gap-2 align-items-start">
            <i class="bi ${data.ok ? 'bi-check-circle-fill' : 'bi-x-octagon-fill'} fs-4"></i>
            <div class="flex-grow-1"><div class="fw-semibold">${data.ok ? `Moved to ${esc(u?.status || 'Shipping')}${riderSelect && u?.rider ? ` · ${esc(u.rider)}` : ''}` : esc(data.label || 'Refused')}</div>
            <div>${esc(data.message || '')}</div>${details}</div></div>`;

        log.querySelector('.ship-log-empty')?.remove();
        const li = document.createElement('li');
        li.className = `list-group-item d-flex justify-content-between gap-2 ${data.ok ? '' : 'list-group-item-danger'}`;
        li.innerHTML = `<span class="font-monospace text-truncate">${esc(u?.item_id || code)}${u?.customer_name ? ` · <span class="font-sans">${esc(u.customer_name)}</span>` : ''}</span>
            <span class="badge ${data.ok ? 'text-bg-success' : (data.result === 'duplicate' ? 'text-bg-warning' : 'text-bg-danger')}">${data.ok ? esc(u?.status || 'Shipping') : esc(data.label || 'Refused')}</span>`;
        log.prepend(li);
        while (log.children.length > 50) log.lastElementChild.remove();
    }

    function removeRow(unit) {
        if (!unit) return;
        const row = document.querySelector(`#records-table tr[data-unit="${CSS.escape(unit.item_id)}"]`);
        if (row) {
            row.classList.add('row-leaving');
            const box = row.querySelector('input[type="checkbox"]');
            if (box) box.checked = false; // a scanned parcel can't be marked Delivered as well
            setTimeout(() => {
                row.remove();
                document.dispatchEvent(new CustomEvent('records:changed'));
            }, 350);
        }
        const count = document.getElementById('records-count');
        if (count) {
            const n = Math.max(0, Number(count.textContent.replace(/\D/g, '')) - 1);
            count.textContent = n.toLocaleString();
        }
    }

    function setReady(on) {
        if (riderSelect && !riderSelect.value) {
            ready.className = 'badge rounded-pill ms-1 align-middle text-bg-secondary';
            ready.textContent = 'Choose a rider';
            return;
        }
        if (modes && !mode) {
            ready.className = 'badge rounded-pill text-bg-secondary';
            ready.textContent = 'Scanner off';
            return;
        }
        ready.className = `badge rounded-pill ms-1 align-middle ${on ? 'text-bg-success' : 'text-bg-warning'}`;
        ready.innerHTML = on ? '<i class="bi bi-circle-fill me-1 small"></i>Scanner ready' : '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
    }

    // Keep the box ready: clicking empty page space puts the cursor back in it.
    document.addEventListener('click', (e) => {
        if (!input.disabled && !e.target.closest('input, select, textarea, button, a, label, .modal, table, form')) input.focus({ preventScroll: true });
    });

    // Choose once, scan many.
    function setMode(next) {
        if (!modes || !modes.includes(next)) return;
        mode = next;
        try { sessionStorage.setItem(modeKey, next); } catch { /* storage unavailable */ }
        form.querySelector('[name="mode"]').value = next;
        let title = '';
        let hint = '';
        root.querySelectorAll('[data-mode]').forEach((btn) => {
            const colour = btn.dataset.colour;
            const active = btn.dataset.mode === next;
            btn.classList.toggle(`btn-${colour}`, active);
            btn.classList.toggle(`btn-outline-${colour}`, !active);
            btn.setAttribute('aria-pressed', String(active));
            if (active) ({ title, hint } = btn.dataset);
        });
        root.querySelector('#mode-label').innerHTML = `<strong>${esc(title)}</strong> <span class="text-secondary">· ${esc(hint)}</span>`;
        modes.forEach((m) => root.classList.toggle(`mode-${m}`, m === next));
        input.disabled = false;
        input.placeholder = `${hint}: scan the label barcode, or type Item ID and press Enter`;
        root.querySelector('#ship-submit').disabled = false;
        setReady(!busy);
        input.focus({ preventScroll: true });
    }

    if (modes) {
        root.querySelectorAll('[data-mode]').forEach((btn) => btn.addEventListener('click', () => setMode(btn.dataset.mode)));
        let saved = null;
        try { saved = sessionStorage.getItem(modeKey); } catch { /* storage unavailable */ }
        if (saved) setMode(saved);
        else setReady(false);
    }

    function setRider() {
        const option = riderSelect.selectedOptions[0];
        const chosen = Boolean(riderSelect.value);
        try { chosen ? sessionStorage.setItem(riderKey, riderSelect.value) : sessionStorage.removeItem(riderKey); } catch { /* storage unavailable */ }
        input.disabled = !chosen;
        root.querySelector('#ship-submit').disabled = !chosen;
        input.placeholder = chosen ? `Scan for ${option.dataset.name}: the label barcode, or type Item ID and press Enter` : 'Choose a rider first';
        root.querySelector('#rider-label').innerHTML = chosen
            ? `<i class="bi bi-person-check-fill text-success me-1"></i>Parcels scanned now go to <strong>${esc(option.dataset.name)}</strong>. Change the rider above when the next rider loads.`
            : 'Each scan moves one In Warehouse parcel to Shipping and assigns it to the chosen rider. The rider stays chosen until you change it.';
        root.classList.toggle('rider-chosen', chosen);
        setReady(!busy);
        if (chosen) input.focus({ preventScroll: true });
    }

    if (riderSelect) {
        riderSelect.addEventListener('change', setRider);
        let saved = null;
        try { saved = sessionStorage.getItem(riderKey); } catch { /* storage unavailable */ }
        // Only restore a rider who is still in the list (active and approved).
        if (saved && [...riderSelect.options].some((o) => o.value === saved)) riderSelect.value = saved;
        setRider();
    }

    let audio;
    function beep(success) {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            const osc = audio.createOscillator();
            const gain = audio.createGain();
            osc.frequency.value = success ? 880 : 220;
            gain.gain.value = 0.05;
            osc.connect(gain).connect(audio.destination);
            osc.start();
            osc.stop(audio.currentTime + (success ? 0.08 : 0.3));
        } catch {
            // sound is optional
        }
    }

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }
}
