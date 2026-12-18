@php use App\Enums\ApiSyncStatus; @endphp
<x-admin-layout title="Item API" subtitle="Every request that sent items, accepted or not">
    @include('admin.api._tabs')

    <x-filter-bar :action="route('admin.api-syncs.index')" :collapsible="false">
        <div class="filter-field">
            <label class="form-label" for="f-client">Client</label>
            <select id="f-client" name="client" class="form-select form-select-sm" data-autosubmit>
                <option value="">All clients</option>
                @foreach($clients as $c)<option value="{{ $c->id }}" @selected(request('client') == $c->id)>{{ $c->name }}</option>@endforeach
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label" for="f-result">Result</label>
            <select id="f-result" name="status" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any result</option>
                @foreach(ApiSyncStatus::cases() as $s)<option value="{{ $s->value }}" @selected($status === $s)>{{ $s->label() }}</option>@endforeach
            </select>
        </div>
    </x-filter-bar>

    <div class="card">
        @if($syncs->isEmpty())
            <div class="card-body text-center text-secondary py-5">No API requests yet.</div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light text-secondary"><tr><th>Received</th><th>Client</th><th>Idempotency key</th><th>Reference</th><th class="text-end">Items</th><th>Result</th><th>Batch</th></tr></thead>
                    <tbody>
                    @foreach($syncs as $sync)
                        <tr>
                            <td class="text-nowrap"><a href="{{ route('admin.api-syncs.show', $sync) }}">{{ $sync->created_at->local()->format('d M Y, H:i:s') }}</a></td>
                            <td>{{ $sync->client?->name ?? '—' }}</td>
                            <td class="font-monospace text-truncate" style="max-width:14rem">{{ $sync->idempotency_key ?? '—' }}</td>
                            <td>{{ $sync->external_batch_reference ?? '—' }}</td>
                            <td class="text-end">{{ number_format($sync->items_count) }}</td>
                            <td><x-status-badge :status="$sync->status" /> <span class="text-secondary">{{ $sync->http_status }}</span></td>
                            <td>@if($sync->batch)<a href="{{ route('admin.stock-imports.show', $sync->batch) }}" class="font-monospace">{{ $sync->batch->batch_code }}</a>@else — @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($syncs->hasPages())<div class="card-footer bg-white">{{ $syncs->links() }}</div>@endif
        @endif
    </div>
</x-admin-layout>
