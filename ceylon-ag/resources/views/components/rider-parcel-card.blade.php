{{-- One parcel in the rider's lists: tap to open it. --}}
@props(['unit'])
<a href="{{ route('delivery.parcels.show', $unit) }}" class="card rider-parcel text-decoration-none text-body">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-2">
            <div class="min-w-0">
                <div class="fw-semibold text-truncate">{{ $unit->customer_name }}</div>
                <div class="small text-secondary text-truncate"><i class="bi bi-geo-alt me-1"></i>{{ $unit->city }}</div>
            </div>
            <x-status-badge :status="$unit->status" class="text-uppercase flex-shrink-0" />
        </div>
        <div class="d-flex justify-content-between align-items-end mt-2 small">
            <span class="font-monospace text-secondary">{{ $unit->unit_code }} · {{ $unit->order_number }}</span>
            <span class="fw-bold fs-6 text-nowrap">{{ \App\Support\Money::format($unit->cod_amount) }}</span>
        </div>
    </div>
</a>
