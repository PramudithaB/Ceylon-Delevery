@php use App\Support\Money; use App\Models\User; @endphp
<x-admin-layout :title="$rider->name" subtitle="Rider profile">
    <x-slot:actions>
        <a href="{{ route('admin.riders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Riders</a>
        <a href="{{ route('admin.assignments.index', ['rider' => $rider->id]) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-seam me-1"></i>Parcels</a>
        <a href="{{ route('admin.finance.riders.show', $rider) }}" class="btn btn-ceylon btn-sm"><i class="bi bi-cash-coin me-1"></i>Finance profile</a>
    </x-slot:actions>

    <div class="row g-3">
        <div class="col-xl-4">
            <div class="card mb-3">
                <div class="card-body d-flex align-items-center gap-3">
                    <span class="rider-avatar" aria-hidden="true">{{ Str::of($rider->name)->explode(' ')->take(2)->map(fn ($p) => Str::substr($p, 0, 1))->implode('') }}</span>
                    <div class="min-w-0">
                        <div class="fw-bold fs-5 text-truncate">{{ $rider->name }}</div>
                        <x-rider-status :rider="$rider" />
                    </div>
                </div>
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Registered</span><span>{{ $rider->created_at->local()->format('d M Y') }}</span></li>
                    @if($rider->approved_at)<li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Approved</span><span>{{ $rider->approved_at->local()->format('d M Y') }}{{ $rider->approver ? ' · '.$rider->approver->name : '' }}</span></li>@endif
                </ul>
                <div class="card-footer bg-white d-flex flex-wrap gap-2">
                    @if($rider->status !== User::STATUS_APPROVED)
                        <x-confirm-action :action="route('admin.delivery-men.approve', $rider)" title="Approve {{ $rider->name }}?" button="Approve" color="success" icon="bi-check2" :outline="false">
                            {{ $rider->name }} will be able to log in and receive parcels.
                        </x-confirm-action>
                    @endif
                    @if($rider->status === User::STATUS_PENDING)
                        <x-confirm-action :action="route('admin.delivery-men.reject', $rider)" title="Reject {{ $rider->name }}?" button="Reject" color="danger" icon="bi-x">
                            {{ $rider->name }} will not be able to log in.
                        </x-confirm-action>
                    @endif
                    @if($rider->status === User::STATUS_APPROVED && $rider->is_active)
                        <x-confirm-action :action="route('admin.riders.deactivate', $rider)" title="Deactivate {{ $rider->name }}?" button="Deactivate" color="danger" icon="bi-pause-circle">
                            {{ $rider->name }} is logged out at once, can't log in, and won't appear in the rider list on In Warehouse.
                            @if($counts['shipping'])<div class="alert alert-warning small mt-2 mb-0">{{ $counts['shipping'] }} {{ Str::plural('parcel', $counts['shipping']) }} {{ $counts['shipping'] === 1 ? 'is' : 'are' }} still out with them. Reassign {{ $counts['shipping'] === 1 ? 'it' : 'them' }} on Assign Parcels.</div>@endif
                            <div class="small text-secondary mt-2">Their parcels, collections and settlements stay on record.</div>
                        </x-confirm-action>
                    @elseif($rider->status === User::STATUS_APPROVED)
                        <x-confirm-action :action="route('admin.riders.activate', $rider)" title="Activate {{ $rider->name }}?" button="Activate" color="success" icon="bi-play-circle" :outline="false">
                            {{ $rider->name }} will be able to log in and receive parcels again.
                        </x-confirm-action>
                    @endif
                    @if(! \App\Http\Controllers\Admin\RiderController::hasHistory($rider->id))
                        <x-confirm-action :action="route('admin.riders.destroy', $rider)" method="DELETE" title="Delete {{ $rider->name }}'s account?" button="Delete" color="danger" icon="bi-trash3" confirm="Delete account">
                            {{ $rider->name }} ({{ $rider->email }}) has never had a parcel, a collection or a handover, so the account can be removed. The delete is recorded in the audit log. This cannot be undone.
                            <x-slot:fields><input type="hidden" name="confirm" value="{{ $rider->email }}"></x-slot:fields>
                        </x-confirm-action>
                    @else
                        <span class="small text-secondary" title="Riders with parcel or money history are kept for accountability"><i class="bi bi-shield-lock me-1"></i>Has history: deactivate instead of deleting</span>
                    @endif
                </div>
            </div>

            <form method="POST" action="{{ route('admin.riders.update', $rider) }}" class="card">
                @csrf @method('PUT')
                <div class="card-header"><i class="bi bi-pencil-square me-1"></i>Details</div>
                <div class="card-body">
                    <div class="mb-2">
                        <label for="name" class="form-label small mb-1">Name</label>
                        <input id="name" name="name" value="{{ old('name', $rider->name) }}" class="form-control @error('name') is-invalid @enderror" required maxlength="255">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-2">
                        <label for="email" class="form-label small mb-1">Email (login)</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $rider->email) }}" class="form-control @error('email') is-invalid @enderror" required maxlength="255">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-2">
                        <label for="phone" class="form-label small mb-1">Phone</label>
                        <input id="phone" name="phone" value="{{ old('phone', $rider->phone) }}" class="form-control @error('phone') is-invalid @enderror" maxlength="20" inputmode="tel">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label for="address" class="form-label small mb-1">Address</label>
                        <textarea id="address" name="address" rows="2" class="form-control @error('address') is-invalid @enderror" maxlength="500">{{ old('address', $rider->address) }}</textarea>
                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="card-footer bg-white text-end"><button class="btn btn-ceylon btn-sm"><i class="bi bi-save me-1"></i>Save details</button></div>
            </form>
        </div>

        <div class="col-xl-8">
            <h2 class="section-title">Parcels</h2>
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3"><x-stat-card label="Out now" :value="number_format($counts['shipping'])" icon="bi-truck" color="primary" :href="route('admin.assignments.index', ['rider' => $rider->id, 'status' => 'shipping'])" /></div>
                <div class="col-6 col-md-3"><x-stat-card label="Delivered" :value="number_format($counts['delivered'])" icon="bi-check2-circle" :href="route('admin.assignments.index', ['rider' => $rider->id, 'status' => 'delivered'])" /></div>
                <div class="col-6 col-md-3"><x-stat-card label="Returned" :value="number_format($counts['returned'])" icon="bi-arrow-return-left" color="danger" :href="route('admin.assignments.index', ['rider' => $rider->id, 'status' => 'returned'])" /></div>
                <div class="col-6 col-md-3"><x-stat-card label="Rescheduled" :value="number_format($counts['rescheduled'])" icon="bi-calendar-event" color="warning" :href="route('admin.assignments.index', ['rider' => $rider->id, 'status' => 'rescheduled'])" /></div>
            </div>
            <div class="card mb-3">
                <div class="card-body d-flex flex-wrap gap-4 small">
                    <span class="text-secondary fw-semibold">Today</span>
                    <span>Assigned <strong>{{ $today['assigned'] }}</strong></span>
                    <span>Delivered <strong>{{ $today['delivered'] }}</strong></span>
                    <span>Returned <strong>{{ $today['returned'] }}</strong></span>
                    <span>Rescheduled <strong>{{ $today['rescheduled'] }}</strong></span>
                </div>
            </div>

            <h2 class="section-title">Money</h2>
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3"><x-stat-card label="COD of delivered" :value="Money::format($money['expected'])" icon="bi-receipt" /></div>
                <div class="col-6 col-md-3"><x-stat-card label="Collected" :value="Money::format($money['collected'])" icon="bi-cash-stack" /></div>
                <div class="col-6 col-md-3"><x-stat-card label="Handed over" :value="Money::format($money['settled'])" icon="bi-box-arrow-in-down" color="info" /></div>
                <div class="col-6 col-md-3"><x-stat-card label="Owes company" :value="Money::format($money['balance'])" icon="bi-hourglass-split" :color="(float) $money['balance'] > 0 ? 'danger' : 'success'" :href="route('admin.finance.riders.show', $rider)" /></div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between"><span><i class="bi bi-clock-history me-1"></i>Latest parcels</span><a href="{{ route('admin.assignments.index', ['rider' => $rider->id]) }}" class="small">All parcels</a></div>
                @if($parcels->isEmpty())
                    <div class="empty-state"><i class="bi bi-box-seam"></i>No parcels assigned yet.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <thead><tr><th>Item ID</th><th>Order</th><th>Waybill ID</th><th>Customer</th><th>City</th><th class="text-end">COD</th><th>Status</th><th>Assigned</th></tr></thead>
                            <tbody>
                            @foreach($parcels as $p)
                                <tr>
                                    <td class="font-monospace"><a href="{{ route('admin.assignments.history', $p) }}">{{ $p->unit_code }}</a></td>
                                    <td>{{ $p->order_number }}</td>
                                    <td class="font-monospace">{{ $p->waybill_code }}</td>
                                    <td>{{ $p->customer_name }}</td>
                                    <td>{{ $p->city }}</td>
                                    <td class="text-end text-nowrap">{{ Money::format($p->cod_amount) }}</td>
                                    <td><x-status-badge :status="$p->status" class="text-uppercase" /></td>
                                    <td class="text-nowrap">{{ $p->assigned_at?->local()->format('d M Y, h:i A') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-admin-layout>
