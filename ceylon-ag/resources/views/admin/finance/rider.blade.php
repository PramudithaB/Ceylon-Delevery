@php use App\Support\Money; @endphp
<x-admin-layout :title="$rider->name.' · Financial history'" subtitle="COD collected from customers, handed over to the office, and what is still owed">
    <x-slot:actions>
        @if($rider->isDeliveryMan())
        <a href="{{ route('admin.riders.show', $rider) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-person-badge me-1"></i>Rider profile</a>
        @endif
        <a href="{{ route('admin.finance.reports', ['type' => 'delivered', 'rider' => $rider->id] + $period->query()) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-graph-up me-1"></i>Report</a>
    </x-slot:actions>
    @include('admin.finance.partials.tabs')
    @include('admin.finance.partials.period', ['route' => 'admin.finance.riders.show', 'routeParams' => ['rider' => $rider->id], 'clear' => route('admin.finance.riders.show', $rider)])

    <div class="card mb-3 rider-owes-banner">
        <div class="card-body d-flex flex-wrap gap-3 align-items-center">
            <div class="me-auto">
                <div class="small text-secondary">Owes the office now</div>
                <div @class(['display-6 fw-bold', 'text-danger' => $money['balance_cents'] > 0, 'text-success' => $money['balance_cents'] <= 0])>{{ Money::format($money['balance']) }}</div>
            </div>
            <div class="small text-secondary">
                Cash COD collected {{ Money::format($money['held_all']) }}
                @if((float) $money['adjustments_all'] != 0) + adjustments {{ Money::format($money['adjustments_all']) }}@endif
                − handed over {{ Money::format($money['settled_all']) }}
                <div>LankaQR, bank and card payments go to the company's account, so the rider doesn't owe them.</div>
            </div>
        </div>
    </div>

    @if($rider->isDeliveryMan())
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.finance.index', ['rider' => $rider->id]) }}#rider-payment" class="btn btn-ceylon"><i class="bi bi-safe2 me-1"></i>Record money received</a>
        <a href="{{ route('admin.reconciliation.index', ['rider' => $rider->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-clipboard-check me-1"></i>Reconcile today's parcels</a>
    </div>
    @endif

    <h2 class="section-title mt-4">History</h2>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl"><x-stat-card label="COD collected" :value="Money::format($money['collected'])" icon="bi-cash-stack" /></div>
        <div class="col-6 col-xl"><x-stat-card label="Handed over" :value="Money::format($money['settled'])" icon="bi-box-arrow-in-down" color="info" /></div>
        <div class="col-6 col-xl"><x-stat-card label="Handovers" :value="number_format($money['handovers']).($money['cancelled'] ? ' (+'.$money['cancelled'].' cancelled)' : '')" icon="bi-receipt" /></div>
        <div class="col-6 col-xl"><x-stat-card label="COD of delivered ({{ $money['delivered'] }})" :value="Money::format($money['expected'])" icon="bi-box-seam" color="secondary" /></div>
        <div class="col-12 col-xl"><x-stat-card label="Differences" :value="Money::format($money['differences'])" icon="bi-exclamation-triangle" color="warning" /></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-wallet2 me-1"></i>By payment method</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead><tr><th>Method</th><th class="text-end">Collected</th><th class="text-end">Handed over</th></tr></thead>
                        <tbody>
                        @forelse($methods as $m)
                            <tr><td>{{ $m['label'] }}</td><td class="text-end text-nowrap">{{ Money::format(Money::fromCents($m['collected'])) }}</td><td class="text-end text-nowrap">{{ Money::format(Money::fromCents($m['handed'])) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-secondary py-3">Nothing in this period.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-calendar3 me-1"></i>Daily collections</div>
                <div class="table-responsive daily-scroll">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead><tr><th>Day</th><th class="text-end">Parcels</th><th class="text-end">Collected</th></tr></thead>
                        <tbody>
                        @forelse($dailyCollections as $d)
                            <tr><td class="text-nowrap">{{ \Carbon\Carbon::parse($d->day)->format('D d M Y') }}</td><td class="text-end">{{ $d->n }}</td><td class="text-end text-nowrap">{{ Money::format($d->total) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-secondary py-3">No collections in this period.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-calendar-check me-1"></i>Daily handovers</div>
                <div class="table-responsive daily-scroll">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead><tr><th>Day</th><th class="text-end">Handovers</th><th class="text-end">Received</th></tr></thead>
                        <tbody>
                        @forelse($dailyHandovers as $d)
                            <tr><td class="text-nowrap">{{ \Carbon\Carbon::parse($d->day)->format('D d M Y') }}</td><td class="text-end">{{ $d->n }}</td><td class="text-end text-nowrap">{{ Money::format($d->total) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-secondary py-3">No handovers in this period.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><i class="bi bi-box-arrow-in-down me-1"></i>Handover transactions</div>
        @if($settlements->isEmpty())
            <div class="empty-state py-4"><i class="bi bi-box-arrow-in-down"></i>No handovers in this period.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead><tr><th>Reference</th><th>Handover date</th><th class="text-end">Amount</th><th>Method</th><th class="text-end">Owed before → after</th><th>Received by</th><th>Recorded</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach($settlements as $s)
                        <tr @class(['text-secondary' => $s->isVoided()])>
                            <td class="font-monospace"><a href="{{ route('admin.finance.settlements.show', $s) }}">{{ $s->reference }}</a></td>
                            <td class="text-nowrap">{{ $s->received_at->local()->format('d M Y, h:i A') }}</td>
                            <td @class(['text-end text-nowrap fw-semibold', 'text-decoration-line-through' => $s->isVoided()])>{{ Money::format($s->amount) }}</td>
                            <td>{{ $s->payment_method->label() }}@if($s->payment_reference)<div class="text-secondary font-monospace">{{ $s->payment_reference }}</div>@endif</td>
                            <td class="text-end text-nowrap">{{ Money::format($s->balance_before) }} → {{ Money::format($s->balance_after) }}</td>
                            <td>{{ $s->receiver->name }}</td>
                            <td class="text-nowrap">{{ $s->created_at->local()->format('d M Y, h:i A') }}</td>
                            <td><span @class(['badge rounded-pill', 'text-bg-success' => ! $s->isVoided(), 'text-bg-secondary' => $s->isVoided()])>{{ $s->statusLabel() }}</span>
                                @if($s->isVoided())<div class="text-secondary">{{ $s->voider?->name }}: {{ $s->void_reason }}</div>@endif</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.finance.settlements.show', $s) }}" class="btn btn-light border btn-sm" title="Receipt"><i class="bi bi-receipt"></i><span class="visually-hidden">Receipt</span></a>
                                @unless($s->isVoided())@include('admin.finance.partials.cancel-handover', ['s' => $s])@endunless
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header"><i class="bi bi-cash-stack me-1"></i>COD collections</div>
                @if($collections->isEmpty())
                    <div class="empty-state py-4"><i class="bi bi-cash-stack"></i>No collections in this period.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead><tr><th>Parcel</th><th>Collected</th><th class="text-end">Expected</th><th class="text-end">Collected</th><th>Method</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                            @foreach($collections as $c)
                                <tr>
                                    <td class="font-monospace text-nowrap"><a href="{{ route('admin.assignments.history', $c->unit?->unit_code ?? 'missing') }}">{{ $c->unit?->unit_code }}</a><div class="text-secondary">{{ $c->unit?->customer_name }}</div></td>
                                    <td class="text-nowrap">{{ $c->collected_at->local()->format('d M, h:i A') }}</td>
                                    <td class="text-end text-nowrap">{{ Money::format($c->expected_amount) }}</td>
                                    <td class="text-end text-nowrap fw-semibold">{{ Money::format($c->collected_amount) }}@if($c->hasDifference())<div @class(['small', 'text-danger' => (float) $c->difference < 0, 'text-success' => (float) $c->difference > 0])>{{ Money::format($c->difference) }} · {{ $c->review_status }}</div>@endif</td>
                                    <td>{{ $c->payment_method->label() }}@if($c->payment_reference)<div class="text-secondary font-monospace">{{ $c->payment_reference }}</div>@endif</td>
                                    <td><x-status-badge :status="$c->status" /></td>
                                    <td>@include('admin.finance.partials.collection-actions', ['c' => $c])</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($collections->hasPages())<div class="card-footer bg-white">{{ $collections->links() }}</div>@endif
                @endif
            </div>
        </div>
        <div class="col-xl-4">
            @if($rider->isDeliveryMan())
            <form method="POST" action="{{ route('admin.finance.adjustments.store') }}" class="card mb-3" data-confirm="Record this adjustment? It changes what the rider owes and is kept in the history.">
                @csrf
                <input type="hidden" name="rider_id" value="{{ $rider->id }}">
                <div class="card-header"><i class="bi bi-sliders me-1"></i>Adjustment</div>
                <div class="card-body row g-2">
                    <div class="col-6"><label for="a-dir" class="form-label small mb-1">Type</label><select id="a-dir" name="direction" class="form-select form-select-sm" required><option value="charge">Owes more</option><option value="credit">Owes less</option></select></div>
                    <div class="col-6"><label for="a-amount" class="form-label small mb-1">Amount (Rs)</label><input id="a-amount" name="amount" type="number" step="0.01" min="0.01" class="form-control form-control-sm" required></div>
                    <div class="col-12"><label for="a-reason" class="form-label small mb-1">Reason</label><input id="a-reason" name="reason" maxlength="255" class="form-control form-control-sm" required></div>
                </div>
                <div class="card-footer bg-white text-end"><button class="btn btn-outline-secondary btn-sm">Record adjustment</button></div>
            </form>
            @endif
            <div class="card">
                <div class="card-header"><i class="bi bi-sliders me-1"></i>Adjustments</div>
                <ul class="list-group list-group-flush small">
                    @forelse($adjustments as $a)
                        <li class="list-group-item d-flex gap-2 align-items-center">
                            <div class="me-auto min-w-0"><span class="fw-semibold">{{ $a->typeLabel() }}</span>{{ $a->unit ? ' · '.$a->unit->unit_code : '' }}
                                <div class="text-secondary">{{ $a->created_at->local()->format('d M Y, h:i A') }} · {{ $a->creator->name }} · {{ $a->reason }}</div></div>
                            <span class="fw-bold text-nowrap">{{ Money::format($a->amount) }}</span>
                            @if($a->type !== \App\Models\RiderAdjustment::REVERSAL && ! $a->reversal)
                                <x-confirm-action :action="route('admin.finance.adjustments.reverse', $a)" title="Reverse adjustment?" button="Reverse" color="secondary" icon="bi-arrow-counterclockwise">
                                    An opposite entry of {{ Money::format(Money::fromCents(-Money::toCents($a->amount))) }} is added. Both stay in the history.
                                    <x-slot:fields><label class="form-label small mt-3 mb-1">Reason</label><input name="reason" maxlength="255" class="form-control form-control-sm" required></x-slot:fields>
                                </x-confirm-action>
                            @elseif($a->reversal)
                                <span class="badge text-bg-light border">Reversed</span>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-secondary text-center py-3">No adjustments in this period.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-admin-layout>
