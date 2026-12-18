@php use App\Support\Money; @endphp
<x-admin-layout title="Rider Handovers" subtitle="COD money riders hand over to the office: each handover is a separate transaction">
    @include('admin.finance.partials.tabs')

    @include('admin.finance.partials.handover-form')

    <h2 class="section-title mt-4">Handover history</h2>
    @include('admin.finance.partials.period', ['route' => 'admin.finance.settlements.index', 'keep' => $filters, 'clear' => route('admin.finance.settlements.index')])

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-4"><x-stat-card label="Received · {{ $period->label() }}" :value="Money::format($total)" icon="bi-box-arrow-in-down" color="info" /></div>
        <div class="col-6 col-lg-4"><x-stat-card label="Handovers" :value="number_format($count)" icon="bi-receipt" /></div>
        <div class="col-12 col-lg-4"><x-stat-card label="Cancelled" :value="number_format($cancelled)" icon="bi-slash-circle" color="secondary" :href="route('admin.finance.settlements.index', array_merge($period->query(), ['status' => 'voided']))" /></div>
    </div>

    <form method="GET" class="card mb-3">
        @foreach($period->query() as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="card-body row g-2 align-items-end">
            <div class="col-12 col-lg-3">
                <label for="hq" class="form-label small mb-1"><i class="bi bi-search me-1"></i>Search</label>
                <input type="search" id="hq" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="SET- number or payment reference">
            </div>
            <div class="col-6 col-lg-3">
                <label for="hr" class="form-label small mb-1">Rider</label>
                <select id="hr" name="rider" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All riders</option>@foreach($riders as $r)<option value="{{ $r->id }}" @selected((int) ($filters['rider'] ?? 0) === $r->id)>{{ $r->name }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-lg-2">
                <label for="hm" class="form-label small mb-1">Method</label>
                <select id="hm" name="method" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">Any method</option>@foreach($methods as $m)<option value="{{ $m->value }}" @selected(($filters['method'] ?? '') === $m->value)>{{ $m->label() }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-lg-2">
                <label for="hs" class="form-label small mb-1">Status</label>
                <select id="hs" name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">Any status</option><option value="received" @selected(($filters['status'] ?? '') === 'received')>Received</option><option value="voided" @selected(($filters['status'] ?? '') === 'voided')>Cancelled</option></select>
            </div>
            <div class="col-6 col-lg-2 d-flex gap-1">
                <button class="btn btn-ceylon btn-sm flex-grow-1">Find</button>
                @if($filters)<a href="{{ route('admin.finance.settlements.index', $period->query()) }}" class="btn btn-light border btn-sm" title="Clear filters"><i class="bi bi-x-lg"></i><span class="visually-hidden">Clear filters</span></a>@endif
            </div>
        </div>
    </form>

    <div class="card">
        <div class="card-header d-flex justify-content-between"><span><i class="bi bi-clock-history me-1"></i>Handovers · {{ $period->label() }}</span><span class="small text-secondary">{{ number_format($settlements->total()) }}</span></div>
        @if($settlements->isEmpty())
            <div class="empty-state"><i class="bi bi-box-arrow-in-down"></i>No handovers match. Record one with the form above.</div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead><tr><th>Reference</th><th>Handover date</th><th>Rider</th><th class="text-end">Amount</th><th>Method</th><th class="text-end">Owed before → after</th><th>Received by</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach($settlements as $s)
                        <tr @class(['text-secondary' => $s->isVoided()])>
                            <td class="font-monospace text-nowrap"><a href="{{ route('admin.finance.settlements.show', $s) }}">{{ $s->reference }}</a></td>
                            <td class="text-nowrap">{{ $s->received_at->local()->format('d M Y, h:i A') }}</td>
                            <td><a href="{{ route('admin.finance.riders.show', $s->rider_id) }}">{{ $s->rider->name }}</a></td>
                            <td @class(['text-end text-nowrap fw-semibold', 'text-decoration-line-through' => $s->isVoided()])>{{ Money::format($s->amount) }}</td>
                            <td>{{ $s->payment_method->label() }}@if($s->payment_reference)<div class="text-secondary font-monospace">{{ $s->payment_reference }}</div>@endif</td>
                            <td class="text-end text-nowrap">{{ Money::format($s->balance_before) }} → {{ Money::format($s->balance_after) }}</td>
                            <td>{{ $s->receiver->name }}</td>
                            <td>
                                <span @class(['badge rounded-pill', 'text-bg-success' => ! $s->isVoided(), 'text-bg-secondary' => $s->isVoided()])>{{ $s->statusLabel() }}</span>
                                @if($s->isVoided())<div class="text-secondary" title="{{ $s->void_reason }}">{{ $s->voider?->name }} · {{ $s->voided_at?->local()->format('d M, h:i A') }}</div>@endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.finance.settlements.show', $s) }}" class="btn btn-light border btn-sm" title="Open and print receipt"><i class="bi bi-receipt"></i><span class="visually-hidden">Open {{ $s->reference }}</span></a>
                                @unless($s->isVoided())
                                    @include('admin.finance.partials.cancel-handover', ['s' => $s])
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($settlements->hasPages())<div class="card-footer bg-white">{{ $settlements->links() }}</div>@endif
        @endif
    </div>
</x-admin-layout>
