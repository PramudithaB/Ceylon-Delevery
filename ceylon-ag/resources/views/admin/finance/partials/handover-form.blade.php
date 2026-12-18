{{--
    Rider Payment: choose a rider and the delivery date; the day's figures appear at once
    (from RiderDay). Admin enters the money physically received now and confirms.
    $handoverRiders, $payment (RiderDay summary or null), $paymentDay, $methods, $key
--}}
@php use App\Support\Money; $p = $payment; @endphp
<div class="card rider-payment" id="rider-payment">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <span class="fw-semibold"><i class="bi bi-person-check me-1"></i>Rider Payment</span>
        <span class="small text-secondary">Received by <strong>{{ auth()->user()->name }}</strong></span>
    </div>
    <form method="GET" action="{{ route('admin.finance.index') }}#rider-payment" class="card-body border-bottom row g-2 align-items-end" data-rider-pick>
        @foreach(request()->only(['period', 'from', 'to']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="col-md-3">
            <label for="rp-search" class="form-label small mb-1">Find rider</label>
            <input type="search" id="rp-search" class="form-control" placeholder="Type a name…" autocomplete="off" data-rider-search>
        </div>
        <div class="col-md-5">
            <label for="rp-rider" class="form-label small mb-1 fw-semibold">Delivery man</label>
            <select id="rp-rider" name="rider" class="form-select" onchange="this.form.submit()" data-rider-select>
                <option value="">Choose a rider…</option>
                @foreach($handoverRiders as $r)
                    <option value="{{ $r['id'] }}" @selected($p && $p['rider']->id === $r['id'])>{{ $r['name'] }} · owes {{ Money::format($r['balance']) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label for="rp-day" class="form-label small mb-1 fw-semibold">Date of assigned deliveries</label>
            <input type="date" id="rp-day" name="day" value="{{ $paymentDay }}" max="{{ \App\Support\LocalTime::date() }}" class="form-control" onchange="this.form.submit()">
        </div>
    </form>

    @if(! $p)
        <div class="card-body text-secondary small">Choose a rider to see what they have to hand over.</div>
    @else
        <div class="card-body">
            <div class="rider-due mb-3">
                <div class="rider-due-name d-flex flex-wrap gap-2 align-items-center">
                    {{ $p['rider']->name }} · {{ \Carbon\Carbon::parse($p['day'])->format('D d M Y') }}
                    <span class="badge rounded-pill text-bg-{{ $p['status']['color'] }}">{{ $p['status']['label'] }}</span>
                    <a href="{{ route('admin.reconciliation.index', ['rider' => $p['rider']->id, 'day' => $p['day']]) }}" class="small ms-auto">Reconcile parcels</a>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-3"><span>Assigned</span><strong>{{ $p['assigned'] }}</strong></div>
                    <div class="col-3"><span>Delivered</span><strong>{{ $p['delivered'] }}</strong></div>
                    <div class="col-3"><span>Returned</span><strong>{{ $p['returned'] }}</strong></div>
                    <div class="col-3"><span>Rescheduled</span><strong>{{ $p['rescheduled'] }}</strong></div>
                </div>
                <div class="row g-2">
                    <div class="col-4"><span>Delivered COD total</span><strong>{{ Money::format($p['delivered_cod']) }}</strong></div>
                    <div class="col-4"><span>Previously received by Admin</span><strong>{{ Money::format($p['handed']) }}</strong></div>
                    <div class="col-4 due"><span>Remaining amount due</span><strong>{{ Money::format($p['due']) }}</strong></div>
                </div>
                @if($p['pending'])<div class="small text-primary mt-2"><i class="bi bi-truck me-1"></i>{{ $p['pending'] }} {{ Str::plural('parcel', $p['pending']) }} still awaiting delivery: not included until confirmed Delivered.</div>@endif
                @if((float) $p['paid_direct'] > 0)<div class="small text-secondary mt-1">{{ Money::format($p['paid_direct']) }} was paid by customers straight to the company (LankaQR, bank or card), so the rider doesn't owe it.</div>@endif
                @if($p['not_recorded'])<div class="small text-warning-emphasis mt-1"><i class="bi bi-exclamation-triangle me-1"></i>{{ $p['not_recorded'] }} delivered {{ Str::plural('parcel', $p['not_recorded']) }} without a COD collection yet: confirm {{ $p['not_recorded'] === 1 ? 'it' : 'them' }} on Rider Reconciliation.</div>@endif
            </div>

            @if((float) $p['due'] <= 0)
                <p class="small text-secondary mb-0"><i class="bi bi-check2-circle me-1 text-success"></i>Nothing is due from {{ $p['rider']->name }} for this date.</p>
            @else
                <form method="POST" action="{{ route('admin.finance.settlements.store') }}" class="row g-2" data-handover data-due="{{ $p['due'] }}">
                    @csrf
                    <input type="hidden" name="key" value="{{ $key }}">
                    <input type="hidden" name="rider_id" value="{{ $p['rider']->id }}">
                    <input type="hidden" name="for_date" value="{{ $p['day'] }}">
                    <div class="col-md-4">
                        <label for="rp-amount" class="form-label small mb-1 fw-semibold">Actual amount received now (Rs)</label>
                        <input id="rp-amount" name="amount" type="number" inputmode="decimal" step="0.01" min="0.01" max="{{ $p['due'] }}" value="{{ old('amount') }}" class="form-control form-control-lg @error('amount') is-invalid @enderror" required autocomplete="off" placeholder="What you counted">
                        @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6 col-md-4">
                        <label for="rp-date" class="form-label small mb-1">Handover date</label>
                        <input id="rp-date" type="date" name="received_on" value="{{ old('received_on', \App\Support\LocalTime::date()) }}" min="{{ $p['day'] }}" max="{{ \App\Support\LocalTime::date() }}" class="form-control form-control-lg @error('received_on') is-invalid @enderror" required>
                        @error('received_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6 col-md-4">
                        <label for="rp-method" class="form-label small mb-1">Payment method</label>
                        <select id="rp-method" name="payment_method" class="form-select form-select-lg" required>
                            @foreach($methods as $m)<option value="{{ $m->value }}" @selected(old('payment_method', 'cash') === $m->value)>{{ $m->label() }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="rp-ref" class="form-label small mb-1">Reference number (optional)</label>
                        <input id="rp-ref" name="payment_reference" maxlength="100" value="{{ old('payment_reference') }}" class="form-control @error('payment_reference') is-invalid @enderror">
                        @error('payment_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-8">
                        <label for="rp-remarks" class="form-label small mb-1">Note / remarks (recommended)</label>
                        <input id="rp-remarks" name="remarks" maxlength="500" value="{{ old('remarks') }}" class="form-control" placeholder="e.g. Counted in the office with the rider">
                    </div>
                    <div class="col-12 small text-secondary" data-after aria-live="polite"></div>
                    <div class="col-12 d-flex justify-content-end">
                        <button type="submit" class="btn btn-ceylon btn-lg" data-submit><i class="bi bi-check2-circle me-1"></i>Confirm Handover</button>
                    </div>
                </form>
            @endif
        </div>
    @endif
</div>
@once
@push('scripts')
<script>
    // Searchable rider list: typing narrows it; Enter or a single match opens that rider.
    document.querySelectorAll('[data-rider-pick]').forEach((pick) => {
        const search = pick.querySelector('[data-rider-search]'), select = pick.querySelector('[data-rider-select]');
        search?.addEventListener('input', () => {
            const q = search.value.trim().toLowerCase();
            const hits = [...select.options].filter((o) => o.value && (o.hidden = !(!q || o.text.toLowerCase().includes(q)), !o.hidden));
            if (q && hits.length === 1 && select.value !== hits[0].value) { select.value = hits[0].value; pick.submit(); }
        });
        search?.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const first = [...select.options].find((o) => o.value && !o.hidden);
            if (first) { select.value = first.value; pick.submit(); }
        });
    });
    // What the handover leaves due (the server checks it again).
    document.querySelectorAll('[data-handover]').forEach((form) => {
        const amount = form.querySelector('[name="amount"]'), after = form.querySelector('[data-after]');
        const fmt = (n) => 'Rs ' + Number(n).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const due = Math.round(Number(form.dataset.due) * 100);
        const sync = () => {
            const got = Math.round(Number(amount.value || 0) * 100);
            if (!got) { after.textContent = ''; return; }
            if (got > due) after.innerHTML = `<span class="text-danger">More than the ${fmt(due / 100)} due. A handover can't be more than the amount due.</span>`;
            else if (got < due) after.innerHTML = `Partial handover: <strong>${fmt((due - got) / 100)}</strong> will still be due · <strong>Partially Paid</strong>.`;
            else after.innerHTML = 'This clears the day · <strong>Fully Paid</strong>.';
        };
        amount.addEventListener('input', sync);
        sync();
        form.addEventListener('submit', (e) => {
            if (!form.checkValidity()) return;
            const b = form.querySelector('[data-submit]');
            if (b.disabled) { e.preventDefault(); return; }
            b.disabled = true;
            b.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Saving…';
        });
    });
</script>
@endpush
@endonce
