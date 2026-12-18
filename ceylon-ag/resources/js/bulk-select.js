/**
 * Bulk selection for any table with [data-bulk-table="formId"] and a [data-bulk-bar="formId"]:
 * Select all / Deselect all, a live count, a confirmation dialog listing what will change,
 * and the ticked ids sent with the form (all at once, once).
 */
export function mountBulkSelect(bar) {
    const formId = bar.dataset.bulkBar;
    const form = document.getElementById(formId);
    const table = document.querySelector(`[data-bulk-table="${formId}"]`);
    if (!form || !table) return;
    const noun = bar.dataset.noun || 'record';
    const name = bar.dataset.name || `${noun}s`;
    const head = table.querySelector('[data-select-all]');
    const boxes = () => [...table.querySelectorAll('[data-bulk-item]')];
    const chosen = () => boxes().filter((b) => b.checked);
    const plural = (n) => `${n.toLocaleString()} ${noun}${n === 1 ? '' : 's'}`;

    const update = () => {
        const n = chosen().length, total = boxes().length;
        bar.querySelector('[data-bulk-count]').textContent = n ? `${plural(n)} selected` : 'None selected';
        bar.querySelector('[data-bulk-open]').disabled = n === 0;
        bar.querySelector('[data-bulk-none]').disabled = n === 0;
        bar.querySelector('[data-bulk-all]').disabled = total === 0 || n === total;
        if (head) { head.checked = total > 0 && n === total; head.indeterminate = n > 0 && n < total; }
        if (!document.getElementById('deliver-form')) boxes().forEach((b) => b.closest('tr')?.classList.toggle('table-danger', b.checked));
    };
    const setAll = (on) => {
        boxes().forEach((b) => { b.checked = on; });
        update();
        document.dispatchEvent(new Event('records:changed')); // other selection scripts (Shipping) recount
    };

    bar.querySelector('[data-bulk-all]').addEventListener('click', () => setAll(true));
    bar.querySelector('[data-bulk-none]').addEventListener('click', () => setAll(false));
    head?.addEventListener('change', () => setAll(head.checked));
    table.addEventListener('change', (e) => { if (e.target.matches('[data-bulk-item]')) update(); });

    const modal = document.getElementById(bar.querySelector('[data-bulk-open]').dataset.bsTarget.slice(1));
    modal?.addEventListener('show.bs.modal', (e) => {
        const c = chosen();
        if (!c.length) { e.preventDefault(); return; }
        modal.querySelectorAll('[data-bulk="count"]').forEach((el) => { el.textContent = plural(c.length); });
        const list = modal.querySelector('[data-bulk="list"]');
        if (list) {
            list.innerHTML = '';
            c.slice(0, 15).forEach((b) => { const li = document.createElement('li'); li.textContent = b.dataset.label || b.value; list.appendChild(li); });
            if (c.length > 15) { const li = document.createElement('li'); li.textContent = `… and ${c.length - 15} more`; list.appendChild(li); }
        }
        const history = c.some((b) => b.dataset.history === '1');
        modal.querySelectorAll('[data-bulk="history"]').forEach((el) => { el.hidden = !history; });
        modal.querySelectorAll('[data-bulk="hint"]').forEach((el) => { el.textContent = history ? '(required)' : '(optional)'; });
        modal.querySelectorAll('[data-reason-when-history]').forEach((el) => { el.required = history; });
        modal.querySelectorAll('input[type=checkbox][name=confirm]').forEach((el) => { el.checked = false; });
    });

    let sent = false;
    form.addEventListener('submit', (e) => {
        const c = chosen();
        if (sent || !c.length) { e.preventDefault(); return; }
        sent = true;
        form.querySelectorAll(`input[name="${name}[]"]`).forEach((i) => i.remove());
        c.forEach((b) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = `${name}[]`; i.value = b.value; form.appendChild(i); });
        if (form.expected) form.expected.value = c.length;
        const s = modal?.querySelector('[data-bulk="submit"]');
        if (s) { s.disabled = true; s.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Working…'; }
    });
    update();
}
