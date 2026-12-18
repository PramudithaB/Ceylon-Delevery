<x-admin-layout title="Bulk Order Entry" subtitle="Copy orders in Excel, paste them here, check and save them all at once">
    <x-slot:actions>
        <a href="{{ route('admin.stock-imports.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-clock-history me-1"></i>Saved batches</a>
    </x-slot:actions>

    <div id="order-entry" class="order-entry"
         data-check-url="{{ route('admin.order-entry.check') }}"
         data-cities-url="{{ route('admin.order-entry.cities') }}"
         data-store-url="{{ route('admin.order-entry.store') }}"
         data-part-url="{{ route('admin.order-entry.part') }}"
         data-part-rows="{{ $partRows }}"
         data-key="{{ $idempotencyKey }}"
         data-max-rows="{{ $maxRows }}">

        <script type="application/json" id="order-entry-config">{!! json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

        {{-- How to paste --}}
        <div class="card paste-hint mb-3">
            <div class="card-body d-flex flex-column flex-lg-row gap-3 align-items-lg-center">
                <div class="paste-hint-icon"><i class="bi bi-clipboard2-plus"></i></div>
                <div class="flex-grow-1">
                    <div class="fw-semibold mb-1">Paste Data from Excel</div>
                    <ol class="paste-steps mb-1">
                        <li>In Excel, select the order rows and columns, then press <kbd>Ctrl</kbd>+<kbd>C</kbd> (<kbd>⌘</kbd>+<kbd>C</kbd> on Mac).</li>
                        <li>Click the first cell under <strong>Order Number</strong> below and press <kbd>Ctrl</kbd>+<kbd>V</kbd>. Paste as many times as you like: each paste is added after the rows already here.</li>
                        <li>Check the cities suggested from each address, fix anything marked red, then <strong>Save All Orders</strong>.</li>
                    </ol>
                    <div class="small text-secondary">
                        Columns must be in this order: {{ collect($fields)->pluck(0)->implode(' · ') }}. A header row is skipped automatically.
                        Up to {{ number_format($maxRows) }} orders in one save. Rows are kept in this browser until they are saved. No file upload needed.
                    </div>
                </div>
                <div class="step-flow flex-lg-column align-items-lg-stretch text-nowrap">
                    <span>1 Paste and check</span>
                    <span>2 Save: Item ID, Waybill ID, barcode</span>
                    <span>3 Print 4 × 6 labels and confirm</span>
                </div>
            </div>
        </div>

        <div id="oe-alert" class="alert d-none" role="alert"></div>

        {{-- Toolbar and summary --}}
        <div class="card oe-card">
            <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <div class="oe-summary d-flex flex-wrap gap-2" aria-live="polite">
                    <span class="badge rounded-pill text-bg-light border" data-summary="orders">0 orders</span>
                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis d-none" data-summary="valid"></span>
                    <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis d-none" data-summary="invalid"></span>
                    <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis d-none" data-summary="unchecked"></span>
                    <span class="badge rounded-pill text-bg-light border d-none" data-summary="cod"></span>
                    <span class="small text-secondary align-self-center"><i class="bi bi-clipboard2-plus me-1"></i>Next paste: row <span data-next-paste>1</span></span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-action="add-rows"><i class="bi bi-plus-lg me-1"></i>Add 10 rows</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-action="clear-all"><i class="bi bi-eraser me-1"></i>Clear table</button>
                    <button type="button" class="btn btn-sm btn-outline-ceylon" data-action="check"><i class="bi bi-check2-square me-1"></i>Check orders</button>
                    <button type="button" class="btn btn-sm btn-ceylon px-3" data-action="save"><i class="bi bi-cloud-check me-1"></i>Save All Orders</button>
                </div>
            </div>

            <div class="oe-scroll" id="oe-scroll">
                <table class="oe-grid" id="oe-grid" aria-label="Orders to save. Paste from Excel into the first cell.">
                    <thead>
                    <tr>
                        <th class="oe-num" scope="col">#</th>
                        @foreach($fields as $key => [$label, $required])
                            <th scope="col" class="oe-col-{{ $key }}">{{ $label }}@if($required)<span class="text-danger"> *</span>@endif</th>
                        @endforeach
                        <th class="oe-act" scope="col"><span class="visually-hidden">Clear row</span></th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>

            <div class="card-footer bg-white small text-secondary d-flex flex-wrap gap-3 justify-content-between">
                <span><i class="bi bi-geo-alt text-success me-1"></i><span class="oe-legend-suggested">Green city</span> = suggested from the address. Click a City cell to choose another.</span>
                <span><i class="bi bi-keyboard me-1"></i>Enter moves down · Tab moves right · empty rows are ignored · rows with errors can stay behind when you save</span>
            </div>
        </div>

        {{-- Problems list --}}
        <div class="card mt-3 d-none" id="oe-problems">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="text-danger"><i class="bi bi-exclamation-octagon me-1"></i>Fix these before saving</span>
                <span class="small text-secondary">Click a problem to go to the cell</span>
            </div>
            <ul class="list-group list-group-flush oe-problem-list"></ul>
        </div>

        {{-- City dropdown (one, moved to the active City cell) --}}
        <div class="oe-city-menu dropdown-menu shadow" id="oe-city-menu" role="listbox" aria-label="Cities"></div>

        {{-- Preview before saving --}}
        <div class="modal fade" id="oe-confirm" tabindex="-1" aria-labelledby="oe-confirm-title" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="oe-confirm-title">Save all orders?</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-2 mb-3" id="oe-confirm-stats"></div>
                        <p class="small text-secondary mb-2">Each order gets its own Item ID, Waybill ID and Code 128 barcode. Next you print the labels (in sheets of up to {{ number_format(config('stock.max_labels_per_job')) }}) and confirm each sheet: only then are the orders In Warehouse.</p>
                        <div class="table-responsive border rounded">
                            <table class="table table-sm mb-0 small">
                                <thead><tr><th>#</th><th>Order Number</th><th>Customer</th><th>City</th><th>Phone</th><th class="text-end">COD</th></tr></thead>
                                <tbody id="oe-confirm-rows"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Back to editing</button>
                        <button type="button" class="btn btn-ceylon px-4" data-action="confirm-save"><i class="bi bi-cloud-check me-1"></i><span>Save and print labels</span></button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Saving overlay --}}
        <div class="oe-overlay d-none" id="oe-overlay" role="status" aria-live="assertive">
            <div class="oe-overlay-box text-center">
                <div class="spinner-border text-success mb-3" aria-hidden="true"></div>
                <div class="fw-semibold" id="oe-overlay-text">Saving orders…</div>
                <div class="small text-secondary">Creating Item IDs, Waybill IDs and barcodes. Please keep this page open.</div>
            </div>
        </div>
    </div>
</x-admin-layout>
