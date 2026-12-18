@php
    use App\Enums\ParcelStatus;
    use App\Support\Money;
    use App\Support\Phone;
@endphp
<x-admin-layout :title="$parcel->tracking_number" :subtitle="'Created '.$parcel->created_at->local()->format('d M Y, H:i').' by '.($parcel->creator?->name ?? 'system')">
    <x-slot:actions>
        <a href="{{ route('admin.parcels.index') }}" class="btn btn-light border btn-sm"><i class="bi bi-arrow-left me-1"></i>All parcels</a>
        @unless($parcel->status->isFinal())
            <a href="{{ route('admin.parcels.edit', $parcel) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil me-1"></i>Edit</a>
        @endunless
        <a href="{{ route('admin.parcels.label', $parcel) }}" target="_blank" class="btn btn-ceylon btn-sm"><i class="bi bi-printer me-1"></i>Print Label</a>
    </x-slot:actions>

    <div class="row g-3">
        <div class="col-xl-8">
            {{-- Status banner --}}
            <div class="card mb-3">
                <div class="card-body d-flex flex-wrap align-items-center gap-3">
                    <div class="flex-grow-1">
                        <div class="section-title mb-1">Current status</div>
                        <x-status-badge :status="$parcel->status" class="fs-6 px-3 py-2" />
                        @if($parcel->deliveryMan)
                            <span class="ms-2 small text-secondary"><i class="bi bi-person-badge me-1"></i>{{ $parcel->deliveryMan->name }}</span>
                        @endif
                        @if($parcel->warehouse && $parcel->status->isAssignable())
                            <span class="ms-2 small text-secondary"><i class="bi bi-building me-1"></i>{{ $parcel->warehouse->name }}</span>
                        @endif
                    </div>
                    <div style="width:240px;height:64px"><x-barcode :code="$parcel->barcode" :height="60" /></div>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><i class="bi bi-person me-2 text-success"></i>Customer</div>
                        <div class="card-body">
                            <div class="fw-semibold fs-5">{{ $parcel->recipient_name }}</div>
                            <div class="mt-1">
                                <a href="tel:{{ Phone::international($parcel->recipient_phone) }}" class="text-decoration-none"><i class="bi bi-telephone me-1"></i>{{ $parcel->recipient_phone }}</a>
                                @if($parcel->recipient_alt_phone)
                                    <span class="text-secondary mx-1">·</span>
                                    <a href="tel:{{ Phone::international($parcel->recipient_alt_phone) }}" class="text-decoration-none">{{ $parcel->recipient_alt_phone }}</a>
                                @endif
                            </div>
                            <address class="mt-2 mb-0 text-secondary">
                                {{ $parcel->delivery_address }}<br>
                                {{ collect([$parcel->city, $parcel->district, $parcel->postal_code])->filter()->implode(', ') }}
                            </address>
                            @if($parcel->special_instructions)
                                <div class="alert alert-warning small mt-3 mb-0 py-2"><i class="bi bi-info-circle me-1"></i>{{ $parcel->special_instructions }}</div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><i class="bi bi-cash-coin me-2 text-success"></i>Payment</div>
                        <div class="card-body">
                            <dl class="row small mb-0">
                                <dt class="col-6 fw-normal text-secondary">Method</dt><dd class="col-6 text-end">{{ $parcel->payment_method->label() }}</dd>
                                <dt class="col-6 fw-normal text-secondary">Total</dt><dd class="col-6 text-end fw-semibold">{{ Money::format($parcel->total_amount) }}</dd>
                                <dt class="col-6 fw-normal text-secondary">COD to collect</dt><dd class="col-6 text-end">{{ Money::format($parcel->cod_amount) }}</dd>
                                <dt class="col-6 fw-normal text-secondary">Paid</dt><dd class="col-6 text-end">{{ Money::format($parcel->amount_paid) }}</dd>
                                <dt class="col-6 fw-normal text-secondary">Balance</dt><dd class="col-6 text-end fw-semibold">{{ Money::format($parcel->balanceDue()) }}</dd>
                                <dt class="col-6 fw-normal text-secondary">Status</dt><dd class="col-6 text-end mb-0"><x-status-badge :status="$parcel->payment_status" /></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-bag me-2 text-success"></i>Products</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Product</th><th class="text-end">Unit Price</th><th class="text-end">Qty</th><th class="text-end">Line Total</th></tr></thead>
                        <tbody>
                        @foreach($parcel->items as $item)
                            <tr>
                                <td><span class="fw-medium">{{ $item->product_name }}</span> @if($item->sku)<span class="small text-secondary">· {{ $item->sku }}</span>@endif</td>
                                <td class="text-end">{{ Money::format($item->unit_price) }}</td>
                                <td class="text-end">{{ $item->quantity }}</td>
                                <td class="text-end">{{ Money::format($item->line_total) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot class="small">
                            <tr><td colspan="3" class="text-end text-secondary">Subtotal</td><td class="text-end">{{ Money::format($parcel->subtotal) }}</td></tr>
                            <tr><td colspan="3" class="text-end text-secondary">Delivery fee</td><td class="text-end">{{ Money::format($parcel->delivery_fee) }}</td></tr>
                            @if((float) $parcel->discount > 0)
                                <tr><td colspan="3" class="text-end text-secondary">Discount</td><td class="text-end">− {{ Money::format($parcel->discount) }}</td></tr>
                            @endif
                            <tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="text-end">{{ Money::format($parcel->total_amount) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            @if($parcel->attempts->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header"><i class="bi bi-truck me-2 text-success"></i>Delivery Attempts</div>
                    <ul class="list-group list-group-flush">
                        @foreach($parcel->attempts as $attempt)
                            <li class="list-group-item d-flex justify-content-between gap-3">
                                <div>
                                    <span class="fw-medium">#{{ $attempt->attempt_number }} · {{ $attempt->outcome->label() }}</span>
                                    @if($attempt->failure_reason)<span class="text-danger small">— {{ $attempt->failure_reason->label() }}</span>@endif
                                    <div class="small text-secondary">{{ $attempt->deliveryMan?->name }} @if($attempt->notes)· {{ $attempt->notes }}@endif</div>
                                </div>
                                <span class="small text-secondary text-nowrap">{{ $attempt->attempted_at->local()->format('d M, H:i') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($parcel->payments->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header"><i class="bi bi-wallet2 me-2 text-success"></i>Payments Received</div>
                    <ul class="list-group list-group-flush">
                        @foreach($parcel->payments as $payment)
                            <li class="list-group-item d-flex justify-content-between gap-3">
                                <div>
                                    <span class="fw-medium">{{ Money::format($payment->amount) }}</span>
                                    <span class="small text-secondary">· {{ $payment->method->label() }} @if($payment->reference)· {{ $payment->reference }}@endif</span>
                                    <div class="small text-secondary">{{ $payment->collector?->name }}</div>
                                </div>
                                <span class="small text-secondary text-nowrap">{{ $payment->received_at->local()->format('d M, H:i') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($parcel->status->canTransitionTo(ParcelStatus::Cancelled) && $parcel->payments->isEmpty())
                <div class="card border-danger-subtle">
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.parcels.cancel', $parcel) }}" class="row g-2 align-items-end" data-confirm="Cancel parcel {{ $parcel->tracking_number }}? Stock will be returned." data-confirm-danger>
                            @csrf
                            <div class="col-md">
                                <label for="reason" class="form-label small text-danger mb-1">Cancel this parcel</label>
                                <input id="reason" name="reason" class="form-control form-control-sm @error('reason') is-invalid @enderror" placeholder="Reason for cancelling" required maxlength="500">
                                @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-auto"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle me-1"></i>Cancel Parcel</button></div>
                        </form>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-xl-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-clock-history me-2 text-success"></i>Parcel History</div>
                <div class="card-body">
                    <ul class="timeline">
                        @foreach($timeline as $event)
                            <li>
                                <span class="dot"><i class="bi {{ $event['icon'] }}"></i></span>
                                <div class="fw-semibold">{{ $event['title'] }}</div>
                                <div class="small text-secondary">
                                    {{ $event['at']->local()->format('d M Y, H:i') }}
                                    @if($event['user'])· {{ $event['user'] }}@endif
                                    @if($event['location'])· {{ $event['location'] }}@endif
                                </div>
                                @if($event['notes'])<div class="small">{{ $event['notes'] }}</div>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
