<x-admin-layout title="API request" :subtitle="$sync->client?->name.' · '.$sync->created_at->local()->format('d M Y, H:i:s')">
    @include('admin.api._tabs')

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card">
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Result</span><span><x-status-badge :status="$sync->status" /> {{ $sync->http_status }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Idempotency key</span><span class="font-monospace text-break text-end">{{ $sync->idempotency_key ?? '— (freed after an error)' }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Reference</span><span>{{ $sync->external_batch_reference ?? '—' }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Items / units</span><span>{{ $sync->items_count }} / {{ $sync->units_created }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">From IP</span><span>{{ $sync->ip_address ?? '—' }}</span></li>
                    @if($sync->batch)<li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Batch</span><a href="{{ route('admin.stock-imports.show', $sync->batch) }}" class="font-monospace">{{ $sync->batch->batch_code }}</a></li>@endif
                </ul>
                @if($sync->error_message)<div class="card-footer bg-white small text-danger">{{ $sync->error_message }}</div>@endif
            </div>
        </div>
        <div class="col-lg-8">
            @if($sync->items->isNotEmpty())
                <div class="card mb-3">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light text-secondary"><tr><th>External reference</th><th>SKU</th><th>Item result</th><th>Problem</th></tr></thead>
                            <tbody>
                            @foreach($sync->items as $item)
                                <tr>
                                    <td class="font-monospace">{{ $item->external_reference }}</td>
                                    <td>{{ $item->product_sku ?? '—' }}</td>
                                    <td>{{ str_replace('_', ' ', $item->status) }}</td>
                                    <td class="text-danger">{{ $item->error }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
            <div class="card mb-3"><div class="card-header bg-white small fw-semibold">Request</div>
                <pre class="card-body small mb-0 api-json">{{ json_encode($sync->request_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>
            <div class="card"><div class="card-header bg-white small fw-semibold">Response</div>
                <pre class="card-body small mb-0 api-json">{{ json_encode($sync->response_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>
        </div>
    </div>
</x-admin-layout>
