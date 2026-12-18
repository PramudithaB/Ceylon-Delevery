@php use App\Support\Money; @endphp
<x-admin-layout title="Riders" subtitle="Delivery Man accounts: approve registrations, manage riders, see their parcels and money">
    <x-slot:actions>
        <a href="{{ route('admin.assignments.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-diagram-3 me-1"></i>Assign Parcels</a>
        <a href="{{ route('admin.finance.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-cash-coin me-1"></i>Finance</a>
    </x-slot:actions>

    <x-filter-bar :action="route('admin.riders.index')" dates="range" :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" date-label="Activity"
                  search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Name, email or phone">
        <div class="filter-field">
            <label for="f-status" class="form-label">Account</label>
            <select id="f-status" name="status" class="form-select form-select-sm" data-autosubmit>
                <option value="">All riders</option>
                @foreach(\App\Http\Controllers\Admin\RiderController::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
    </x-filter-bar>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl"><x-stat-card label="All riders" :value="number_format($summary['total'])" icon="bi-people" :href="route('admin.riders.index')" /></div>
        <div class="col-6 col-xl"><x-stat-card label="Pending approval" :value="number_format($summary['pending'])" icon="bi-person-plus" color="warning" :href="route('admin.riders.index', ['status' => 'pending'])" /></div>
        <div class="col-6 col-xl"><x-stat-card label="Active" :value="number_format($summary['active'])" icon="bi-person-check" :href="route('admin.riders.index', ['status' => 'active'])" /></div>
        <div class="col-6 col-xl"><x-stat-card label="Deactivated" :value="number_format($summary['inactive'])" icon="bi-person-dash" color="secondary" :href="route('admin.riders.index', ['status' => 'inactive'])" /></div>
        <div class="col-12 col-xl"><x-stat-card label="Parcels out with riders" :value="number_format($summary['out'])" icon="bi-truck" color="primary" :href="route('admin.assignments.index', ['status' => 'shipping'])" /></div>
    </div>

    @if($pending->isNotEmpty())
        <div class="card border-warning mb-3" id="registrations">
            <div class="card-header bg-warning-subtle d-flex flex-wrap gap-2 align-items-center">
                <span class="me-auto"><i class="bi bi-person-plus me-1"></i>Registration requests <span class="badge text-bg-warning ms-1">{{ $pending->count() }}</span></span>
                <x-confirm-action :action="route('admin.riders.bulk-destroy')" title="Delete the selected registration requests?" button="Delete selected" color="danger" icon="bi-trash3" confirm="Delete">
                    The ticked requests are removed. Only accounts with no parcels or money records can be deleted; if any selected one has history, nothing is deleted. Each delete is in the audit log.
                    <x-slot:fields>
                        <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="reg-sure" required><label class="form-check-label small" for="reg-sure">Yes, delete them</label></div>
                        <div data-registration-ids></div>
                    </x-slot:fields>
                </x-confirm-action>
            </div>
            <ul class="list-group list-group-flush">
                @foreach($pending as $request)
                    <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <input type="checkbox" class="form-check-input mt-0" value="{{ $request->id }}" data-registration aria-label="Select {{ $request->name }}">
                        <div class="me-auto">
                            <a href="{{ route('admin.riders.show', $request) }}" class="fw-semibold text-decoration-none">{{ $request->name }}</a>
                            <div class="small text-secondary">{{ $request->email }}{{ $request->phone ? ' · '.$request->phone : '' }} · registered {{ $request->created_at->diffForHumans() }}</div>
                        </div>
                        <x-confirm-action :action="route('admin.delivery-men.approve', $request)" title="Approve {{ $request->name }}?" button="Approve" color="success" icon="bi-check2" :outline="false">
                            {{ $request->name }} will be able to log in, see the parcels assigned to them and record deliveries.
                        </x-confirm-action>
                        <x-confirm-action :action="route('admin.delivery-men.reject', $request)" title="Reject {{ $request->name }}?" button="Reject" color="danger" icon="bi-x">
                            {{ $request->name }} will not be able to log in. You can approve them later from their profile.
                        </x-confirm-action>
                    </li>
                @endforeach
            </ul>
        </div>
        @push('scripts')
        <script>
            // Copy the ticked registration requests into the bulk delete form when it is sent.
            document.querySelector('[data-registration-ids]')?.closest('form').addEventListener('submit', (e) => {
                const ids = [...document.querySelectorAll('[data-registration]:checked')].map((b) => b.value);
                const box = e.target.querySelector('[data-registration-ids]');
                if (!ids.length) { e.preventDefault(); window.ui.toast('info', 'Tick the requests to delete first.', 'Nothing selected'); e.target.querySelector('[type=submit]').disabled = false; return; }
                box.innerHTML = ids.map((id) => `<input type="hidden" name="riders[]" value="${Number(id)}">`).join('');
            });
        </script>
        @endpush
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between"><span><i class="bi bi-person-badge me-1"></i>Riders</span><span class="small text-secondary">{{ number_format($riders->total()) }} {{ Str::plural('rider', $riders->total()) }}</span></div>
        @if($riders->isEmpty())
            <div class="empty-state"><i class="bi bi-people"></i>{{ $filters ? 'No riders match.' : 'No riders yet. Riders register on the public registration page and appear here for approval.' }}</div>
        @else
            @include('admin.partials.bulk-bar', ['form' => 'rider-delete-form', 'modal' => 'rider-delete', 'noun' => 'rider', 'name' => 'riders'])
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small" data-bulk-table="rider-delete-form">
                    <thead><tr>
                        <th class="records-check"><input type="checkbox" class="form-check-input" data-select-all aria-label="Select all riders that can be deleted"></th>
                        <th>Rider</th><th>Phone</th><th>Account</th>
                        @php $suffix = $ranged ? ' (dates)' : ''; @endphp
                        <th class="text-end">Out now</th><th class="text-end">Delivered{{ $suffix }}</th><th class="text-end">Returned{{ $suffix }}</th><th class="text-end">Rescheduled{{ $suffix }}</th>
                        <th class="text-end">COD collected</th><th class="text-end">Owes company</th><th></th>
                    </tr></thead>
                    <tbody>
                    @foreach($riders as $rider)
                        @php $c = $counts[$rider->id] ?? ['shipping' => 0, 'delivered' => 0, 'returned' => 0, 'rescheduled' => 0]; $b = $balances[$rider->id] ?? ['collected' => 0, 'balance' => 0]; @endphp
                        <tr>
                            <td class="records-check">@if(in_array($rider->id, $deletable, true))<input type="checkbox" class="form-check-input" data-bulk-item value="{{ $rider->id }}" data-label="{{ $rider->name }} · {{ $rider->email }}" aria-label="Select {{ $rider->name }}">@else<i class="bi bi-shield-lock text-secondary" title="Has parcel or money history: deactivate instead of deleting"></i>@endif</td>
                            <td><a href="{{ route('admin.riders.show', $rider) }}" class="fw-semibold text-decoration-none">{{ $rider->name }}</a><div class="text-secondary">{{ $rider->email }}</div></td>
                            <td class="text-nowrap">{{ $rider->phone ?: '—' }}</td>
                            <td><x-rider-status :rider="$rider" /></td>
                            <td class="text-end"><a href="{{ route('admin.assignments.index', ['rider' => $rider->id, 'status' => 'shipping']) }}">{{ number_format($c['shipping']) }}</a></td>
                            <td class="text-end">{{ number_format($c['delivered']) }}</td>
                            <td class="text-end">{{ number_format($c['returned']) }}</td>
                            <td class="text-end">{{ number_format($c['rescheduled']) }}</td>
                            <td class="text-end text-nowrap">{{ Money::format(Money::fromCents($b['collected'])) }}</td>
                            <td @class(['text-end text-nowrap fw-semibold', 'text-danger' => $b['balance'] > 0])>{{ Money::format(Money::fromCents($b['balance'])) }}</td>
                            <td class="text-end"><a href="{{ route('admin.riders.show', $rider) }}" class="btn btn-light border btn-sm">Open</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($riders->hasPages())<div class="card-footer bg-white">{{ $riders->links() }}</div>@endif
        @endif
    </div>
    <p class="small text-secondary mt-2"><i class="bi bi-shield-lock me-1"></i>Riders with parcels or money records can't be deleted, so their history stays accountable. Deactivate them on their profile instead.</p>

    <form method="POST" action="{{ route('admin.riders.bulk-destroy') }}" id="rider-delete-form" class="d-none">@csrf</form>
    <div class="modal fade" id="rider-delete" tabindex="-1" aria-labelledby="rider-delete-title" aria-hidden="true">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header"><h2 class="modal-title fs-5 text-danger" id="rider-delete-title"><i class="bi bi-trash3 me-1"></i>Delete <span data-bulk="count"></span>?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <ul class="small mb-2" data-bulk="list"></ul>
                <p class="small text-secondary">These accounts have no parcels or money records, so they are removed permanently. Each delete is recorded in the audit log. This cannot be undone.</p>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" form="rider-delete-form" id="rider-sure" required><label class="form-check-label small" for="rider-sure">Yes, delete these accounts</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep them</button><button type="submit" form="rider-delete-form" class="btn btn-danger" data-bulk="submit">Delete</button></div>
        </div></div>
    </div>
</x-admin-layout>
