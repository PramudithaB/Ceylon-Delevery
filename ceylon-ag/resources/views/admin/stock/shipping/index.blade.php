<x-admin-layout title="Shipping" subtitle="Parcels out for delivery, waiting for their outcome">
    <x-slot:actions>
        <a href="{{ route('admin.warehouse.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-upc-scan me-1"></i>In Warehouse</a>
    </x-slot:actions>

    @include('admin.stock.partials.record-filters', ['route' => 'admin.shipping.index', 'dateLabel' => 'Shipped'])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card label="In Shipping" :value="number_format($units->total())" icon="bi-truck" color="primary" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Returned" :value="number_format($counts['returned'])" icon="bi-arrow-return-left" color="danger" :href="route('admin.returned.index')" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Rescheduled" :value="number_format($counts['rescheduled'])" icon="bi-calendar-event" color="warning" :href="route('admin.rescheduled.index')" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Successfully Delivered" :value="number_format($counts['delivered'])" icon="bi-check2-circle" color="success" :href="route('admin.delivered.index')" /></div>
    </div>

    {{-- Returned / Rescheduled scanning: choose a mode once, then scan parcel after parcel --}}
    @include('admin.stock.partials.scan-modes', [
        'url' => route('admin.shipping.scan'),
        'key' => 'ceylon-ag:shipping-scan-mode',
        'heading' => 'Scan parcels back from delivery',
        'only' => 'Only parcels in Shipping can be scanned here.',
        'modes' => [
            'returned' => ['Returned', 'bi-arrow-return-left', 'danger', 'Returned mode is on', 'Scan each returned parcel'],
            'rescheduled' => ['Rescheduled', 'bi-calendar-event', 'warning', 'Rescheduled mode is on', 'Scan each rescheduled parcel'],
        ],
    ])

    {{-- Delivered: select the parcels the Delivery Man confirmed, then Mark as Delivered --}}
    <form method="POST" action="{{ route('admin.shipping.deliver') }}" id="deliver-form" class="d-none">
        @csrf
        <input type="hidden" name="expected" value="0">
        @foreach(collect($filters)->only(['q', 'city', 'from', 'to']) as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
    </form>

    <div class="card">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <span><i class="bi bi-truck me-1"></i>Shipping <span class="small text-secondary ms-1"><span id="records-count">{{ number_format($units->total()) }}</span> {{ Str::plural('parcel', $units->total()) }}</span></span>
            @if($units->isNotEmpty())
                <div class="d-flex align-items-center gap-2">
                    <span class="small text-secondary" id="selected-count" aria-live="polite">None selected</span>
                    <button type="button" class="btn btn-success btn-sm" id="mark-delivered" disabled data-bs-toggle="modal" data-bs-target="#deliver-confirm">
                        <i class="bi bi-check2-circle me-1"></i>Mark as Delivered
                    </button>
                </div>
            @endif
        </div>
        @if($units->isEmpty())
            <div class="empty-state">
                <i class="bi bi-truck"></i>
                @if($filters)
                    No Shipping records match.
                @else
                    Nothing in Shipping. Scan labels on <a href="{{ route('admin.warehouse.index') }}">In Warehouse</a> to move them here.
                @endif
            </div>
        @else
            @include('admin.stock.partials.order-records', ['mode' => 'shipping'])
            @if($units->hasPages())<div class="card-footer bg-white">{{ $units->links() }}</div>@endif
        @endif
    </div>

    <div class="modal fade" id="deliver-confirm" tabindex="-1" aria-labelledby="deliver-confirm-title" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5 text-success" id="deliver-confirm-title"><i class="bi bi-check2-circle me-1"></i>Mark <span data-field="count"></span> as Delivered?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Only the <strong data-field="count"></strong> you selected will be marked Delivered (COD <strong data-field="cod"></strong>).</p>
                    <ul class="small text-secondary mb-0">
                        <li>Confirm only parcels the Delivery Man has delivered.</li>
                        <li>They move to Successfully Delivered with your name and the time, and count in the delivered COD total.</li>
                        <li>If any of them is no longer in Shipping, nothing is changed.</li>
                    </ul>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="deliver-form" class="btn btn-success" id="deliver-submit"><i class="bi bi-check2-circle me-1"></i>Mark as Delivered</button>
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
