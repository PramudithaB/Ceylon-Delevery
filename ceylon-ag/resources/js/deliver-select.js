/**
 * Shipping: select delivered parcels (one by one or Select All), then Mark as Delivered.
 * The confirmation dialog shows how many are selected and their COD; the count is sent
 * along so the server refuses the request if the selection changed in between.
 */
export function mountDeliverSelect(form) {
    const table = document.getElementById('records-table');
    const all = document.getElementById('select-all');
    const button = document.getElementById('mark-delivered');
    const label = document.getElementById('selected-count');
    const modal = document.getElementById('deliver-confirm');
    if (!table || !button) return;

    const boxes = () => [...table.querySelectorAll('input[name="units[]"]')];
    const chosen = () => boxes().filter((b) => b.checked);
    const plural = (n) => `${n.toLocaleString()} parcel${n === 1 ? '' : 's'}`;

    function update() {
        const n = chosen().length;
        const total = boxes().length;
        label.textContent = n ? `${plural(n)} selected` : 'None selected';
        button.disabled = n === 0;
        all.checked = total > 0 && n === total;
        all.indeterminate = n > 0 && n < total;
        boxes().forEach((b) => b.closest('tr').classList.toggle('table-success', b.checked));
    }

    all?.addEventListener('change', () => {
        boxes().forEach((b) => { b.checked = all.checked; });
        update();
    });
    table.addEventListener('change', (e) => {
        if (e.target.name === 'units[]') update();
    });
    document.addEventListener('records:changed', update);

    modal?.addEventListener('show.bs.modal', (e) => {
        const n = chosen().length;
        if (!n) {
            e.preventDefault();
            return;
        }
        const cents = chosen().reduce((s, b) => s + Math.round(Number(b.dataset.cod || 0) * 100), 0);
        modal.querySelectorAll('[data-field="count"]').forEach((el) => { el.textContent = plural(n); });
        modal.querySelector('[data-field="cod"]').textContent = `Rs ${(cents / 100).toLocaleString('en-LK', { minimumFractionDigits: 2 })}`;
        form.querySelector('[name="expected"]').value = n;
    });

    let sent = false;
    form.addEventListener('submit', (e) => {
        if (sent || !chosen().length) {
            e.preventDefault(); // one confirmation per page load
            return;
        }
        sent = true;
        form.querySelector('[name="expected"]').value = chosen().length;
        const submit = document.getElementById('deliver-submit');
        submit.disabled = true;
        submit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
    });

    update();
}
