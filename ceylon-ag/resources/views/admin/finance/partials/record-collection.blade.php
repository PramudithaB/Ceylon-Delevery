{{-- Dialog: an Admin records the payment for a delivered parcel. Opened with data-unit, data-code, data-cod. --}}
<div class="modal fade" id="record-collection" tabindex="-1" aria-labelledby="record-collection-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.finance.collections.store') }}" class="modal-content" onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            <input type="hidden" name="stock_unit_id" value="">
            <input type="hidden" name="key" value="{{ Str::uuid() }}">
            <div class="modal-header"><h2 class="modal-title h5" id="record-collection-title">Record collection · <span data-field="code" class="font-monospace"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <label class="form-label small mb-1" for="rc-amount">Amount collected (Rs) <span class="text-secondary">· COD <span data-field="cod"></span></span></label>
                <input id="rc-amount" name="amount" type="number" step="0.01" min="0" class="form-control mb-2" required>
                <label class="form-label small mb-1" for="rc-method">Payment method</label>
                <select id="rc-method" name="payment_method" class="form-select mb-2" required>
                    @foreach(\App\Enums\CollectionMethod::cases() as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach
                </select>
                <label class="form-label small mb-1" for="rc-ref">Payment reference <span class="text-secondary">(required for LankaQR, bank and card)</span></label>
                <input id="rc-ref" name="payment_reference" maxlength="100" class="form-control mb-2">
                <label class="form-label small mb-1" for="rc-remarks">Remarks</label>
                <input id="rc-remarks" name="remarks" maxlength="500" class="form-control">
                <p class="small text-secondary mt-2 mb-0">Cash and Other count as held by the parcel's rider. LankaQR, bank and card wait for verification.</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-ceylon">Record</button></div>
        </form>
    </div>
</div>
@push('scripts')
<script>
    document.getElementById('record-collection')?.addEventListener('show.bs.modal', (e) => {
        const b = e.relatedTarget, form = e.target.querySelector('form');
        form.stock_unit_id.value = b.dataset.unit;
        form.amount.value = b.dataset.cod;
        e.target.querySelector('[data-field="code"]').textContent = b.dataset.code;
        e.target.querySelector('[data-field="cod"]').textContent = 'Rs ' + Number(b.dataset.cod).toLocaleString('en-LK', { minimumFractionDigits: 2 });
    });
</script>
@endpush
