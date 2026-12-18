@php
    use App\Enums\PaymentMethod;
    use App\Support\Money;
    $editing = $parcel->exists;
    $items = old('items', $editing
        ? $parcel->items->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => $i->quantity])->all()
        : [['product_id' => $products->count() === 1 ? $products->first()->id : '', 'quantity' => 1]]);
    if (empty($items)) { $items = [['product_id' => '', 'quantity' => 1]]; }
    $productData = $products->map(fn ($p) => [
        'id' => $p->id, 'name' => $p->name, 'size' => $p->size, 'price' => $p->price,
        'sellable' => $p->isSellable(), 'image' => $p->image_url,
    ])->values();
    $method = old('payment_method', $parcel->payment_method?->value ?? 'cod');
    $field = fn ($name, $default = null) => old($name, $default);
@endphp
<x-admin-layout :title="$editing ? 'Edit '.$parcel->tracking_number : 'New Parcel'" :subtitle="$editing ? $parcel->recipient_name : 'Enter the customer and order details'">
    <form method="POST" action="{{ $editing ? route('admin.parcels.update', $parcel) : route('admin.parcels.store') }}" id="parcelForm" novalidate>
        @csrf
        @if($editing) @method('PUT') @endif

        <div class="row g-3">
            <div class="col-xl-8">
                {{-- Customer --}}
                <div class="card mb-3">
                    <div class="card-header"><i class="bi bi-person me-2 text-success"></i>Customer & Delivery Address</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="phone" class="form-label">Phone Number <span class="text-danger">*</span></label>
                                <input id="phone" name="phone" type="tel" inputmode="tel" value="{{ $field('phone', $parcel->recipient_phone) }}" class="form-control @error('phone') is-invalid @enderror" placeholder="0771234567" required autocomplete="off">
                                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text" id="customerHint">Returning customers are filled in automatically.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="alt_phone" class="form-label">Alternative Phone</label>
                                <input id="alt_phone" name="alt_phone" type="tel" inputmode="tel" value="{{ $field('alt_phone', $parcel->recipient_alt_phone) }}" class="form-control @error('alt_phone') is-invalid @enderror">
                                @error('alt_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12">
                                <label for="name" class="form-label">Customer Name <span class="text-danger">*</span></label>
                                <input id="name" name="name" type="text" value="{{ $field('name', $parcel->recipient_name) }}" class="form-control @error('name') is-invalid @enderror" required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12">
                                <label for="address" class="form-label">Full Address <span class="text-danger">*</span></label>
                                <textarea id="address" name="address" rows="2" class="form-control @error('address') is-invalid @enderror" required>{{ $field('address', $parcel->delivery_address) }}</textarea>
                                @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4">
                                <label for="city" class="form-label">City</label>
                                <input id="city" name="city" type="text" value="{{ $field('city', $parcel->city) }}" class="form-control @error('city') is-invalid @enderror">
                            </div>
                            <div class="col-md-5">
                                <label for="district" class="form-label">District</label>
                                <select id="district" name="district" class="form-select @error('district') is-invalid @enderror">
                                    <option value="">Select district</option>
                                    @foreach(config('courier.districts') as $district)
                                        <option @selected($field('district', $parcel->district) === $district)>{{ $district }}</option>
                                    @endforeach
                                </select>
                                @error('district')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3">
                                <label for="postal_code" class="form-label">Postal Code</label>
                                <input id="postal_code" name="postal_code" type="text" inputmode="numeric" value="{{ $field('postal_code', $parcel->postal_code) }}" class="form-control">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Products --}}
                <div class="card mb-3">
                    <div class="card-header d-flex align-items-center">
                        <span class="me-auto"><i class="bi bi-bag me-2 text-success"></i>Products</span>
                        @if($orderEditable)
                            <button type="button" class="btn btn-sm btn-outline-ceylon" id="addItem"><i class="bi bi-plus-lg me-1"></i>Add product</button>
                        @endif
                    </div>
                    <div class="card-body">
                        @unless($orderEditable)
                            <div class="alert alert-info small mb-3"><i class="bi bi-lock me-1"></i>Products and amounts are locked because this parcel has left the warehouse or has a payment recorded.</div>
                        @endunless
                        @error('items')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                        <div id="itemRows" class="vstack gap-2"></div>
                        <div class="form-text mt-2">Prices come from Product Management. A product without a price can't be added.</div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><i class="bi bi-chat-left-text me-2 text-success"></i>Special Instructions</div>
                    <div class="card-body">
                        <textarea name="special_instructions" rows="2" class="form-control" placeholder="e.g. Call before delivery, deliver after 4 pm">{{ $field('special_instructions', $parcel->special_instructions) }}</textarea>
                    </div>
                </div>
            </div>

            {{-- Payment & summary --}}
            <div class="col-xl-4">
                <div class="card position-sticky" style="top: 84px">
                    <div class="card-header"><i class="bi bi-receipt me-2 text-success"></i>Payment & Summary</div>
                    <div class="card-body">
                        <fieldset @disabled(! $orderEditable)>
                            <div class="mb-3">
                                <label for="payment_method" class="form-label">Payment Method <span class="text-danger">*</span></label>
                                <select id="payment_method" name="payment_method" class="form-select @error('payment_method') is-invalid @enderror">
                                    @foreach(PaymentMethod::options() as $value => $label)
                                        <option value="{{ $value }}" @selected($method === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label for="delivery_fee" class="form-label">Delivery Fee</label>
                                    <input id="delivery_fee" name="delivery_fee" type="number" step="0.01" min="0" inputmode="decimal" value="{{ $field('delivery_fee', $parcel->delivery_fee) }}" class="form-control @error('delivery_fee') is-invalid @enderror">
                                </div>
                                <div class="col-6">
                                    <label for="discount" class="form-label">Discount</label>
                                    <input id="discount" name="discount" type="number" step="0.01" min="0" inputmode="decimal" value="{{ $field('discount', $parcel->discount) }}" class="form-control @error('discount') is-invalid @enderror">
                                </div>
                                @error('delivery_fee')<div class="col-12 small text-danger">{{ $message }}</div>@enderror
                                @error('discount')<div class="col-12 small text-danger">{{ $message }}</div>@enderror
                            </div>
                            <div class="mb-3">
                                <label for="cod_amount" class="form-label">COD Amount</label>
                                <input id="cod_amount" name="cod_amount" type="number" step="0.01" min="0" inputmode="decimal" value="{{ $field('cod_amount', $editing ? $parcel->cod_amount : null) }}" class="form-control @error('cod_amount') is-invalid @enderror" placeholder="Same as total">
                                @error('cod_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text">What the Delivery Man collects. Leave empty: full total for COD, nothing for other methods.</div>
                            </div>
                        </fieldset>

                        <dl class="row small mb-0 border-top pt-3">
                            <dt class="col-7 fw-normal text-secondary">Subtotal</dt><dd class="col-5 text-end mb-1" id="sumSubtotal">Rs 0.00</dd>
                            <dt class="col-7 fw-normal text-secondary">Delivery Fee</dt><dd class="col-5 text-end mb-1" id="sumFee">Rs 0.00</dd>
                            <dt class="col-7 fw-normal text-secondary">Discount</dt><dd class="col-5 text-end mb-1" id="sumDiscount">− Rs 0.00</dd>
                            <dt class="col-7 fs-6">Total</dt><dd class="col-5 text-end fs-5 fw-bold text-ceylon mb-1" id="sumTotal">Rs 0.00</dd>
                            <dt class="col-7 fw-normal text-secondary">To collect (COD)</dt><dd class="col-5 text-end fw-semibold mb-0" id="sumCod">Rs 0.00</dd>
                        </dl>
                        <p class="small text-secondary mt-2 mb-0">Final amounts are recalculated on save from current product prices.</p>
                    </div>
                    <div class="card-footer bg-white d-grid gap-2">
                        @if($editing)
                            <button type="submit" class="btn btn-ceylon btn-lg"><i class="bi bi-check2 me-1"></i>Save Changes</button>
                            <a href="{{ route('admin.parcels.show', $parcel) }}" class="btn btn-light border">Cancel</a>
                        @else
                            <button type="submit" name="print_label" value="1" class="btn btn-ceylon btn-lg"><i class="bi bi-printer me-1"></i>Create & Print Label</button>
                            <button type="submit" class="btn btn-outline-ceylon">Create Parcel</button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </form>

    <template id="itemTemplate">
        <div class="item-row d-flex align-items-center gap-2 p-2 border rounded-3 bg-light-subtle">
            <img class="item-img rounded bg-white border d-none d-sm-block" width="44" height="44" style="object-fit:cover" alt="">
            <select class="form-select item-product" aria-label="Product"></select>
            <input type="number" min="1" max="1000" class="form-control item-qty" style="width:90px" aria-label="Quantity">
            <div class="item-line text-end small fw-semibold text-nowrap" style="min-width:95px">Rs 0.00</div>
            <button type="button" class="btn btn-sm btn-light border item-remove" aria-label="Remove product"><i class="bi bi-trash"></i></button>
        </div>
    </template>

    @push('scripts')
    <script>
        (() => {
            const products = @json($productData);
            const startItems = @json(array_values($items));
            const editable = @json($orderEditable);
            const rows = document.getElementById('itemRows');
            const tpl = document.getElementById('itemTemplate');
            const byId = Object.fromEntries(products.map(p => [String(p.id), p]));
            const money = c => 'Rs ' + (c / 100).toLocaleString('en-LK', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            const cents = v => Math.round((parseFloat(v) || 0) * 100);
            const $ = id => document.getElementById(id);

            function renumber() {
                [...rows.children].forEach((row, i) => {
                    row.querySelector('.item-product').name = `items[${i}][product_id]`;
                    row.querySelector('.item-qty').name = `items[${i}][quantity]`;
                });
            }

            function addRow(item = {product_id: '', quantity: 1}) {
                const row = tpl.content.firstElementChild.cloneNode(true);
                const select = row.querySelector('.item-product');
                select.innerHTML = '<option value="">Select product…</option>' + products.map(p =>
                    `<option value="${p.id}" ${p.sellable ? '' : 'disabled'}>${p.name}${p.size ? ' (' + p.size + ')' : ''} — ${p.price ? money(cents(p.price)) : 'no price set'}</option>`
                ).join('');
                select.value = item.product_id ?? '';
                row.querySelector('.item-qty').value = item.quantity ?? 1;
                row.querySelector('.item-remove').addEventListener('click', () => {
                    if (rows.children.length > 1) { row.remove(); renumber(); recalc(); }
                });
                row.addEventListener('input', recalc);
                row.addEventListener('change', recalc);
                if (!editable) row.querySelectorAll('select,input,button').forEach(el => el.disabled = true);
                rows.appendChild(row);
                renumber();
                recalc();
            }

            function recalc() {
                let subtotal = 0;
                [...rows.children].forEach(row => {
                    const p = byId[row.querySelector('.item-product').value];
                    const qty = parseInt(row.querySelector('.item-qty').value) || 0;
                    const line = p && p.price ? cents(p.price) * qty : 0;
                    subtotal += line;
                    row.querySelector('.item-line').textContent = money(line);
                    const img = row.querySelector('.item-img');
                    if (p && p.image) { img.src = p.image; img.alt = p.name; } else { img.removeAttribute('src'); }
                });
                const fee = cents($('delivery_fee').value), discount = cents($('discount').value);
                const total = Math.max(0, subtotal + fee - discount);
                const codRaw = $('cod_amount').value;
                const cod = codRaw === '' ? ($('payment_method').value === 'cod' ? total : 0) : cents(codRaw);
                $('sumSubtotal').textContent = money(subtotal);
                $('sumFee').textContent = money(fee);
                $('sumDiscount').textContent = '− ' + money(discount);
                $('sumTotal').textContent = money(total);
                $('sumCod').textContent = money(cod);
                $('sumCod').classList.toggle('text-danger', cod > total);
            }

            startItems.forEach(addRow);
            $('addItem')?.addEventListener('click', () => addRow());
            ['delivery_fee', 'discount', 'cod_amount', 'payment_method'].forEach(id => $(id).addEventListener('input', recalc));
            $('payment_method').addEventListener('change', recalc);

            // Fill in a returning customer's details from their phone number.
            @unless($editing)
            const hint = $('customerHint');
            let lastLookup = '';
            $('phone').addEventListener('blur', async () => {
                const phone = $('phone').value.replace(/\D/g, '');
                if (phone.length < 9 || phone === lastLookup) return;
                lastLookup = phone;
                try {
                    const res = await fetch(`{{ route('admin.customers.lookup') }}?phone=${encodeURIComponent(phone)}`, {headers: {Accept: 'application/json'}});
                    const {customer} = await res.json();
                    if (!customer) { hint.textContent = 'New customer.'; hint.className = 'form-text'; return; }
                    for (const key of ['name', 'alt_phone', 'address', 'city', 'district', 'postal_code']) {
                        if (customer[key] && !$(key).value) $(key).value = customer[key];
                    }
                    hint.innerHTML = `<i class="bi bi-person-check"></i> Returning customer · ${customer.parcels_count} previous parcel(s). Details filled in.`;
                    hint.className = 'form-text text-success';
                } catch { /* lookup is a convenience; the form still works without it */ }
            });
            @endunless
        })();
    </script>
    @endpush
</x-admin-layout>
