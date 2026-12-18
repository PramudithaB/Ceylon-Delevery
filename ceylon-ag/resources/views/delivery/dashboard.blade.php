@php use App\Support\Money; @endphp
<x-rider-layout title="My Dashboard">
    <p class="text-secondary small mb-2">{{ \App\Support\LocalTime::now()->format('l, d M Y') }}</p>

    <div class="row g-2 mb-3">
        <div class="col-6"><x-stat-card label="Assigned today" :value="$today['assigned']" icon="bi-calendar-plus" /></div>
        <div class="col-6"><x-stat-card label="To deliver now" :value="$today['pending']" icon="bi-truck" color="primary" :href="route('delivery.parcels.index')" /></div>
        <div class="col-4"><x-stat-card label="Delivered today" :value="$today['delivered']" icon="bi-check2-circle" :href="route('delivery.parcels.index', ['status' => 'delivered'])" /></div>
        <div class="col-4"><x-stat-card label="Returned today" :value="$today['returned']" icon="bi-arrow-return-left" color="danger" :href="route('delivery.parcels.index', ['status' => 'returned'])" /></div>
        <div class="col-4"><x-stat-card label="Rescheduled today" :value="$today['rescheduled']" icon="bi-calendar-event" color="warning" :href="route('delivery.parcels.index', ['status' => 'rescheduled'])" /></div>
    </div>

    <h2 class="section-title">Money</h2>
    <div class="row g-2 mb-3">
        <div class="col-12 col-sm-4"><x-stat-card label="COD to collect" :value="Money::format($toCollect)" icon="bi-receipt" color="primary" /></div>
        <div class="col-6 col-sm-4"><x-stat-card label="Collected today" :value="Money::format($collectedToday)" icon="bi-cash-stack" /></div>
        <div class="col-6 col-sm-4"><x-stat-card label="I owe the office" :value="Money::format($outstanding)" icon="bi-wallet2" :color="(float) $outstanding > 0 ? 'danger' : 'success'" :href="route('delivery.money')" /></div>
    </div>
    @if($awaitingToday)
        <div class="alert alert-warning small py-2"><i class="bi bi-hourglass-split me-1"></i>{{ $awaitingToday }} {{ Str::plural('payment', $awaitingToday) }} from today {{ $awaitingToday === 1 ? 'is' : 'are' }} waiting for the office to verify. They count as collected once verified.</div>
    @endif

    <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="section-title mb-0">Next to deliver</h2>
        <a href="{{ route('delivery.parcels.index') }}" class="small">All parcels</a>
    </div>
    @forelse($next as $unit)
        <x-rider-parcel-card :unit="$unit" class="mb-2" />
    @empty
        <div class="card"><div class="empty-state"><i class="bi bi-emoji-smile"></i>Nothing to deliver right now. Parcels the office assigns to you appear here.</div></div>
    @endforelse
</x-rider-layout>
