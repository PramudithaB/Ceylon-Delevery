@php
    use App\Enums\ImportBatchStatus;
@endphp
<x-admin-layout title="Saved batches" subtitle="Orders saved together: labels, print confirmation, progress">
    <x-slot:actions>
        <a href="{{ route('admin.stock-units.lookup') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-upc-scan me-1"></i>Find item</a>
        <a href="{{ route('admin.order-entry.create') }}" class="btn btn-ceylon btn-sm"><i class="bi bi-table me-1"></i>Bulk Order Entry</a>
    </x-slot:actions>

    <x-filter-bar :action="route('admin.stock-imports.index')" dates="range" :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" date-label="Created"
                  :keep="array_filter(['status' => $status?->value])" />

    <div class="d-md-none mb-3">
        <a href="{{ route('admin.order-entry.create') }}" class="btn btn-ceylon w-100"><i class="bi bi-table me-1"></i>Bulk Order Entry</a>
    </div>

    <div class="d-flex gap-2 overflow-auto pb-2 mb-3">
        <a href="{{ route('admin.stock-imports.index', \Illuminate\Support\Arr::only($filters, ['from', 'to'])) }}" @class(['btn btn-sm text-nowrap', 'btn-ceylon' => ! $status, 'btn-light border' => $status])>
            All <span class="badge text-bg-light ms-1">{{ $counts->sum() }}</span>
        </a>
        @foreach(ImportBatchStatus::cases() as $s)
            @continue(! isset($counts[$s->value]) && $status !== $s)
            <a href="{{ route('admin.stock-imports.index', ['status' => $s->value] + \Illuminate\Support\Arr::only($filters, ['from', 'to'])) }}" @class(['btn btn-sm text-nowrap', 'btn-ceylon' => $status === $s, 'btn-light border' => $status !== $s])>
                {{ $s->label() }} <span class="badge text-bg-light ms-1">{{ $counts[$s->value] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <div class="card">
        @if($batches->isEmpty())
            <div class="card-body text-center py-5 text-secondary">
                <i class="bi bi-inboxes fs-1 d-block mb-2"></i>
                @if($filters)No batches match these filters.@else No batches yet. <a href="{{ route('admin.order-entry.create') }}">Paste your first orders</a>.@endif
            </div>
        @else
            @include('admin.partials.bulk-bar', ['form' => 'batch-delete-form', 'modal' => 'batch-delete', 'noun' => 'batch', 'name' => 'batches'])
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" data-bulk-table="batch-delete-form">
                    <thead class="table-light small text-secondary">
                    <tr>
                        <th class="records-check"><input type="checkbox" class="form-check-input" data-select-all aria-label="Select all batches on this page"></th>
                        <th>Upload</th><th>Source</th><th class="text-end">Valid records</th><th class="text-end">Items</th>
                        <th>Status</th><th>Created</th><th><span class="visually-hidden">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($batches as $batch)
                        @php $busy = in_array($batch->status, [ImportBatchStatus::Processing, ImportBatchStatus::Printing], true); @endphp
                        <tr>
                            <td class="records-check">@unless($busy || $batch->status === ImportBatchStatus::Cancelled)<input type="checkbox" class="form-check-input" data-bulk-item value="{{ $batch->id }}" data-history="{{ $batch->units_created ? 1 : 0 }}" data-label="{{ $batch->batch_code }} · {{ number_format($batch->units_created) }} {{ Str::plural('item', $batch->units_created) }}" aria-label="Select {{ $batch->batch_code }}">@endunless</td>
                            <td>
                                <a href="{{ route('admin.stock-imports.show', $batch) }}" class="fw-semibold font-monospace text-decoration-none">{{ $batch->batch_code }}</a>
                                @if($batch->original_filename)<div class="small text-secondary text-truncate" style="max-width:16rem">{{ $batch->original_filename }}</div>@endif
                            </td>
                            <td>{{ $batch->source->label() }}</td>
                            <td class="text-end">
                                {{ number_format($batch->valid_rows) }}<span class="text-secondary">/{{ number_format($batch->total_rows) }}</span>
                                @if($batch->invalid_rows)<div class="small text-danger">{{ $batch->invalid_rows }} invalid</div>@endif
                            </td>
                            <td class="text-end">{{ number_format($batch->units_created ?: $batch->total_units) }}</td>
                            <td><x-status-badge :status="$batch->status" /></td>
                            <td class="small text-nowrap">{{ $batch->created_at->local()->format('d M Y, H:i') }}<div class="text-secondary">{{ $batch->creator?->name }}</div></td>
                            <td class="text-end">
                                @unless($busy || $batch->status === ImportBatchStatus::Cancelled)
                                    <x-confirm-action :action="route('admin.stock-imports.bulk-destroy')" title="Delete batch {{ $batch->batch_code }}?" button="Delete" color="danger" icon="bi-trash3" confirm="Delete">
                                        @if($batch->units_created)
                                            Its {{ number_format($batch->units_created) }} {{ Str::plural('item', $batch->units_created) }} leave every list (their history stays) and the batch is marked Cancelled. Delivered items have their COD collection cancelled. If any item cannot be deleted, nothing is deleted.
                                        @else
                                            This batch never created any items, so it is removed permanently with its uploaded rows.
                                        @endif
                                        <x-slot:fields>
                                            <input type="hidden" name="batches[]" value="{{ $batch->id }}"><input type="hidden" name="expected" value="1"><input type="hidden" name="confirm" value="1">
                                            <label class="form-label small mt-3 mb-1">Reason {{ $batch->units_created ? '(required if riders handled its items)' : '(optional)' }}</label><input name="reason" maxlength="255" class="form-control form-control-sm">
                                        </x-slot:fields>
                                    </x-confirm-action>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">{{ $batches->links() }}</div>
        @endif
    </div>

    <form method="POST" action="{{ route('admin.stock-imports.bulk-destroy') }}" id="batch-delete-form" class="d-none">@csrf<input type="hidden" name="expected" value="0"></form>
    <div class="modal fade" id="batch-delete" tabindex="-1" aria-labelledby="batch-delete-title" aria-hidden="true">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header"><h2 class="modal-title fs-5 text-danger" id="batch-delete-title"><i class="bi bi-trash3 me-1"></i>Delete <span data-bulk="count"></span>?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <ul class="small font-monospace mb-2" data-bulk="list"></ul>
                <ul class="small text-secondary mb-3">
                    <li>Batches that never created items are removed permanently.</li>
                    <li>Batches with items: the items leave every list (history kept) and the batch is marked Cancelled.</li>
                    <li>If any item cannot be deleted, nothing is deleted.</li>
                </ul>
                <label class="form-label small" for="batch-reason">Reason <span data-bulk="hint">(optional)</span></label>
                <input id="batch-reason" name="reason" form="batch-delete-form" data-reason-when-history maxlength="255" class="form-control form-control-sm mb-3">
                <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" form="batch-delete-form" id="batch-sure" required><label class="form-check-label small" for="batch-sure">Yes, delete these batches</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep them</button><button type="submit" form="batch-delete-form" class="btn btn-danger" data-bulk="submit">Delete</button></div>
        </div></div>
    </div>
</x-admin-layout>
