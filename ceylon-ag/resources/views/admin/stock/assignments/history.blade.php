@php use App\Support\Money; @endphp
<x-admin-layout :title="'History · '.$unit->unit_code" :subtitle="'Order '.$unit->order_number.' · '.$unit->waybill_code">
    <x-slot:actions>
        <a href="{{ route('admin.assignments.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Assign Parcels</a>
        <a href="{{ route('admin.stock-units.show', $unit) }}" class="btn btn-outline-secondary btn-sm">Item record</a>
    </x-slot:actions>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card">
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Status</span><x-status-badge :status="$unit->status" class="text-uppercase" /></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Rider now</span><span class="fw-semibold">{{ $unit->rider?->name ?? '—' }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Customer</span><span>{{ $unit->customer_name }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">Phone</span><span>{{ $unit->customer_phone }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">City</span><span>{{ $unit->city }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span class="text-secondary">COD</span><span class="fw-semibold">{{ Money::format($unit->cod_amount) }}</span></li>
                    @if($unit->outcome_remark)<li class="list-group-item"><span class="text-secondary d-block">Rider's remark</span>{{ $unit->outcome_remark }}</li>@endif
                </ul>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-person-badge me-1"></i>Assignments</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 small">
                        <thead><tr><th>Rider</th><th>Assigned</th><th>By</th><th>How</th><th>Ended</th></tr></thead>
                        <tbody>
                        @forelse($unit->riderAssignments as $a)
                            <tr @class(['table-success' => ! $a->ended_at])>
                                <td class="fw-semibold">{{ $a->rider->name }}</td>
                                <td class="text-nowrap">{{ $a->assigned_at->local()->format('d M Y, h:i A') }}</td>
                                <td>{{ $a->assigner->name }}</td>
                                <td>{{ $a->source === 'reassign' ? 'Reassigned' : 'Warehouse scan' }}@if($a->notes)<div class="text-secondary">{{ $a->notes }}</div>@endif</td>
                                <td class="text-nowrap">{{ $a->ended_at ? $a->ended_at->local()->format('d M Y, h:i A').' · '.$a->ender?->name : 'Current' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-secondary text-center py-3">Never assigned to a rider.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-clock-history me-1"></i>Status history</div>
                <ul class="list-group list-group-flush small">
                    @foreach($movements as $m)
                        <li class="list-group-item d-flex flex-wrap gap-2 justify-content-between">
                            <span>{{ $m->from_status?->label() ?? 'New' }} <i class="bi bi-arrow-right"></i> <strong>{{ $m->to_status?->label() }}</strong>@if($m->notes)<span class="text-secondary"> · {{ $m->notes }}</span>@endif</span>
                            <span class="text-secondary text-nowrap">{{ $m->created_at->local()->format('d M Y, h:i A') }} · {{ $m->user?->name ?? 'System' }}{{ $m->user?->isDeliveryMan() ? ' (rider)' : '' }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-cash-coin me-1"></i>COD collections</div>
                @if($unit->codCollections->isEmpty())
                    <div class="card-body small text-secondary">No collection recorded.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead><tr><th>When</th><th>Rider</th><th class="text-end">Expected</th><th class="text-end">Collected</th><th>Method</th><th>Status</th><th>Recorded by</th></tr></thead>
                            <tbody>
                            @foreach($unit->codCollections as $c)
                                <tr>
                                    <td class="text-nowrap">{{ $c->collected_at->local()->format('d M Y, h:i A') }}</td>
                                    <td>{{ $c->rider?->name ?? '—' }}</td>
                                    <td class="text-end">{{ Money::format($c->expected_amount) }}</td>
                                    <td class="text-end fw-semibold">{{ Money::format($c->collected_amount) }}</td>
                                    <td>{{ $c->payment_method->label() }}@if($c->payment_reference)<div class="text-secondary font-monospace">{{ $c->payment_reference }}</div>@endif</td>
                                    <td><x-status-badge :status="$c->status" /></td>
                                    <td>{{ $c->recorder->name }}</td>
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
