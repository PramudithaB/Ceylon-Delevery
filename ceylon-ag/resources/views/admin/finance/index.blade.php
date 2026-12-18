@php use App\Support\Money; @endphp
<x-admin-layout title="Finance" subtitle="Money collected from customers, and money received by the company from riders">
    @include('admin.finance.partials.tabs')
    <x-filter-bar :action="route('admin.finance.index')" dates="period" :period="$period"
                  search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Rider, SET- number or reference" search-label="Search payments">
        <div class="filter-field">
            <label for="f-rider" class="form-label">Rider</label>
            <select id="f-rider" name="rider" class="form-select form-select-sm" data-autosubmit>
                <option value="">All riders</option>
                @foreach($riderOptions as $r)<option value="{{ $r->id }}" @selected((int) ($filters['rider'] ?? 0) === $r->id)>{{ $r->name }}</option>@endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="f-status" class="form-label">Payment status</label>
            <select id="f-status" name="status" class="form-select form-select-sm" data-autosubmit>
                <option value="">All</option>
                <option value="received" @selected(($filters['status'] ?? '') === 'received')>Received</option>
                <option value="voided" @selected(($filters['status'] ?? '') === 'voided')>Cancelled</option>
            </select>
        </div>
    </x-filter-bar>

    {{-- The two income figures --}}
    <div class="row g-3 mb-2">
        <div class="col-md-6">
            <div class="income-figure main">
                <div class="label"><i class="bi bi-safe2 me-1"></i>Collected Income · {{ $period->label() }}</div>
                <div class="value">{{ Money::format($collectedIncome) }}</div>
                <div class="hint">Money Admin received from riders ({{ $collectedCount }} {{ Str::plural('payment', $collectedCount) }}). This is the company's income.</div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="income-figure">
                <div class="label"><i class="bi bi-cash-stack me-1"></i>Actual Income · {{ $period->label() }}</div>
                <div class="value">{{ Money::format($actualIncome) }}</div>
                <div class="hint">COD riders collected from customers for delivered parcels ({{ $actualCount }} {{ Str::plural('parcel', $actualCount) }}).</div>
            </div>
        </div>
    </div>
    <p class="small text-secondary mb-4">
        Riders still have <strong class="text-danger">{{ Money::format($outstanding) }}</strong> to hand over.
        @if($attention['verify'])<a href="{{ route('admin.finance.collections.index', ['status' => 'pending_verification']) }}" class="ms-2"><i class="bi bi-patch-question me-1"></i>{{ $attention['verify'] }} customer {{ Str::plural('payment', $attention['verify']) }} to verify</a>@endif
        @if($attention['differences'])<a href="{{ route('admin.finance.collections.index', ['review' => 'pending']) }}" class="ms-2"><i class="bi bi-exclamation-triangle me-1"></i>{{ $attention['differences'] }} {{ Str::plural('difference', $attention['differences']) }} to review</a>@endif
    </p>

    @include('admin.finance.partials.handover-form')

    {{-- Transaction history --}}
    <div class="card mt-4" id="history">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <span class="fw-semibold"><i class="bi bi-clock-history me-1"></i>Transaction history · {{ $period->label() }}</span>
            <span class="small text-secondary">{{ number_format($transactions->total()) }} {{ Str::plural('payment', $transactions->total()) }} · received {{ Money::format($historyTotal) }}</span>
        </div>

        @if($transactions->isEmpty())
            <div class="empty-state"><i class="bi bi-receipt"></i>No payments from riders {{ $filters ? 'match these filters' : 'in this period' }}.</div>
        @else
            @include('admin.partials.bulk-bar', ['form' => 'bulk-cancel-form', 'noun' => 'payment', 'name' => 'settlements', 'verb' => 'Cancel selected', 'modal' => 'bulk-cancel'])
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small" data-bulk-table="bulk-cancel-form">
                    <thead><tr>
                        <th class="records-check"><input type="checkbox" class="form-check-input" data-select-all aria-label="Select all payments on this page"></th>
                        <th>Date</th><th>Rider</th><th class="text-end">COD collected</th><th class="text-end">Amount received</th><th class="text-end">Remaining balance</th><th>Method</th><th>Status</th><th>Recorded by</th><th class="text-end">Actions</th>
                    </tr></thead>
                    <tbody>
                    @foreach($transactions as $s)
                        @php $st = $s->paymentStatus(); @endphp
                        <tr @class(['text-secondary' => $s->isVoided()])>
                            <td class="records-check">@unless($s->isVoided())<input type="checkbox" class="form-check-input" data-bulk-item value="{{ $s->id }}" data-label="{{ $s->reference }} · {{ $s->rider->name }} · {{ Money::format($s->amount) }}" aria-label="Select {{ $s->reference }}">@endunless</td>
                            <td class="text-nowrap">{{ $s->received_at->local()->format('d M Y') }}<div class="text-secondary">{{ $s->received_at->local()->format('h:i A') }}</div>@if($s->for_date)<div class="text-secondary" title="Delivery date this money is for">for {{ $s->for_date->format('d M') }}</div>@endif</td>
                            <td><a href="{{ route('admin.finance.riders.show', $s->rider_id) }}" class="fw-semibold text-decoration-none">{{ $s->rider->name }}</a><div class="text-secondary font-monospace">{{ $s->reference }}</div></td>
                            <td class="text-end text-nowrap">{{ Money::format(Money::fromCents($collectedUpTo[$s->id])) }}</td>
                            <td @class(['text-end text-nowrap fw-bold', 'text-decoration-line-through' => $s->isVoided()])>{{ Money::format($s->amount) }}</td>
                            <td class="text-end text-nowrap">{{ Money::format(max(0, (float) $s->balance_after)) }}</td>
                            <td>{{ $s->payment_method->label() }}@if($s->payment_reference)<div class="text-secondary font-monospace">{{ $s->payment_reference }}</div>@endif</td>
                            <td><span class="badge rounded-pill text-bg-{{ $st['color'] }}">{{ $st['label'] }}</span>
                                @if($s->isVoided())<div class="text-secondary" title="{{ $s->void_reason }}">by {{ $s->voider?->name }}</div>@endif</td>
                            <td>{{ $s->receiver->name }}<div class="text-secondary">{{ $s->created_at->local()->format('d M, h:i A') }}</div></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.finance.settlements.show', $s) }}" class="btn btn-light border btn-sm" title="View details"><i class="bi bi-eye"></i><span class="visually-hidden">View {{ $s->reference }}</span></a>
                                @unless($s->isVoided())@include('admin.finance.partials.cancel-handover', ['s' => $s])@endunless
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($transactions->hasPages())<div class="card-footer bg-white">{{ $transactions->fragment('history')->links() }}</div>@endif

            <form method="POST" action="{{ route('admin.finance.settlements.bulk-void') }}" id="bulk-cancel-form" class="d-none">@csrf<input type="hidden" name="expected" value="0"></form>
            <div class="modal fade" id="bulk-cancel" tabindex="-1" aria-labelledby="bulk-cancel-title" aria-hidden="true">
                <div class="modal-dialog"><div class="modal-content">
                    <div class="modal-header"><h2 class="modal-title fs-5 text-danger" id="bulk-cancel-title">Cancel <span data-bulk="count"></span>?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        <ul class="small mb-2" data-bulk="list"></ul>
                        <p class="small text-secondary">Each payment stops counting in Collected Income and the rider owes that amount again. They stay in the history, marked Cancelled, with your name, the time and the reason.</p>
                        <label class="form-label small" for="bulk-cancel-reason">Reason</label>
                        <input id="bulk-cancel-reason" name="reason" form="bulk-cancel-form" minlength="3" maxlength="255" class="form-control form-control-sm mb-3" required>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" form="bulk-cancel-form" id="bulk-cancel-sure" required><label class="form-check-label small" for="bulk-cancel-sure">Yes, cancel these payments</label></div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep them</button><button type="submit" form="bulk-cancel-form" class="btn btn-danger" data-bulk="submit">Cancel payments</button></div>
                </div></div>
            </div>
        @endif
    </div>
</x-admin-layout>
