<x-admin-layout title="In Warehouse" subtitle="Orders whose label printing an Admin confirmed. Choose a rider, then scan labels to send them out with that rider.">
    <x-slot:actions>
        <a href="{{ route('admin.warehouse.scan') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-camera me-1"></i>Check a label</a>
        <a href="{{ route('admin.shipping.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-truck me-1"></i>Shipping <span class="badge text-bg-light border">{{ number_format($shippingCount) }}</span></a>
        <a href="{{ route('admin.order-entry.create') }}" class="btn btn-ceylon btn-sm"><i class="bi bi-table me-1"></i>Bulk Order Entry</a>
    </x-slot:actions>

    @include('admin.stock.partials.record-filters', ['route' => 'admin.warehouse.index', 'dateLabel' => 'Confirmed'])

    {{-- Scan to ship: a USB scanner types the code and presses Enter --}}
    <div class="card mb-3 scan-hero" id="ship-scan" data-url="{{ route('admin.warehouse.ship') }}" data-rider-key="ceylon-ag:warehouse-rider">
        <div class="card-body">
            <div class="row g-3 align-items-start">
                <div class="col-12 col-xl-7">
                    <form method="POST" action="{{ route('admin.warehouse.ship') }}" id="ship-form" autocomplete="off">
                        @csrf
                        <label class="form-label fw-semibold mb-1" for="rider-select"><span class="badge rounded-pill text-bg-dark me-1">1</span>Rider</label>
                        @if($riders->isEmpty())
                            <div class="alert alert-warning small mb-2">
                                <i class="bi bi-exclamation-triangle me-1"></i>No active, approved riders. Approve or activate one on <a href="{{ route('admin.riders.index') }}">Riders</a> before sending parcels out.
                            </div>
                        @endif
                        <select id="rider-select" name="rider_id" class="form-select form-select-lg mb-2 rider-select" required @disabled($riders->isEmpty())>
                            <option value="">Choose the rider taking these parcels…</option>
                            @foreach($riders as $rider)
                                <option value="{{ $rider->id }}" data-name="{{ $rider->name }}">{{ $rider->name }}{{ $rider->phone ? ' · '.$rider->phone : '' }} · {{ $rider->out }} out now</option>
                            @endforeach
                        </select>
                        <label class="form-label fw-semibold mb-1" for="ship-code">
                            <span class="badge rounded-pill text-bg-dark me-1">2</span>Scan to Shipping
                            <span class="badge rounded-pill text-bg-secondary ms-1 align-middle" id="scanner-ready">Choose a rider</span>
                        </label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-white"><i class="bi bi-upc"></i></span>
                            <input type="text" id="ship-code" name="code" class="form-control font-monospace" inputmode="text"
                                   placeholder="Choose a rider first" maxlength="64" spellcheck="false" disabled>
                            <button class="btn btn-ceylon px-4" id="ship-submit" disabled><i class="bi bi-truck me-1"></i>Ship</button>
                        </div>
                        <div class="small text-secondary mt-1" id="rider-label">Each scan moves one In Warehouse parcel to Shipping and assigns it to the chosen rider. The rider stays chosen until you change it.</div>
                    </form>
                    <div class="ship-result mt-3 d-none" id="ship-result" role="status" aria-live="assertive"></div>
                </div>
                <div class="col-12 col-xl-5">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-semibold text-secondary">This session</span>
                        <span class="small"><span class="badge text-bg-success" id="ship-ok-count">0 shipped</span> <span class="badge text-bg-danger" id="ship-bad-count">0 refused</span></span>
                    </div>
                    <ul class="list-group ship-log small" id="ship-log">
                        <li class="list-group-item text-secondary ship-log-empty">Scanned labels appear here.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    @if($notice)
        <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i>{{ $notice }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-building me-1"></i>In Warehouse</span>
            <span class="small text-secondary"><span id="records-count">{{ number_format($units->total()) }}</span> {{ Str::plural('record', $units->total()) }}</span>
        </div>
        @if($units->isEmpty())
            <div class="empty-state">
                <i class="bi bi-building"></i>
                @if($filters)
                    No In Warehouse records match.
                @else
                    Nothing is In Warehouse. Records appear here after their labels are printed and the print is confirmed.
                    <div class="mt-2"><a href="{{ route('admin.order-entry.create') }}">Bulk Order Entry</a></div>
                @endif
            </div>
        @else
            @include('admin.stock.partials.order-records', ['mode' => 'warehouse'])
            @if($units->hasPages())<div class="card-footer bg-white">{{ $units->links() }}</div>@endif
        @endif
    </div>
</x-admin-layout>
