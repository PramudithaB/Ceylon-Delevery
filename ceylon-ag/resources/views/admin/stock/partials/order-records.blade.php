{{-- Order records table shared by In Warehouse, Shipping and the outcome pages.
     $mode: warehouse | shipping | returned | rescheduled | delivered --}}
@php
    $outcome = [
        'returned' => ['returned_at', 'returner', 'Returned', 'Processed by'],
        'rescheduled' => ['rescheduled_at', 'rescheduler', 'Rescheduled', 'Processed by'],
        'delivered' => ['delivered_at', 'deliverer', 'Delivered', 'Confirmed by'],
    ][$mode] ?? null;
    // Every list can delete (always a soft delete). Delivered parcels need a reason, and their COD
    // collection is cancelled so the rider's balance and income are recalculated.
    $deletable = in_array($mode, ['warehouse', 'shipping', 'returned', 'rescheduled', 'delivered'], true);
    $selectable = $deletable; // tick rows for bulk delete (and, on Shipping, Mark as Delivered)
    $withRider = $mode !== 'warehouse'; // from Shipping on, every parcel has the rider responsible for it
@endphp
@if($deletable)
    @include('admin.partials.bulk-bar', ['form' => 'bulk-delete-form', 'modal' => 'bulk-delete', 'noun' => 'record', 'name' => 'units'])
@endif
<div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small records-table" id="records-table" @if($deletable) data-bulk-table="bulk-delete-form" @endif>
        <thead class="table-light text-secondary">
        <tr>
            @if($selectable)
                <th class="records-check"><input type="checkbox" class="form-check-input" @if($mode === 'shipping') id="select-all" @endif data-select-all aria-label="Select all parcels on this page"></th>
            @endif
            <th>Item ID</th><th>Waybill ID</th><th>Customer</th><th>Address</th><th>City</th><th>Phone</th>
            <th>Order Description</th><th class="text-end">COD (Rs)</th><th>Barcode</th><th>Status</th>
            @if($withRider)<th>Rider</th><th>Assigned</th>@endif
            @if($outcome)
                <th>{{ $outcome[2] }} Date</th><th>{{ $outcome[2] }} Time</th><th>{{ $outcome[3] }}</th>
            @else
                <th>{{ $mode === 'shipping' ? 'Moved to Shipping' : 'Print confirmed' }}</th>
            @endif
            @if($deletable)<th class="text-end"><span class="visually-hidden">Actions</span></th>@endif
        </tr>
        </thead>
        <tbody>
        @foreach($units as $unit)
            <tr data-unit="{{ $unit->unit_code }}" data-barcode="{{ $unit->barcode }}">
                @if($selectable)
                    <td class="records-check"><input type="checkbox" class="form-check-input" name="units[]" value="{{ $unit->id }}" @if($mode === 'shipping') form="deliver-form" @endif data-bulk-item data-label="{{ $unit->unit_code }} · {{ $unit->customer_name }}" data-history="{{ $unit->rider_id || $mode === 'delivered' ? 1 : 0 }}" data-cod="{{ $unit->cod_amount }}" aria-label="Select {{ $unit->unit_code }}"></td>
                @endif
                <td class="text-nowrap"><a href="{{ route('admin.stock-units.show', $unit) }}" class="font-monospace fw-semibold">{{ $unit->unit_code }}</a>
                    <div class="text-secondary font-monospace">{{ $unit->order_number }}</div></td>
                <td class="font-monospace text-nowrap">{{ $unit->waybill_code }}</td>
                <td class="fw-semibold">{{ $unit->customer_name }}</td>
                <td class="records-address">{{ $unit->customer_address }}</td>
                <td class="text-nowrap">{{ $unit->city }}</td>
                <td class="text-nowrap">{{ $unit->customer_phone }}@if($unit->customer_phone_2)<div class="text-secondary">{{ $unit->customer_phone_2 }}</div>@endif</td>
                <td class="records-desc">{{ $unit->order_description ?? '—' }}</td>
                <td class="text-end text-nowrap">{{ number_format((float) $unit->cod_amount, 2) }}</td>
                <td class="font-monospace text-nowrap">{{ $unit->barcode }}</td>
                <td><x-status-badge :status="$unit->status" class="text-uppercase" /></td>
                @if($withRider)
                    <td class="text-nowrap">
                        @if($unit->rider)
                            <a href="{{ route('admin.assignments.index', ['rider' => $unit->rider_id]) }}" class="fw-semibold text-decoration-none"><i class="bi bi-person-badge me-1"></i>{{ $unit->rider->name }}</a>
                        @else
                            <span class="text-secondary">Not assigned</span>
                        @endif
                    </td>
                    <td class="text-nowrap">{{ $unit->assigned_at?->local()->format('d M Y') ?? '—' }}@if($unit->assigned_at)<div class="text-secondary">{{ $unit->assigned_at->local()->format('h:i A') }}</div>@endif</td>
                @endif
                @if($outcome)
                    @php $at = $unit->{$outcome[0]}; @endphp
                    <td class="text-nowrap">{{ $at?->local()->format('d M Y') ?? '—' }}</td>
                    <td class="text-nowrap">{{ $at?->local()->format('h:i A') ?? '—' }}</td>
                    <td class="text-nowrap">{{ $unit->{$outcome[1]}?->name ?? '—' }}</td>
                @else
                    <td class="text-nowrap">
                        @if($mode === 'shipping')
                            {{ $unit->shipped_at?->local()->format('d M Y, H:i') ?? '—' }}<div class="text-secondary">{{ $unit->shipper?->name }}</div>
                        @else
                            {{ $unit->printed_at?->local()->format('d M Y, H:i') ?? '—' }}<div class="text-secondary">{{ $unit->printConfirmer?->name }}</div>
                        @endif
                    </td>
                @endif
                @if($deletable)
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#delete-record"
                                data-code="{{ $unit->unit_code }}" data-order="{{ $unit->order_number }}" data-customer="{{ $unit->customer_name }}" data-history="{{ $unit->rider_id || $mode === 'delivered' ? 1 : 0 }}" data-delivered="{{ $mode === 'delivered' ? 1 : 0 }}"
                                data-action="{{ route('admin.stock-units.destroy', $unit) }}" title="Delete {{ $unit->unit_code }}">
                            <i class="bi bi-trash3"></i><span class="visually-hidden">Delete {{ $unit->unit_code }}</span>
                        </button>
                    </td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table>
</div>

@if($deletable)
{{-- One delete dialog for every row --}}
<div class="modal fade" id="delete-record" tabindex="-1" aria-labelledby="delete-record-title" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content" id="delete-record-form">
            @csrf @method('DELETE')
            <input type="hidden" name="confirm" value="">
            <div class="modal-header">
                <h2 class="modal-title fs-5 text-danger" id="delete-record-title"><i class="bi bi-trash3 me-1"></i>Delete record?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">You are deleting <strong class="font-monospace" data-field="code"></strong> (order <strong data-field="order"></strong>, <span data-field="customer"></span>).</p>
                <ul class="small text-secondary mb-3">
                    <li>It disappears from the lists. Nothing is erased: its status, rider assignments and history stay.</li>
                    <li>The delete is recorded with your name, the time and the reason.</li>
                    <li>Its order number can be entered again on Bulk Order Entry.</li>
                    <li data-history-note class="text-danger">A rider has handled this parcel: its assignment is closed and a reason is required.</li>
                    <li data-delivered-note class="text-danger">It is Delivered: its COD collection is cancelled (kept in the history), so Actual Income and the rider's balance are recalculated.</li>
                </ul>
                <label class="form-label small" for="delete-reason">Reason <span data-reason-hint>(optional)</span></label>
                <input id="delete-reason" name="reason" maxlength="255" class="form-control form-control-sm mb-3" placeholder="e.g. Entered twice">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="delete-sure" required>
                    <label class="form-check-label" for="delete-sure">Yes, delete this record</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep it</button>
                <button class="btn btn-danger"><i class="bi bi-trash3 me-1"></i>Delete</button>
            </div>
        </form>
    </div>
</div>
@push('scripts')
<script>
    document.getElementById('delete-record')?.addEventListener('show.bs.modal', (e) => {
        const b = e.relatedTarget, form = document.getElementById('delete-record-form');
        form.action = b.dataset.action;
        form.confirm.value = b.dataset.code;
        form.reset();
        form.confirm.value = b.dataset.code;
        ['code', 'order', 'customer'].forEach((k) => { form.querySelector(`[data-field="${k}"]`).textContent = b.dataset[k]; });
        const history = b.dataset.history === '1';
        form.reason.required = history;
        form.querySelector('[data-history-note]').hidden = !history;
        form.querySelector('[data-delivered-note]').hidden = b.dataset.delivered !== '1';
        form.querySelector('[data-reason-hint]').textContent = history ? '(required)' : '(optional)';
    });
</script>
@endpush

{{-- Bulk delete of the ticked rows: all or nothing --}}
<form method="POST" action="{{ route('admin.stock-units.bulk-destroy') }}" id="bulk-delete-form" class="d-none">@csrf<input type="hidden" name="expected" value="0"></form>
<div class="modal fade" id="bulk-delete" tabindex="-1" aria-labelledby="bulk-delete-title" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5 text-danger" id="bulk-delete-title"><i class="bi bi-trash3 me-1"></i>Delete <span data-bulk="count"></span>?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <ul class="small mb-2 font-monospace" data-bulk="list"></ul>
                <ul class="small text-secondary mb-3">
                    <li>They disappear from the lists; status, rider assignments and history stay, and the order numbers can be entered again.</li>
                    <li>If any one of them cannot be deleted (for example it has a COD collection), nothing is deleted.</li>
                    <li data-bulk="history" class="text-danger">Some have rider history, so a reason is required.</li>
                    @if($mode === 'delivered')<li class="text-danger">Delivered parcels: their COD collections are cancelled (kept in the history), so Actual Income and the riders' balances are recalculated.</li>@endif
                </ul>
                <label class="form-label small" for="bulk-reason">Reason <span data-bulk="hint">(optional)</span></label>
                <input id="bulk-reason" name="reason" form="bulk-delete-form" data-reason-when-history maxlength="255" class="form-control form-control-sm mb-3" placeholder="e.g. Customer cancelled the orders">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="bulk-sure" name="confirm" value="1" form="bulk-delete-form" required>
                    <label class="form-check-label" for="bulk-sure">Yes, delete these records</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep them</button>
                <button type="submit" form="bulk-delete-form" class="btn btn-danger" data-bulk="submit"><i class="bi bi-trash3 me-1"></i>Delete</button>
            </div>
        </div>
    </div>
</div>
@endif
