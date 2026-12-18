@php use App\Support\Money; $labels = ['shipping' => 'Out for delivery (Shipping)', 'delivered' => 'Delivered', 'returned' => 'Returned', 'rescheduled' => 'Rescheduled']; @endphp
<x-admin-layout title="Assign Parcels" subtitle="Which rider has which parcel: today, now and in the past">
    <x-slot:actions>
        <a href="{{ route('admin.warehouse.index') }}" class="btn btn-ceylon btn-sm"><i class="bi bi-upc-scan me-1"></i>Assign by scanning (In Warehouse)</a>
    </x-slot:actions>

    <x-filter-bar :action="route('admin.assignments.index')" dates="range" :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" date-label="Assigned"
                  search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Order number, Waybill ID or Item ID">
        <div class="filter-field">
            <label for="f-rider" class="form-label">Rider</label>
            <select id="f-rider" name="rider" class="form-select form-select-sm" data-autosubmit>
                <option value="">All riders</option>
                @foreach($riders as $r)<option value="{{ $r->id }}" @selected((int) ($filters['rider'] ?? 0) === $r->id)>{{ $r->name }}</option>@endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="f-status" class="form-label">Status</label>
            <select id="f-status" name="status" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any status</option>
                @foreach($labels as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? null) === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        @if(isset($filters['rider']))
            <div class="filter-field justify-content-end">
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input" type="checkbox" role="switch" id="scope" name="scope" value="history" @checked(($filters['scope'] ?? '') === 'history') data-autosubmit>
                    <label class="form-check-label small" for="scope">Include parcels reassigned away</label>
                </div>
            </div>
        @endif
    </x-filter-bar>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg"><x-stat-card :label="'Assigned · '.$rangeLabel" :value="number_format($totals['assigned_today'])" icon="bi-calendar-plus" /></div>
        <div class="col-6 col-lg"><x-stat-card label="Out with riders now" :value="number_format($totals['out'])" icon="bi-truck" color="primary" :href="route('admin.assignments.index', ['status' => 'shipping'])" /></div>
        <div class="col-4 col-lg"><x-stat-card :label="'Delivered · '.$rangeLabel" :value="number_format($totals['delivered'])" icon="bi-check2-circle" :href="route('admin.assignments.index', ['status' => 'delivered'])" /></div>
        <div class="col-4 col-lg"><x-stat-card :label="'Returned · '.$rangeLabel" :value="number_format($totals['returned'])" icon="bi-arrow-return-left" color="danger" :href="route('admin.assignments.index', ['status' => 'returned'])" /></div>
        <div class="col-4 col-lg"><x-stat-card :label="'Rescheduled · '.$rangeLabel" :value="number_format($totals['rescheduled'])" icon="bi-calendar-event" color="warning" :href="route('admin.assignments.index', ['status' => 'rescheduled'])" /></div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between"><span><i class="bi bi-people me-1"></i>Riders · {{ $rangeLabel }}</span><span class="small text-secondary">Pending = out with the rider now</span></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small" id="rider-today">
                <thead><tr><th>Rider</th>@php $suffix = $rangeLabel === 'Today' ? ' Today' : ''; @endphp<th class="text-end">Assigned{{ $suffix }}</th><th class="text-end">Delivered{{ $suffix }}</th><th class="text-end">Returned{{ $suffix }}</th><th class="text-end">Rescheduled{{ $suffix }}</th><th class="text-end">Pending</th></tr></thead>
                <tbody>
                @php $shown = $riders->filter(fn ($r) => $r->is_active || isset($today[$r->id])); @endphp
                @forelse($shown as $r)
                    @php $t = $today[$r->id] ?? ['assigned' => 0, 'delivered' => 0, 'returned' => 0, 'rescheduled' => 0, 'pending' => 0]; @endphp
                    <tr>
                        <td><a href="{{ route('admin.assignments.index', ['rider' => $r->id]) }}" class="fw-semibold text-decoration-none">{{ $r->name }}</a>@unless($r->is_active)<span class="badge text-bg-secondary ms-1">Deactivated</span>@endunless</td>
                        <td class="text-end">{{ $t['assigned'] }}</td>
                        <td class="text-end text-success fw-semibold">{{ $t['delivered'] }}</td>
                        <td class="text-end text-danger">{{ $t['returned'] }}</td>
                        <td class="text-end text-warning-emphasis">{{ $t['rescheduled'] }}</td>
                        <td class="text-end"><a href="{{ route('admin.assignments.index', ['rider' => $r->id, 'status' => 'shipping']) }}" class="fw-semibold">{{ $t['pending'] }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">No active riders. Approve riders on <a href="{{ route('admin.riders.index') }}">Riders</a>.</td></tr>
                @endforelse
                </tbody>
                @if($shown->isNotEmpty())
                    <tfoot class="table-light fw-semibold"><tr>
                        <td>Total</td>
                        @foreach(['assigned', 'delivered', 'returned', 'rescheduled', 'pending'] as $k)<td class="text-end">{{ collect($today)->only($shown->pluck('id')->all())->sum($k) }}</td>@endforeach
                    </tr></tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- Reassign: select parcels that are out (or rescheduled), then choose the new rider --}}
    <form method="POST" action="{{ route('admin.assignments.reassign') }}" id="reassign-form" class="d-none">@csrf</form>

    <div class="card">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <span><i class="bi bi-box-seam me-1"></i>Parcels <span class="small text-secondary">{{ number_format($units->total()) }}</span></span>
            <span class="d-flex gap-2 align-items-center">
                <span class="small text-secondary" id="reassign-count">None selected</span>
                <button type="button" class="btn btn-outline-primary btn-sm" id="reassign-open" data-bs-toggle="modal" data-bs-target="#reassign-modal" disabled><i class="bi bi-arrow-left-right me-1"></i>Reassign</button>
            </span>
        </div>
        @if($units->isEmpty())
            <div class="empty-state"><i class="bi bi-box-seam"></i>{{ $filters ? 'No parcels match.' : 'No parcels have been assigned yet. Choose a rider on In Warehouse and scan parcels to assign them.' }}</div>
        @else
            @include('admin.partials.bulk-bar', ['form' => 'bulk-delete-form', 'modal' => 'assign-delete', 'noun' => 'parcel', 'name' => 'units'])
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small" data-bulk-table="bulk-delete-form">
                    <thead class="table-light"><tr>
                        <th class="records-check"><input type="checkbox" class="form-check-input" data-select-all aria-label="Select all parcels on this page"></th>
                        <th>Item ID</th><th>Order Number</th><th>Waybill ID</th><th>Customer</th><th>Phone</th><th>City</th><th class="text-end">COD</th>
                        <th>Rider</th><th>Assigned</th><th>Status</th><th></th>
                    </tr></thead>
                    <tbody>
                    @foreach($units as $u)
                        @php $movable = in_array($u->status, \App\Services\Riders\RiderAssignmentService::REASSIGNABLE, true); @endphp
                        <tr>
                            <td class="records-check">@if(in_array($u->status, \App\Services\Orders\ItemDeleter::DELETABLE, true))<input type="checkbox" @class(['form-check-input', 'reassign-box' => $movable]) @if($movable) name="units[]" form="reassign-form" @endif value="{{ $u->id }}" data-bulk-item data-history="1" data-label="{{ $u->unit_code }} · {{ $u->customer_name }} · {{ $u->rider?->name }}" aria-label="Select {{ $u->unit_code }}">@endif</td>
                            <td class="font-monospace fw-semibold text-nowrap">{{ $u->unit_code }}</td>
                            <td>{{ $u->order_number }}</td>
                            <td class="font-monospace text-nowrap">{{ $u->waybill_code }}</td>
                            <td>{{ $u->customer_name }}</td>
                            <td class="text-nowrap">{{ $u->customer_phone }}</td>
                            <td>{{ $u->city }}</td>
                            <td class="text-end text-nowrap">{{ Money::format($u->cod_amount) }}</td>
                            <td class="text-nowrap">{{ $u->rider?->name ?? '—' }}@if($u->rider_assignments_count > 1)<span class="badge text-bg-light border ms-1" title="Assigned {{ $u->rider_assignments_count }} times">×{{ $u->rider_assignments_count }}</span>@endif</td>
                            <td class="text-nowrap">{{ $u->assigned_at?->local()->format('d M Y, h:i A') }}<div class="text-secondary">{{ $u->assigner?->name }}</div></td>
                            <td><x-status-badge :status="$u->status" class="text-uppercase" /></td>
                            <td class="text-end"><a href="{{ route('admin.assignments.history', $u) }}" class="btn btn-light border btn-sm text-nowrap"><i class="bi bi-clock-history me-1"></i>History</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($units->hasPages())<div class="card-footer bg-white">{{ $units->links() }}</div>@endif
        @endif
    </div>

    {{-- Delete ticked parcels (soft delete; each one's assignment history is kept and the open assignment closed) --}}
    <form method="POST" action="{{ route('admin.stock-units.bulk-destroy') }}" id="bulk-delete-form" class="d-none">@csrf<input type="hidden" name="expected" value="0"></form>
    <div class="modal fade" id="assign-delete" tabindex="-1" aria-labelledby="assign-delete-title" aria-hidden="true">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header"><h2 class="modal-title fs-5 text-danger" id="assign-delete-title"><i class="bi bi-trash3 me-1"></i>Delete <span data-bulk="count"></span>?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <ul class="small font-monospace mb-2" data-bulk="list"></ul>
                <ul class="small text-secondary mb-3">
                    <li>The parcels leave every list; their assignment history is kept and the current assignment is closed.</li>
                    <li>Delivered parcels: their COD collection is cancelled, so income and the rider's balance are recalculated.</li>
                    <li>If any one cannot be deleted, nothing is deleted. To change a rider instead, use Reassign.</li>
                </ul>
                <label class="form-label small" for="assign-delete-reason">Reason</label>
                <input id="assign-delete-reason" name="reason" form="bulk-delete-form" minlength="3" maxlength="255" class="form-control form-control-sm mb-3" required>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" form="bulk-delete-form" id="assign-delete-sure" required><label class="form-check-label small" for="assign-delete-sure">Yes, delete these parcels</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep them</button><button type="submit" form="bulk-delete-form" class="btn btn-danger" data-bulk="submit">Delete</button></div>
        </div></div>
    </div>

    <div class="modal fade" id="reassign-modal" tabindex="-1" aria-labelledby="reassign-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h2 class="modal-title h5" id="reassign-title">Reassign <span data-field="count">0</span> parcels</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <label for="reassign-rider" class="form-label">New rider</label>
                    <select id="reassign-rider" name="rider_id" form="reassign-form" class="form-select mb-3" required>
                        <option value="">Choose a rider…</option>
                        @foreach($activeRiders as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                    </select>
                    <label for="reassign-note" class="form-label">Reason (optional)</label>
                    <input id="reassign-note" name="note" form="reassign-form" maxlength="255" class="form-control" placeholder="e.g. Rider on leave">
                    <p class="small text-secondary mt-3 mb-0">The parcels' status doesn't change. Their previous rider stays in each parcel's history.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="reassign-form" class="btn btn-primary" onclick="this.disabled = true; this.form.submit();">Reassign</button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (() => {
            // Ticked parcels can be reassigned (those still out or rescheduled) or deleted.
            const boxes = () => [...document.querySelectorAll('.reassign-box')];
            const update = () => {
                const n = boxes().filter((b) => b.checked).length;
                document.getElementById('reassign-count').textContent = n ? `${n} can be reassigned` : '';
                document.getElementById('reassign-open').disabled = n === 0;
                document.querySelector('#reassign-modal [data-field="count"]').textContent = n;
            };
            document.addEventListener('change', (e) => { if (e.target.matches('[data-bulk-item], [data-select-all]')) setTimeout(update, 0); });
            document.addEventListener('records:changed', update);
            update();
        })();
    </script>
    @endpush
</x-admin-layout>
