{{-- Returned, Rescheduled and Successfully Delivered: one layout, one status each --}}
@php use App\Support\Money; $delivered = $status === \App\Enums\StockUnitStatus::Delivered; @endphp
<x-admin-layout :title="$title" :subtitle="$subtitle">
    <x-slot:actions>
        <a href="{{ route('admin.shipping.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-truck me-1"></i>Shipping</a>
    </x-slot:actions>

    @include('admin.stock.partials.record-filters', ['route' => $route, 'dateLabel' => $delivered ? 'Delivered' : $title])

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card :label="$delivered ? 'Total delivered parcels' : 'Total '.strtolower($title)" :value="number_format($total)" :icon="$icon" :color="$status->color()" /></div>
        <div class="col-6 col-xl-3"><x-stat-card label="Today" :value="number_format($today)" icon="bi-calendar-check" :color="$status->color()" /></div>
        @if($delivered)
            <div class="col-12 col-sm-6 col-xl-3"><x-stat-card label="Delivered COD total" :value="Money::format($cod)" icon="bi-cash-stack" color="success" /></div>
        @endif
        @if($selected)
            <div class="col-12 col-sm-6 col-xl-3"><x-stat-card :label="'Selected · '.$selected['label']" :value="number_format($selected['count']).($delivered ? ' · '.Money::format($selected['cod']) : '')" icon="bi-funnel" color="info" /></div>
        @endif
    </div>

    @if($status === \App\Enums\StockUnitStatus::Rescheduled)
        @include('admin.stock.partials.scan-modes', [
            'url' => route('admin.rescheduled.scan'),
            'key' => 'ceylon-ag:rescheduled-scan-mode',
            'heading' => 'Scan rescheduled parcels',
            'only' => 'Only Rescheduled parcels can be scanned here.',
            'modes' => [
                'shipping' => ['To Shipping', 'bi-truck', 'primary', 'To Shipping mode is on', 'Scan each parcel going out for delivery again'],
                'returned' => ['Return', 'bi-arrow-return-left', 'danger', 'Return mode is on', 'Scan each parcel to return'],
            ],
        ])
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi {{ $icon }} me-1"></i>{{ $title }} <x-status-badge :status="$status" class="text-uppercase ms-1" /></span>
            <span class="small text-secondary"><span id="records-count">{{ number_format($units->total()) }}</span> {{ Str::plural('parcel', $units->total()) }}</span>
        </div>
        @if($units->isEmpty())
            <div class="empty-state">
                <i class="bi {{ $icon }}"></i>
                @if($filters)
                    No {{ $title }} parcels match.
                @elseif($delivered)
                    No delivered parcels yet. Select delivered parcels on <a href="{{ route('admin.shipping.index') }}">Shipping</a> and click Mark as Delivered.
                @else
                    No {{ strtolower($title) }} parcels. Scan them on <a href="{{ route('admin.shipping.index') }}">Shipping</a> in {{ $title }} mode.
                @endif
            </div>
        @else
            @include('admin.stock.partials.order-records', ['mode' => $status->value])
            @if($units->hasPages())<div class="card-footer bg-white">{{ $units->links() }}</div>@endif
        @endif
    </div>
</x-admin-layout>
