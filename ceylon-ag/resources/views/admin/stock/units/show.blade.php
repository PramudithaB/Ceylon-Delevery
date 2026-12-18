<x-admin-layout :title="$unit->unit_code" :subtitle="$unit->isOrder() ? $unit->title() : $unit->product->name.($unit->product->size ? ' · '.$unit->product->size : '')">
    <x-slot:actions>
        <a href="{{ route('admin.stock-units.lookup') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-upc-scan me-1"></i>Find another</a>
    </x-slot:actions>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-body text-center">
                    <x-barcode :code="$unit->barcode" :height="70" class="unit-barcode mx-auto" />
                    <div class="font-monospace fs-5 fw-semibold mt-2">{{ $unit->barcode }}</div>
                    <div class="mt-2"><x-status-badge :status="$unit->status" class="fs-6" /></div>
                </div>
            </div>
            <div class="card">
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Item ID</span><span class="font-monospace">{{ $unit->unit_code }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Waybill ID</span><span class="font-monospace">{{ $unit->waybill_code }}</span></li>
                    @if($unit->isOrder())
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Order Number</span><span class="font-monospace fw-semibold">{{ $unit->order_number }}</span></li>
                        <li class="list-group-item d-flex justify-content-between gap-3"><span class="text-secondary">Customer</span><span class="text-end">{{ $unit->customer_name }}</span></li>
                        <li class="list-group-item d-flex justify-content-between gap-3"><span class="text-secondary">Address</span><span class="text-end">{{ $unit->customer_address }}</span></li>
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">City</span><span class="fw-semibold">{{ $unit->city }}</span></li>
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Phone</span><span>{{ collect([$unit->customer_phone, $unit->customer_phone_2])->filter()->implode(' / ') }}</span></li>
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">COD Amount</span><span>Rs {{ number_format((float) $unit->cod_amount, 2) }}</span></li>
                        @if($unit->order_description)<li class="list-group-item d-flex justify-content-between gap-3"><span class="text-secondary">Order Description</span><span class="text-end">{{ $unit->order_description }}</span></li>@endif
                        @if($unit->remarks)<li class="list-group-item d-flex justify-content-between gap-3"><span class="text-secondary">Remarks</span><span class="text-end">{{ $unit->remarks }}</span></li>@endif
                    @else
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Product</span><span>{{ $unit->product->name }}{{ $unit->product->sku ? " ({$unit->product->sku})" : '' }}</span></li>
                    @endif
                    @if($unit->variant)<li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Variant</span><span>{{ $unit->variant }}</span></li>@endif
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Upload batch</span><a href="{{ route('admin.stock-imports.show', $unit->batch) }}" class="font-monospace">{{ $unit->batch->batch_code }}</a></li>
                    @unless($unit->isOrder())
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Batch / lot no.</span><span>{{ $unit->batch_number ?? '—' }}</span></li>
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Reference</span><span>{{ $unit->reference_number ?? '—' }}</span></li>
                    @endunless
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Registered date</span><span>{{ $unit->received_date->local()->format('d M Y') }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Labels printed</span><span>{{ $unit->print_count }}{{ $unit->printed_at ? ' · '.$unit->printed_at->local()->format('d M Y, H:i') : '' }}</span></li>
                    @if($unit->parcel)
                        <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Parcel</span><a href="{{ route('admin.parcels.show', $unit->parcel) }}" class="font-monospace">{{ $unit->parcel->tracking_number }}</a></li>
                    @endif
                </ul>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-header bg-white fw-semibold">History</div>
                <ul class="list-group list-group-flush">
                    @foreach($unit->movements->reverse() as $m)
                        <li class="list-group-item d-flex gap-3">
                            <i class="bi bi-arrow-right-circle text-success mt-1"></i>
                            <div class="flex-grow-1">
                                <div>
                                    @if($m->from_status)<x-status-badge :status="$m->from_status" /> <i class="bi bi-arrow-right small text-secondary"></i>@endif
                                    <x-status-badge :status="$m->to_status" />
                                </div>
                                <div class="small text-secondary mt-1">
                                    {{ $m->created_at->local()->format('d M Y, H:i') }} · {{ $m->user?->name ?? 'System' }} · {{ $m->source }}
                                    @if($m->notes) · {{ $m->notes }}@endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-admin-layout>
