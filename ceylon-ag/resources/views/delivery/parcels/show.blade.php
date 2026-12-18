@php use App\Support\Money; use App\Enums\StockUnitStatus; $out = $unit->status === StockUnitStatus::Shipping; $hasCod = (float) $unit->cod_amount > 0; @endphp
<x-rider-layout :title="$unit->unit_code" :back="route('delivery.parcels.index')">
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                <div class="min-w-0">
                    <div class="fs-5 fw-bold text-truncate">{{ $unit->customer_name }}</div>
                    <div class="small text-secondary">Order {{ $unit->order_number }}</div>
                </div>
                <x-status-badge :status="$unit->status" class="text-uppercase" />
            </div>
            <div class="rider-cod mb-3">
                <span class="small text-secondary d-block">Cash on delivery</span>
                <span class="fs-3 fw-bold">{{ Money::format($unit->cod_amount) }}</span>
            </div>
            <div class="d-grid gap-2 d-sm-flex mb-3">
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $unit->customer_phone) }}" class="btn btn-outline-success"><i class="bi bi-telephone me-1"></i>Call {{ $unit->customer_phone }}</a>
                @if($unit->customer_phone_2)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $unit->customer_phone_2) }}" class="btn btn-outline-secondary"><i class="bi bi-telephone me-1"></i>{{ $unit->customer_phone_2 }}</a>@endif
            </div>
            <dl class="row small mb-0 rider-details">
                <dt class="col-4">Address</dt><dd class="col-8">{{ $unit->customer_address }}</dd>
                <dt class="col-4">City</dt><dd class="col-8">{{ $unit->city }}</dd>
                @if($unit->order_description)<dt class="col-4">Items</dt><dd class="col-8">{{ $unit->order_description }}</dd>@endif
                <dt class="col-4">Item ID</dt><dd class="col-8 font-monospace">{{ $unit->unit_code }}</dd>
                <dt class="col-4">Waybill</dt><dd class="col-8 font-monospace">{{ $unit->waybill_code }}</dd>
                <dt class="col-4">Assigned</dt><dd class="col-8">{{ $unit->assigned_at?->local()->format('d M Y, h:i A') }}</dd>
                @if($unit->outcome_remark)<dt class="col-4">My remark</dt><dd class="col-8">{{ $unit->outcome_remark }}</dd>@endif
            </dl>
        </div>
    </div>

    @if($out)
        <h2 class="section-title">Record the result</h2>
        <div class="d-grid gap-2 mb-3 rider-actions">
            <button class="btn btn-success btn-lg" type="button" data-bs-toggle="collapse" data-bs-target="#act-delivered" aria-expanded="false" aria-controls="act-delivered"><i class="bi bi-check2-circle me-1"></i>Delivered</button>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-warning flex-fill" type="button" data-bs-toggle="collapse" data-bs-target="#act-rescheduled" aria-expanded="false" aria-controls="act-rescheduled"><i class="bi bi-calendar-event me-1"></i>Reschedule</button>
                <button class="btn btn-outline-danger flex-fill" type="button" data-bs-toggle="collapse" data-bs-target="#act-returned" aria-expanded="false" aria-controls="act-returned"><i class="bi bi-arrow-return-left me-1"></i>Return</button>
            </div>
        </div>

        <div id="rider-actions">
            <form method="POST" action="{{ route('delivery.parcels.deliver', $unit) }}" id="act-delivered" class="collapse card card-body mb-3 border-success rider-form" data-bs-parent="#rider-actions">
                @csrf
                <input type="hidden" name="key" value="{{ $key }}">
                <h3 class="h6 fw-bold">Delivered to {{ $unit->customer_name }}</h3>
                @if($hasCod || old('amount'))
                    <label for="amount" class="form-label small mb-1">Amount collected (Rs)</label>
                    <input id="amount" name="amount" type="number" inputmode="decimal" step="0.01" min="0" value="{{ old('amount', number_format((float) $unit->cod_amount, 2, '.', '')) }}"
                           class="form-control form-control-lg mb-1 @error('amount') is-invalid @enderror" required data-cod="{{ $unit->cod_amount }}">
                    @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="small text-warning-emphasis mb-2 d-none" id="amount-diff"><i class="bi bi-exclamation-triangle me-1"></i>Different from the COD. The office will review it: add a remark.</div>

                    <fieldset class="mb-2">
                        <legend class="form-label small mb-1">How did the customer pay?</legend>
                        <div class="rider-methods">
                            @foreach($methods as $m)
                                <input type="radio" class="btn-check" name="payment_method" id="pm-{{ $m->value }}" value="{{ $m->value }}" data-verify="{{ $m->needsVerification() ? 1 : 0 }}" @checked(old('payment_method', 'cash') === $m->value) required>
                                <label class="btn btn-outline-secondary" for="pm-{{ $m->value }}"><i class="bi {{ $m->icon() }} d-block fs-5"></i>{{ $m->label() }}</label>
                            @endforeach
                        </div>
                        @error('payment_method')<div class="text-danger small">{{ $message }}</div>@enderror
                    </fieldset>
                    <div id="ref-wrap" class="mb-2 d-none">
                        <label for="payment_reference" class="form-label small mb-1">Payment reference</label>
                        <input id="payment_reference" name="payment_reference" maxlength="100" value="{{ old('payment_reference') }}" class="form-control @error('payment_reference') is-invalid @enderror" placeholder="Transaction ID or slip number">
                        @error('payment_reference')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">The office checks this payment arrived before it counts as collected.</div>
                    </div>
                @else
                    <p class="small text-secondary">No cash on delivery for this parcel.</p>
                @endif
                <label for="remark-d" class="form-label small mb-1">Remark (optional)</label>
                <input id="remark-d" name="remark" maxlength="500" value="{{ old('remark') }}" class="form-control mb-3">
                <button class="btn btn-success btn-lg w-100" data-confirm="Mark {{ $unit->unit_code }} Delivered?"><i class="bi bi-check2-circle me-1"></i>Confirm Delivered</button>
            </form>

            @foreach(['rescheduled' => ['reschedule', 'warning', 'Reschedule', 'e.g. Customer asked to deliver on Monday'], 'returned' => ['return', 'danger', 'Return', 'e.g. Customer refused the parcel']] as $id => [$route, $color, $verb, $hint])
                <form method="POST" action="{{ route("delivery.parcels.{$route}", $unit) }}" id="act-{{ $id }}" class="collapse card card-body mb-3 border-{{ $color }} rider-form" data-bs-parent="#rider-actions">
                    @csrf
                    <h3 class="h6 fw-bold">{{ $verb }} {{ $unit->unit_code }}</h3>
                    <label for="remark-{{ $id }}" class="form-label small mb-1">Reason (optional)</label>
                    <textarea id="remark-{{ $id }}" name="remark" rows="2" maxlength="500" class="form-control mb-3" placeholder="{{ $hint }}"></textarea>
                    <button class="btn btn-{{ $color }} btn-lg w-100" data-confirm="{{ $verb }} {{ $unit->unit_code }}?">Confirm {{ $verb }}</button>
                </form>
            @endforeach
        </div>
    @elseif($unit->codCollection)
        @php $c = $unit->codCollection; @endphp
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-cash-coin me-1"></i>Payment</div>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item d-flex justify-content-between"><span>Collected</span><strong>{{ Money::format($c->collected_amount) }}</strong></li>
                <li class="list-group-item d-flex justify-content-between"><span>Method</span><span>{{ $c->payment_method->label() }}</span></li>
                <li class="list-group-item d-flex justify-content-between"><span>Status</span><x-status-badge :status="$c->status" /></li>
                @if($c->review_status)<li class="list-group-item d-flex justify-content-between"><span>Difference</span><span>{{ Money::format($c->difference) }} · {{ ucfirst($c->review_status) }}</span></li>@endif
            </ul>
        </div>
    @endif

    <h2 class="section-title">History</h2>
    <ul class="list-group small mb-3">
        @foreach($movements as $m)
            <li class="list-group-item"><strong>{{ $m->to_status?->label() }}</strong> <span class="text-secondary">· {{ $m->created_at->local()->format('d M, h:i A') }}</span></li>
        @endforeach
    </ul>

    @push('scripts')
    <script>
        (() => {
            const amount = document.getElementById('amount');
            const diff = document.getElementById('amount-diff');
            const ref = document.getElementById('ref-wrap');
            const refInput = document.getElementById('payment_reference');
            const sync = () => {
                if (amount && diff) diff.classList.toggle('d-none', Math.abs(Number(amount.value || 0) - Number(amount.dataset.cod)) < 0.005);
                const chosen = document.querySelector('input[name="payment_method"]:checked');
                const needs = chosen?.dataset.verify === '1' && Number(amount?.value || 0) > 0;
                ref?.classList.toggle('d-none', !needs);
                if (refInput) refInput.required = needs;
            };
            amount?.addEventListener('input', sync);
            document.querySelectorAll('input[name="payment_method"]').forEach((r) => r.addEventListener('change', sync));
            sync();
            // Ask once, then send once: the button stays disabled so a double tap can't send it twice.
            document.querySelectorAll('.rider-form').forEach((form) => form.addEventListener('submit', (e) => {
                const button = form.querySelector('[data-confirm]');
                e.preventDefault();
                if (button.disabled || !form.reportValidity()) return;
                window.ui.confirm(button.dataset.confirm, { title: 'Please confirm', ok: button.textContent.trim() }).then((yes) => {
                    if (!yes) return;
                    button.disabled = true;
                    button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Saving…';
                    form.submit();
                });
            }));
            @if($errors->any())
                document.querySelector('#act-{{ old('payment_method') !== null || $errors->has('amount') ? 'delivered' : 'returned' }}')?.classList.add('show');
            @endif
        })();
    </script>
    @endpush
</x-rider-layout>
