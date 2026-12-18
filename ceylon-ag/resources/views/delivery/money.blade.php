@php use App\Support\Money; @endphp
<x-rider-layout title="My Money">
    @include('delivery.partials.period-chips', ['route' => 'delivery.money'])

    <div class="card mb-3 rider-balance">
        <div class="card-body">
            <div class="small text-secondary d-flex justify-content-between">I owe the office <span class="badge rounded-pill text-bg-{{ $status['color'] }}">{{ $status['label'] }}</span></div>
            <div class="display-6 fw-bold @if((float) $balance['balance'] > 0) text-danger @else text-success @endif">{{ Money::format($balance['balance']) }}</div>
            <div class="small text-secondary">Cash I collected {{ Money::format($balance['held']) }}
                @if((float) $balance['adjustments'] != 0) · adjustments {{ Money::format($balance['adjustments']) }}@endif
                · handed over {{ Money::format($balance['settled']) }}</div>
        </div>
    </div>
    <p class="small text-secondary">LankaQR, bank transfer and card payments go straight to the company, so they don't add to what you owe.</p>

    <div class="row g-2 mb-3 small">
        <div class="col-6"><div class="card"><div class="card-body py-2"><div class="text-secondary">Collected · {{ $period->label() }}</div><div class="fw-bold">{{ Money::format($periodCollected) }}</div></div></div></div>
        <div class="col-6"><div class="card"><div class="card-body py-2"><div class="text-secondary">Handed over · {{ $period->label() }}</div><div class="fw-bold">{{ Money::format($periodHanded) }}</div></div></div></div>
    </div>

    <h2 class="section-title">Collections</h2>
    @forelse($collections as $c)
        <div class="card mb-2"><div class="card-body py-2">
            <div class="d-flex justify-content-between gap-2">
                <span class="fw-semibold text-truncate">{{ $c->unit?->customer_name }}</span>
                <span class="fw-bold text-nowrap">{{ Money::format($c->collected_amount) }}</span>
            </div>
            <div class="d-flex justify-content-between gap-2 small text-secondary">
                <span class="text-truncate">{{ $c->unit?->unit_code }} · {{ $c->payment_method->label() }} · {{ $c->collected_at->local()->format('d M, h:i A') }}</span>
                <x-status-badge :status="$c->status" />
            </div>
            @if($c->review_status === 'pending' && $c->active_key)<div class="small text-warning-emphasis mt-1"><i class="bi bi-exclamation-triangle me-1"></i>Differs from COD by {{ Money::format($c->difference) }}: the office will review it.</div>@endif
        </div></div>
    @empty
        <div class="card mb-3"><div class="empty-state"><i class="bi bi-cash-stack"></i>No collections {{ $period->preset === 'all' ? 'yet' : 'in this period' }}.</div></div>
    @endforelse
    @if($collections->hasPages())<div class="mb-3">{{ $collections->links() }}</div>@endif

    <h2 class="section-title mt-3">Handed over to the office</h2>
    @forelse($settlements as $s)
        <div class="card mb-2"><div class="card-body py-2 d-flex justify-content-between gap-2">
            <div class="min-w-0"><div class="font-monospace small">{{ $s->reference }}</div><div class="small text-secondary">{{ $s->received_at->local()->format('d M Y, h:i A') }} · received by {{ $s->receiver->name }}</div></div>
            <div class="text-end"><div @class(['fw-bold text-nowrap', 'text-decoration-line-through text-secondary' => $s->isVoided()])>{{ Money::format($s->amount) }}</div>@if($s->isVoided())<span class="badge text-bg-secondary">Cancelled</span>@endif</div>
        </div></div>
    @empty
        <div class="card mb-3"><div class="empty-state"><i class="bi bi-box-arrow-in-down"></i>No handovers {{ $period->preset === 'all' ? 'yet' : 'in this period' }}.</div></div>
    @endforelse

    @if($adjustments->isNotEmpty())
        <h2 class="section-title mt-3">Adjustments</h2>
        @foreach($adjustments as $a)
            <div class="card mb-2"><div class="card-body py-2 d-flex justify-content-between gap-2 small">
                <div class="min-w-0"><div class="fw-semibold">{{ $a->typeLabel() }}{{ $a->unit ? ' · '.$a->unit->unit_code : '' }}</div><div class="text-secondary text-truncate">{{ $a->reason }}</div></div>
                <div class="fw-bold text-nowrap">{{ Money::format($a->amount) }}</div>
            </div></div>
        @endforeach
    @endif
</x-rider-layout>
