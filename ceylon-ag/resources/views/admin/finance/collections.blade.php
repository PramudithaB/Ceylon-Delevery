@php use App\Support\Money; use App\Enums\CollectionStatus; use App\Enums\CollectionMethod; @endphp
<x-admin-layout title="COD Collections" subtitle="What customers paid for delivered parcels">
    @include('admin.finance.partials.tabs')
    <x-filter-bar :action="route('admin.finance.collections.index')" dates="period" :period="$period" date-label="Collected"
                  search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Order, Waybill, Item ID or payment ref">
        <div class="filter-field">
            <label for="f-rider" class="form-label">Rider</label>
            <select id="f-rider" name="rider" class="form-select form-select-sm" data-autosubmit><option value="">All riders</option>@foreach($riders as $r)<option value="{{ $r->id }}" @selected((int) ($filters['rider'] ?? 0) === $r->id)>{{ $r->name }}</option>@endforeach</select>
        </div>
        <div class="filter-field">
            <label for="f-status" class="form-label">Status</label>
            <select id="f-status" name="status" class="form-select form-select-sm" data-autosubmit><option value="">Any status</option>@foreach(CollectionStatus::cases() as $s)<option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>@endforeach</select>
        </div>
        <div class="filter-field">
            <label for="f-method" class="form-label">Method</label>
            <select id="f-method" name="method" class="form-select form-select-sm" data-autosubmit><option value="">Any method</option>@foreach(CollectionMethod::cases() as $m)<option value="{{ $m->value }}" @selected(($filters['method'] ?? '') === $m->value)>{{ $m->label() }}</option>@endforeach</select>
        </div>
        <div class="filter-field">
            <label for="f-review" class="form-label">Difference</label>
            <select id="f-review" name="review" class="form-select form-select-sm" data-autosubmit><option value="">Any</option>@foreach(['pending' => 'To review', 'approved' => 'Accepted', 'rejected' => 'Charged to rider'] as $v => $l)<option value="{{ $v }}" @selected(($filters['review'] ?? '') === $v)>{{ $l }}</option>@endforeach</select>
        </div>
    </x-filter-bar>



    <div class="card">
        <div class="card-header d-flex justify-content-between"><span><i class="bi bi-cash-stack me-1"></i>Collections</span><span class="small text-secondary">{{ number_format($collections->total()) }}</span></div>
        @if($collections->isEmpty())
            <div class="empty-state"><i class="bi bi-cash-stack"></i>No collections match. Collections appear when riders mark parcels Delivered.</div>
        @else
            @include('admin.partials.bulk-bar', ['form' => 'collection-void-form', 'modal' => 'collection-void', 'noun' => 'collection', 'verb' => 'Void selected'])
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small" data-bulk-table="collection-void-form">
                    <thead><tr><th class="records-check"><input type="checkbox" class="form-check-input" data-select-all aria-label="Select all collections on this page"></th><th>Parcel</th><th>Rider</th><th>Collected</th><th class="text-end">Expected</th><th class="text-end">Collected</th><th>Method</th><th>Status</th><th>Recorded by</th><th></th></tr></thead>
                    <tbody>
                    @foreach($collections as $c)
                        <tr @class(['text-secondary' => ! $c->status->counts() && $c->status !== CollectionStatus::PendingVerification])>
                            <td class="records-check">@if($c->active_key)<input type="checkbox" class="form-check-input" data-bulk-item value="{{ $c->id }}" data-label="{{ $c->unit?->unit_code }} · {{ $c->rider?->name ?? 'Office' }} · {{ Money::format($c->collected_amount) }}" aria-label="Select collection for {{ $c->unit?->unit_code }}">@endif</td>
                            <td class="text-nowrap"><a href="{{ route('admin.assignments.history', $c->unit?->unit_code ?? 'missing') }}" class="font-monospace">{{ $c->unit?->unit_code }}</a><div class="text-secondary">{{ $c->unit?->order_number }} · {{ $c->unit?->customer_name }}</div></td>
                            <td>{{ $c->rider?->name ?? 'Office' }}</td>
                            <td class="text-nowrap">{{ $c->collected_at->local()->format('d M Y, h:i A') }}</td>
                            <td class="text-end text-nowrap">{{ Money::format($c->expected_amount) }}</td>
                            <td class="text-end text-nowrap fw-semibold">{{ Money::format($c->collected_amount) }}@if($c->hasDifference())<div @class(['small fw-normal', 'text-danger' => (float) $c->difference < 0, 'text-success' => (float) $c->difference > 0])>{{ Money::format($c->difference) }}{{ $c->review_status ? ' · '.['pending' => 'to review', 'approved' => 'accepted', 'rejected' => 'charged'][$c->review_status] : '' }}</div>@endif</td>
                            <td>{{ $c->payment_method->label() }}@if($c->payment_reference)<div class="text-secondary font-monospace">{{ $c->payment_reference }}</div>@endif</td>
                            <td><x-status-badge :status="$c->status" />
                                @if($c->verifier)<div class="text-secondary">{{ $c->verifier->name }}</div>@endif
                                @if($c->void_reason)<div class="text-secondary">{{ $c->void_reason }}</div>@endif</td>
                            <td>{{ $c->recorder->name }}</td>
                            <td>@include('admin.finance.partials.collection-actions', ['c' => $c])</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($collections->hasPages())<div class="card-footer bg-white">{{ $collections->links() }}</div>@endif
        @endif
    </div>

    <form method="POST" action="{{ route('admin.finance.collections.bulk-void') }}" id="collection-void-form" class="d-none">@csrf<input type="hidden" name="expected" value="0"></form>
    <div class="modal fade" id="collection-void" tabindex="-1" aria-labelledby="collection-void-title" aria-hidden="true">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header"><h2 class="modal-title fs-5 text-danger" id="collection-void-title">Void <span data-bulk="count"></span>?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <ul class="small font-monospace mb-2" data-bulk="list"></ul>
                <p class="small text-secondary">They stop counting in Actual Income and in what riders owe; any shortfall charges on them are reversed. They stay in the history, marked voided, with your name, the time and the reason.</p>
                <label class="form-label small" for="collection-void-reason">Reason</label>
                <input id="collection-void-reason" name="reason" form="collection-void-form" minlength="3" maxlength="255" class="form-control form-control-sm mb-3" required>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" form="collection-void-form" id="collection-void-sure" required><label class="form-check-label small" for="collection-void-sure">Yes, void these collections</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep them</button><button type="submit" form="collection-void-form" class="btn btn-danger" data-bulk="submit">Void</button></div>
        </div></div>
    </div>
</x-admin-layout>
