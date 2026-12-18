@php
    use App\Enums\ImportBatchStatus;
    use App\Enums\ImportRowStatus;
    use App\Services\Stock\Import\ImportFields;
    $editable = $batch->status->isEditable();
    $fields = ['product_name', 'sku', 'variant', 'batch_number', 'reference_number', 'received_date', 'notes'];
@endphp
<x-admin-layout :title="$batch->batch_code" :subtitle="$batch->source->label().($batch->original_filename ? ' · '.$batch->original_filename : '').' · by '.$batch->creator?->name">
    <x-slot:actions>
        <a href="{{ route('admin.stock-imports.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>All uploads</a>
    </x-slot:actions>

    @if($batch->error_message)<div class="alert alert-danger">{{ $batch->error_message }}</div>@endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><x-stat-card label="Records" :value="number_format($batch->total_rows)" icon="bi-list-ol" color="secondary" /></div>
        <div class="col-6 col-md-3"><x-stat-card label="Valid" :value="number_format($batch->valid_rows)" icon="bi-check-circle" color="success" :href="route('admin.stock-imports.show', [$batch, 'tab' => 'rows', 'rows' => 'valid'])" /></div>
        <div class="col-6 col-md-3"><x-stat-card label="Invalid" :value="number_format($batch->invalid_rows)" icon="bi-x-circle" color="danger" :href="route('admin.stock-imports.show', [$batch, 'tab' => 'rows', 'rows' => 'invalid'])" /></div>
        <div class="col-6 col-md-3"><x-stat-card label="Excluded" :value="number_format($batch->excluded_rows)" icon="bi-slash-circle" color="secondary" :href="route('admin.stock-imports.show', [$batch, 'tab' => 'rows', 'rows' => 'excluded'])" /></div>
    </div>

    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-2">
            <x-status-badge :status="$batch->status" class="fs-6" />
            <div class="small text-secondary me-auto">
                @switch($batch->status)
                    @case(ImportBatchStatus::Draft)
                        @if($batch->invalid_rows)
                            Fix or exclude the {{ $batch->invalid_rows }} invalid {{ Str::plural('row', $batch->invalid_rows) }} before saving.
                        @else
                            Add at least one valid row.
                        @endif
                        @break
                    @case(ImportBatchStatus::Validated)
                        All records checked. Saving registers {{ number_format($batch->total_units) }} {{ Str::plural('item', $batch->total_units) }}, each with its own Item ID, Waybill ID and barcode, then opens label printing.
                        @break
                    @case(ImportBatchStatus::Cancelled)
                        This upload was cancelled. No items were registered.
                        @break
                    @case(ImportBatchStatus::Processing)
                        Saving items in the background. Label printing opens by itself when it is done.
                        @break
                    @case(ImportBatchStatus::PendingPrint)
                        {{ number_format($batch->units_created) }} items saved {{ $batch->processed_at?->local()->format('d M Y, H:i') }}; {{ number_format($unprinted) }} still need labels. Items show In Warehouse only after printing is confirmed.
                        @break
                    @case(ImportBatchStatus::Printing)
                        A label sheet is open. Print it, then confirm. {{ number_format($unprinted) }} labels not yet confirmed.
                        @break
                    @case(ImportBatchStatus::PrintFailed)
                        A print failed. {{ number_format($unprinted) }} labels need printing again.
                        @break
                    @case(ImportBatchStatus::Printed)
                        All labels printed {{ $batch->printed_at?->local()->format('d M Y, H:i') }} by {{ $batch->printer?->name }}.
                        The items are <a href="{{ route('admin.warehouse.index', ['batch' => $batch->batch_code]) }}">In Warehouse</a>.
                        @break
                    @case(ImportBatchStatus::Failed)
                        Saving failed. No items were registered; you can upload the file again.
                        @break
                    @default
                        {{ $batch->status->label() }}
                @endswitch
            </div>
            @if($editable)
                @if($batch->invalid_rows)
                    <form method="POST" action="{{ route('admin.stock-imports.exclude-invalid', $batch) }}" data-confirm="Exclude all {{ $batch->invalid_rows }} invalid records? They will not be registered." data-confirm-danger>
                        @csrf<button class="btn btn-outline-danger btn-sm"><i class="bi bi-slash-circle me-1"></i>Exclude invalid rows</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.stock-imports.cancel', $batch) }}" data-confirm="Cancel this upload? No items will be registered." data-confirm-danger>
                    @csrf<button class="btn btn-outline-secondary btn-sm">Cancel upload</button>
                </form>
                <form method="POST" action="{{ route('admin.stock-imports.save', $batch) }}" x-data="{ sending: false }"
                      data-confirm="Save {{ number_format($batch->total_units) }} items? Each gets a permanent Item ID, Waybill ID and barcode, and this upload can no longer be edited." data-confirm-ok="Save items" @submit="sending = true">
                    @csrf
                    <button class="btn btn-ceylon btn-sm" @disabled($batch->status !== ImportBatchStatus::Validated) :disabled="sending"
                            @if($batch->status !== ImportBatchStatus::Validated) title="Fix or exclude invalid records first" @endif>
                        <span x-show="! sending"><i class="bi bi-save me-1"></i>Save and print labels</span>
                        <span x-show="sending" x-cloak><span class="spinner-border spinner-border-sm me-1"></span>Saving…</span>
                    </button>
                </form>
            @endif
            @if($batch->status->needsPrinting())
                @if($openJob = $batch->printJobs->firstWhere('status', \App\Enums\PrintJobStatus::Printing))
                    <a href="{{ route('admin.stock-print-jobs.show', $openJob) }}" class="btn btn-ceylon btn-sm"><i class="bi bi-printer me-1"></i>Continue {{ $openJob->job_code }}</a>
                @else
                    <form method="POST" action="{{ route('admin.stock-imports.print', $batch) }}">
                        @csrf
                        @php $next = min($unprinted, config('stock.max_labels_per_job')); @endphp
                        <button class="btn btn-ceylon btn-sm text-nowrap"><i class="bi bi-printer me-1"></i>Print {{ number_format($next) }} labels (4 × 6 in)</button>
                    </form>
                @endif
            @endif
            @if($batch->units_created > 0)
                <a href="{{ route('admin.stock-imports.labels', [$batch, 'print' => 1]) }}" target="_blank" class="btn btn-outline-ceylon btn-sm text-nowrap"
                   title="All labels of this batch with the print dialog. Printing marks nothing as printed.">
                    <i class="bi bi-printer me-1"></i>Print Labels
                </a>
                <a href="{{ route('admin.stock-imports.labels-pdf', $batch) }}" class="btn btn-outline-ceylon btn-sm text-nowrap" download
                   title="All {{ number_format($batch->units_created) }} labels of this batch in one PDF. Downloading marks nothing as printed.">
                    <i class="bi bi-file-earmark-pdf me-1"></i>Download PDF
                </a>
                @if($batch->isOrders())<a href="{{ route('admin.bulk-history.show', $batch) }}" class="btn btn-link btn-sm text-nowrap">Batch history</a>@endif
            @endif
            @if($batch->status === ImportBatchStatus::Printed)
                <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#reprint"><i class="bi bi-printer me-1"></i>Reprint labels</button>
            @endif
        </div>
        @if($batch->status === ImportBatchStatus::Printed)
            <form method="POST" action="{{ route('admin.stock-imports.reprint', $batch) }}" class="collapse card-body border-top" id="reprint">
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small mb-1" for="reprint-units">Item IDs (blank = all {{ number_format($batch->units_created) }})</label>
                        <input id="reprint-units" name="unit_codes" maxlength="20000" class="form-control form-control-sm font-monospace" placeholder="ITEM-000012, ITEM-000013">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-1" for="reprint-reason">Reason</label>
                        <input id="reprint-reason" name="reason" required maxlength="255" class="form-control form-control-sm" placeholder="Label damaged">
                    </div>
                    <div class="col-md-2"><button class="btn btn-ceylon btn-sm w-100">Reprint</button></div>
                </div>
            </form>
        @endif
        @if($batch->status === ImportBatchStatus::Processing)
            <div class="card-body border-top" x-data="batchProgress('{{ route('admin.stock-imports.progress', $batch) }}', {{ $batch->total_units }})" x-init="poll()">
                <div class="d-flex justify-content-between small mb-1">
                    <span>Registering items…</span><span><span x-text="created.toLocaleString()">0</span> / {{ number_format($batch->total_units) }}</span>
                </div>
                <div class="progress" style="height:.75rem"><div class="progress-bar progress-bar-striped progress-bar-animated bg-success" :style="`width:${percent}%`"></div></div>
                <form method="POST" action="{{ route('admin.stock-imports.print', $batch) }}" id="auto-print" class="d-none">@csrf</form>
                <div class="small text-secondary mt-1" x-show="stale" x-cloak>
                    No progress for a while. Is the queue worker running? (<code>php artisan queue:work</code>)
                </div>
            </div>
        @endif
    </div>

    @if($batch->printJobs->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header bg-white fw-semibold small"><i class="bi bi-clock-history me-1"></i>Print history</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 small">
                    <thead class="table-light text-secondary"><tr><th>Job</th><th>Type</th><th class="text-end">Labels</th><th>Size</th><th>Opened</th><th>Result</th><th>Confirmed by</th></tr></thead>
                    <tbody>
                    @foreach($batch->printJobs as $job)
                        <tr>
                            <td><a href="{{ route('admin.stock-print-jobs.show', $job) }}" class="font-monospace">{{ $job->job_code }}</a></td>
                            <td>{{ $job->type === 'reprint' ? 'Reprint' : 'First print' }}</td>
                            <td class="text-end">{{ number_format($job->labels_confirmed ?? $job->units_count) }}</td>
                            <td>{{ $job->sizeLabel() }}</td>
                            <td class="text-nowrap">{{ $job->opened_at->local()->format('d M, H:i') }} · {{ $job->opener->name }}</td>
                            <td><x-status-badge :status="$job->status" />@if($job->notes && $job->type === 'initial') <span class="text-secondary">{{ $job->notes }}</span>@endif</td>
                            <td class="text-nowrap">{{ $job->confirmer ? $job->confirmer->name.' · '.$job->confirmed_at->local()->format('d M, H:i') : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($batch->units_created > 0)
        <ul class="nav nav-tabs mb-3">
            <li class="nav-item"><a href="{{ route('admin.stock-imports.show', $batch) }}" @class(['nav-link', 'active' => $tab === 'units'])><i class="bi bi-upc me-1"></i>Items <span class="badge text-bg-light">{{ number_format($batch->units_created) }}</span></a></li>
            <li class="nav-item"><a href="{{ route('admin.stock-imports.show', [$batch, 'tab' => 'rows']) }}" @class(['nav-link', 'active' => $tab === 'rows'])><i class="bi bi-table me-1"></i>Uploaded records <span class="badge text-bg-light">{{ number_format($batch->total_rows) }}</span></a></li>
        </ul>
    @endif

    @if($tab === 'units')
        @php $unprinted = $batch->units()->whereIn('status', ['saved_pending_print', 'print_failed'])->pluck('id'); @endphp
        <div class="card">
            @if($unprinted->isNotEmpty())
                <div class="card-header d-flex flex-wrap gap-2 align-items-center bg-white">
                    <span class="small text-secondary me-auto">{{ number_format($unprinted->count()) }} {{ Str::plural('item', $unprinted->count()) }} not printed yet. Entered by mistake? Delete them before printing.</span>
                    <x-confirm-action :action="route('admin.stock-units.bulk-destroy')" title="Delete {{ number_format($unprinted->count()) }} unprinted {{ Str::plural('item', $unprinted->count()) }} from {{ $batch->batch_code }}?" button="Delete all unprinted" color="danger" icon="bi-trash3" confirm="Delete" outline>
                        They leave the lists; their codes and history stay in the audit log and their order numbers can be entered again. Printed items are not touched.
                        <x-slot:fields>
                            @foreach($unprinted as $id)<input type="hidden" name="units[]" value="{{ $id }}">@endforeach
                            <input type="hidden" name="expected" value="{{ $unprinted->count() }}">
                            <input type="hidden" name="confirm" value="1">
                            <label class="form-label small mt-3 mb-1">Reason (optional)</label><input name="reason" maxlength="255" class="form-control form-control-sm">
                        </x-slot:fields>
                    </x-confirm-action>
                </div>
            @endif
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light small text-secondary">
                    <tr><th>Item ID</th><th>Waybill ID</th><th>Barcode</th><th>Product</th><th>Batch / lot</th><th>Reference</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></tr>
                    </thead>
                    <tbody class="small">
                    @foreach($units as $unit)
                        <tr>
                            <td><a href="{{ route('admin.stock-units.show', $unit) }}" class="font-monospace">{{ $unit->unit_code }}</a></td>
                            <td class="font-monospace">{{ $unit->waybill_code }}</td>
                            <td class="font-monospace">{{ $unit->barcode }}</td>
                            <td>{{ $unit->title() }}@if($unit->isOrder())<div class="text-secondary">{{ $unit->city }}</div>@endif</td>
                            <td>{{ $unit->batch_number ?? '—' }}</td>
                            <td>{{ $unit->reference_number ?? '—' }}</td>
                            <td><x-status-badge :status="$unit->status" /></td>
                            <td class="text-end">
                                @if(in_array($unit->status, [\App\Enums\StockUnitStatus::SavedPendingPrint, \App\Enums\StockUnitStatus::PrintFailed], true))
                                    <x-confirm-action :action="route('admin.stock-units.destroy', $unit)" method="DELETE" title="Delete {{ $unit->unit_code }}?" button="Delete" color="danger" icon="bi-trash3" confirm="Delete" size="sm" outline>
                                        {{ $unit->unit_code }}{{ $unit->order_number ? ' (order '.$unit->order_number.')' : '' }} has not been printed. It leaves the lists; its history stays in the audit log.
                                        <x-slot:fields><input type="hidden" name="confirm" value="{{ $unit->unit_code }}"><label class="form-label small mt-3 mb-1">Reason (optional)</label><input name="reason" maxlength="255" class="form-control form-control-sm"></x-slot:fields>
                                    </x-confirm-action>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($units->hasPages())<div class="card-footer bg-white">{{ $units->links() }}</div>@endif
        </div>
    @else

    <div class="d-flex gap-2 overflow-auto pb-2 mb-2">
        <a href="{{ route('admin.stock-imports.show', [$batch, 'tab' => 'rows']) }}" @class(['btn btn-sm text-nowrap', 'btn-ceylon' => ! $filter, 'btn-light border' => $filter])>All rows</a>
        @foreach([ImportRowStatus::Invalid, ImportRowStatus::Valid, ImportRowStatus::Excluded] as $s)
            <a href="{{ route('admin.stock-imports.show', [$batch, 'tab' => 'rows', 'rows' => $s->value]) }}" @class(['btn btn-sm text-nowrap', 'btn-ceylon' => $filter === $s, 'btn-light border' => $filter !== $s])>{{ $s->label() }}</a>
        @endforeach
    </div>

    <div class="card">
        @if($batch->isOrders())
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 import-preview">
                <thead class="table-light small text-secondary">
                <tr><th>Row</th><th>Status</th><th>Order Number</th><th>Customer</th><th>Address</th><th>City</th><th>Phone</th><th class="text-end">COD (Rs)</th><th>Problems</th></tr>
                </thead>
                <tbody>
                @forelse($rows as $row)
                    @php $d = $row->details ?? $row->input ?? []; $err = $row->errors ?? []; @endphp
                    <tr @class(['table-danger' => $row->status === ImportRowStatus::Invalid])>
                        <td class="text-secondary">{{ $row->row_number }}</td>
                        <td><x-status-badge :status="$row->status" /></td>
                        <td class="font-monospace">{{ $d['order_number'] ?? '—' }}</td>
                        <td>{{ $d['customer_name'] ?? '—' }}</td>
                        <td class="small" style="max-width:18rem">{{ Str::limit($d['address'] ?? '', 80) ?: '—' }}</td>
                        <td>{{ $d['city'] ?? '—' }}</td>
                        <td class="text-nowrap">{{ $d['phone'] ?? '—' }}</td>
                        <td class="text-end">{{ isset($d['cod_amount']) ? number_format((float) $d['cod_amount'], 2) : '—' }}</td>
                        <td class="small">@foreach($err as $message)<div class="text-danger">{{ $message }}</div>@endforeach</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-secondary py-4">No rows here.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 import-preview">
                <thead class="table-light small text-secondary">
                <tr>
                    <th>Row</th><th>Status</th><th>Product</th><th>Variant</th><th>Batch / lot</th><th>Reference</th><th>Date</th><th>Notes</th><th>Problems</th>
                    @if($editable)<th></th>@endif
                </tr>
                </thead>
                <tbody>
                @forelse($rows as $row)
                    @php $err = $row->errors ?? []; @endphp
                    <tr @class(['table-danger' => $row->status === ImportRowStatus::Invalid, 'text-secondary opacity-75' => $row->status === ImportRowStatus::Excluded])>
                        <td class="text-secondary">{{ $row->row_number }}@if($row->edited)<i class="bi bi-pencil-fill ms-1 small" title="Corrected by hand"></i>@endif</td>
                        <td><x-status-badge :status="$row->status" /></td>
                        <td @class(['text-danger fw-semibold' => isset($err['product_name']) || isset($err['sku'])])>
                            {{ $row->product_name ?? ($row->input['product_name'] ?? '—') }}
                            @if($row->sku ?? $row->input['sku'] ?? null)<div class="small text-secondary">{{ $row->sku ?? $row->input['sku'] }}</div>@endif
                        </td>
                        <td @class(['text-danger fw-semibold' => isset($err['variant'])])>{{ $row->variant ?? ($row->input['variant'] ?? '—') }}</td>
                        <td @class(['text-danger fw-semibold' => isset($err['batch_number'])])>{{ $row->batch_number ?? ($row->input['batch_number'] ?? '—') }}</td>
                        <td @class(['text-danger fw-semibold' => isset($err['reference_number'])])>{{ $row->reference_number ?? '—' }}</td>
                        <td @class(['text-nowrap', 'text-danger fw-semibold' => isset($err['received_date'])])>{{ $row->received_date?->local()->format('d M Y') ?? ($row->input['received_date'] ?? '—') }}</td>
                        <td class="small text-secondary" style="max-width:12rem">{{ Str::limit($row->notes ?? ($row->input['notes'] ?? ''), 60) ?: '—' }}</td>
                        <td class="small" style="min-width:14rem">
                            @foreach($err as $message)<div class="text-danger"><i class="bi bi-x-circle me-1"></i>{{ $message }}</div>@endforeach
                            @foreach($row->warnings ?? [] as $message)<div class="text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>{{ $message }}</div>@endforeach
                        </td>
                        @if($editable)
                            <td class="text-nowrap text-end">
                                <button class="btn btn-light border btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#edit-{{ $row->id }}" aria-label="Edit row {{ $row->row_number }}"><i class="bi bi-pencil"></i></button>
                                <form method="POST" action="{{ route('admin.stock-imports.rows.toggle', [$batch, $row]) }}" class="d-inline">
                                    @csrf
                                    <button class="btn btn-light border btn-sm" title="{{ $row->status === ImportRowStatus::Excluded ? 'Include again' : 'Exclude' }}">
                                        <i class="bi {{ $row->status === ImportRowStatus::Excluded ? 'bi-arrow-counterclockwise' : 'bi-slash-circle' }}"></i>
                                    </button>
                                </form>
                            </td>
                        @endif
                    </tr>
                    @if($editable)
                        <tr class="collapse" id="edit-{{ $row->id }}">
                            <td colspan="12" class="bg-light">
                                <form method="POST" action="{{ route('admin.stock-imports.rows.update', [$batch, $row]) }}" class="row g-2 p-2">
                                    @csrf @method('PATCH')
                                    @foreach($fields as $field)
                                        <div class="col-6 col-md-3 col-xl-2">
                                            <label class="form-label small mb-0">{{ ImportFields::label($field) }}</label>
                                            @if($field === 'product_name')
                                                <select name="product_name" class="form-select form-select-sm">
                                                    <option value="">—</option>
                                                    @foreach($products as $p)
                                                        <option value="{{ $p->name }}" @selected(mb_strtolower($row->input['product_name'] ?? '') === mb_strtolower($p->name))>{{ $p->name }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <input name="{{ $field }}" value="{{ $row->input[$field] ?? '' }}" @class(['form-control form-control-sm', 'is-invalid' => isset($err[$field])])>
                                            @endif
                                        </div>
                                    @endforeach
                                    <div class="col-12 col-xl-2 d-flex align-items-end"><button class="btn btn-ceylon btn-sm w-100">Save and re-check</button></div>
                                </form>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="12" class="text-center text-secondary py-4">No rows here.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @endif
        @if($rows->hasPages())<div class="card-footer bg-white">{{ $rows->links() }}</div>@endif
    </div>
    @endif

    @push('scripts')
    <script>
        function batchProgress(url, total) {
            return {
                created: 0, percent: 0, stale: false, last: -1, since: Date.now(),
                async poll() {
                    try {
                        const r = await fetch(url, { headers: { Accept: 'application/json' } });
                        if (! r.ok) throw new Error(r.status);   // keep trying; never reload on an error
                        const p = await r.json();
                        // Saved: open label printing straight away, like a small upload does.
                        if (p.status === 'saved_pending_print' && document.getElementById('auto-print')) { document.getElementById('auto-print').submit(); return; }
                        if (p.status && p.status !== 'processing') { window.location.reload(); return; }
                        if (p.created !== this.last) { this.last = p.created; this.since = Date.now(); }
                        this.created = p.created; this.percent = p.percent;
                        this.stale = Date.now() - this.since > 30000;
                    } catch (e) {
                        this.stale = Date.now() - this.since > 30000;
                    }
                    setTimeout(() => this.poll(), 2000);
                },
            };
        }
    </script>
    @endpush
</x-admin-layout>
