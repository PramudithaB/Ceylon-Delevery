@php
    use App\Support\Money;
    $k = $m['kpis'];
    $empty = fn (array $xs) => collect($xs)->every(fn ($x) => (float) $x == 0);
    // The selected days, as Y-m-d, for links to list pages filtered the same way.
    $days = ['from' => $period->firstDay()->toDateString(), 'to' => $period->lastDay()->toDateString()];
    $rangeText = $days['from'] === $days['to'] ? $period->firstDay()->format('D, d M Y') : $period->firstDay()->format('d M Y').' – '.$period->lastDay()->format('d M Y');
@endphp
<x-admin-layout title="Dashboard" :subtitle="\App\Support\LocalTime::now()->format('l, d F Y')">
    <x-slot:actions>
        <a href="{{ route('admin.parcels.create') }}" class="btn btn-ceylon btn-sm"><i class="bi bi-plus-lg me-1"></i>New Parcel</a>
    </x-slot:actions>

    {{-- Hex-escaped so text such as a product name can never close or open a tag here. --}}
    <script type="application/json" id="dashboard-data">{!! json_encode(['trend' => $m['trend'], 'statusMix' => $m['statusMix']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>

    @include('admin.partials.dashboard-dates')

    {{-- Order parcels after Shipping: totals come straight from the database, for the selected days --}}
    <div class="d-flex align-items-center justify-content-between mb-2">
        <h2 class="h6 mb-0 text-secondary text-uppercase small fw-semibold"><i class="bi bi-truck me-1"></i>Order deliveries</h2>
        <span class="small text-secondary">{{ $rangeText }}</span>
    </div>
    <div class="row g-3 mb-3" id="order-deliveries">
        <div class="col-12 col-md-6">
            <a href="{{ route('admin.delivered.index', $days) }}" class="card delivery-total h-100 text-decoration-none">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-2"><span class="stat-icon tone-success"><i class="bi bi-check2-circle"></i></span><span class="text-secondary small">Total Successfully Delivered Parcels</span></div>
                    <div class="fs-3 fw-bold text-body" data-total="delivered">{{ number_format($orders['delivered']) }}</div>
                    <div class="small text-secondary">By delivery date · {{ $period->label() }}</div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6">
            <a href="{{ route('admin.delivered.index', $days) }}" class="card delivery-total delivery-total-cod h-100 text-decoration-none">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-2"><span class="stat-icon tone-success"><i class="bi bi-cash-stack"></i></span><span class="text-secondary small">Total Delivered COD Amount (LKR)</span></div>
                    <div class="fs-3 fw-bold text-body" data-total="delivered_cod">{{ Money::format($orders['delivered_cod']) }}</div>
                    <div class="small text-secondary">Delivered parcels only · {{ $period->label() }}</div>
                </div>
            </a>
        </div>
        <div class="col-12 col-sm-4"><x-stat-card label="In Shipping" :value="number_format($orders['shipping'])" icon="bi-truck" color="primary" :href="route('admin.shipping.index', $days)" :hint="'Sent out in these days, still out · '.number_format($orders['shipping_now']).' out now'" /></div>
        <div class="col-12 col-sm-4"><x-stat-card label="Returned" :value="number_format($orders['returned'])" icon="bi-arrow-return-left" color="danger" :href="route('admin.returned.index', $days)" hint="By return date" /></div>
        <div class="col-12 col-sm-4"><x-stat-card label="Rescheduled" :value="number_format($orders['rescheduled'])" icon="bi-calendar-event" color="warning" :href="route('admin.rescheduled.index', $days)" hint="By reschedule date" /></div>
    </div>

    {{-- Everyday actions --}}
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><a href="{{ route('admin.parcels.create') }}" class="quick-action"><span class="stat-icon tone-success"><i class="bi bi-plus-lg"></i></span><span><strong>New parcel</strong><small>Create and print a label</small></span></a></div>
        <div class="col-6 col-xl-3"><a href="{{ route('admin.order-entry.create') }}" class="quick-action"><span class="stat-icon tone-warning"><i class="bi bi-table"></i></span><span><strong>Bulk Order Entry</strong><small>Paste orders from Excel</small></span></a></div>
        <div class="col-6 col-xl-3"><a href="{{ route('admin.warehouse.index') }}" class="quick-action"><span class="stat-icon tone-primary"><i class="bi bi-upc-scan"></i></span><span><strong>In Warehouse</strong><small>Scan or search an item</small></span></a></div>
        <div class="col-6 col-xl-3"><a href="{{ route('admin.parcels.index', ['status' => 'at_warehouse']) }}" class="quick-action"><span class="stat-icon tone-info"><i class="bi bi-truck"></i></span><span><strong>Assign parcels</strong><small>Waiting at the warehouse</small></span></a></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center"><span class="me-auto"><i class="bi bi-activity me-2 text-success"></i>Parcels per day <span class="small text-secondary fw-normal">· created vs delivered</span></span><span class="small text-secondary">{{ $period->label() }} · {{ number_format(array_sum($m['trend']['created'])) }} created · {{ number_format(array_sum($m['trend']['delivered'])) }} delivered</span></div>
                <div class="card-body">
                    @if($empty($m['trend']['created']) && $empty($m['trend']['delivered']))
                        <div class="empty-state chart-empty"><i class="bi bi-graph-up"></i>No parcels in this period.</div>
                    @else
                        <div class="chart-box"><canvas data-chart="parcels" role="img" aria-label="Parcels created and delivered per day: {{ array_sum($m['trend']['created']) }} created, {{ array_sum($m['trend']['delivered']) }} delivered"></canvas></div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center"><span class="me-auto"><i class="bi bi-bell me-2 text-success"></i>Needs attention</span><span class="small text-secondary">Now · COD for {{ Str::lower($period->label()) }}</span></div>
                @forelse($m['attention'] as $item)
                    <div class="d-flex align-items-center gap-3 px-3 py-2 border-bottom position-relative attention-item">
                        <span class="stat-icon tone-{{ $item['color'] }}"><i class="bi {{ $item['icon'] }}"></i></span>
                        <span class="flex-grow-1 small fw-medium">{{ $item['label'] }}</span>
                        <span class="badge rounded-pill text-bg-{{ $item['color'] }}">{{ number_format($item['count']) }}</span>
                        @if($item['href'])<a href="{{ $item['href'] }}" class="stretched-link" aria-label="{{ $item['label'] }}"></a>@endif
                    </div>
                @empty
                    <div class="empty-state"><i class="bi bi-check2-all"></i>All caught up.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center"><span class="me-auto"><i class="bi bi-wallet2 me-2 text-success"></i>Money collected per day</span><span class="small text-secondary">{{ Money::format($k['collected']['value']) }}</span></div>
                <div class="card-body">
                    @if($empty($m['trend']['collected']))
                        <div class="empty-state chart-empty"><i class="bi bi-wallet2"></i>No payments recorded in this period.</div>
                    @else
                        <div class="chart-box"><canvas data-chart="collected" role="img" aria-label="Money collected per day, total {{ Money::format($k['collected']['value']) }}"></canvas></div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center"><span class="me-auto"><i class="bi bi-pie-chart me-2 text-success"></i>Open parcels by status</span><span class="small text-secondary">Right now</span></div>
                <div class="card-body">
                    @if(empty($m['statusMix']))
                        <div class="empty-state chart-empty"><i class="bi bi-inbox"></i>No open parcels.</div>
                    @else
                        <div class="chart-box chart-box-sm"><canvas data-chart="status" role="img" aria-label="Open parcels: {{ collect($m['statusMix'])->map(fn ($s) => $s['label'].' '.$s['count'])->implode(', ') }}"></canvas></div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center">
                    <span class="me-auto"><i class="bi bi-clock-history me-2 text-success"></i>Recent parcels</span>
                    <a href="{{ route('admin.parcels.index') }}" class="small">View all</a>
                </div>
                @if($recentParcels->isEmpty())
                    <div class="empty-state"><i class="bi bi-box-seam"></i>No parcels yet. <a href="{{ route('admin.parcels.create') }}">Create the first one</a>.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead><tr><th>Tracking No</th><th>Customer</th><th class="text-end">COD</th><th>Status</th></tr></thead>
                            <tbody>
                            @foreach($recentParcels as $parcel)
                                <tr>
                                    <td><a href="{{ route('admin.parcels.show', $parcel) }}" class="font-monospace fw-semibold text-decoration-none">{{ $parcel->tracking_number }}</a></td>
                                    <td>{{ $parcel->recipient_name }}<div class="small text-secondary">{{ $parcel->city ?: $parcel->district }}</div></td>
                                    <td class="text-end text-nowrap">{{ Money::format($parcel->cod_amount) }}</td>
                                    <td><x-status-badge :status="$parcel->status" /></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card mb-3">
                <div class="card-header d-flex align-items-center"><span class="me-auto"><i class="bi bi-trophy me-2 text-success"></i>Top delivery men</span><span class="small text-secondary">{{ $period->label() }}</span></div>
                @forelse($m['topDeliveryMen'] as $i => $dm)
                    <div class="d-flex align-items-center gap-3 px-3 py-2 border-bottom">
                        <span class="avatar-circle flex-shrink-0">{{ $i + 1 }}</span>
                        <span class="flex-grow-1 fw-medium text-truncate">{{ $dm['name'] }}</span>
                        <span class="small text-secondary text-nowrap">{{ number_format($dm['delivered']) }} delivered</span>
                    </div>
                @empty
                    <div class="empty-state"><i class="bi bi-truck"></i>No deliveries in this period.</div>
                @endforelse
            </div>
            <div class="card" id="registrations">
                <div class="card-header d-flex align-items-center">
                    <span class="me-auto"><i class="bi bi-person-plus me-2 text-success"></i>Pending user registrations</span>
                    @if($pendingRegistrations->isNotEmpty())<span class="badge text-bg-warning">{{ $pendingCount }}</span>@endif
                </div>
                @forelse($pendingRegistrations as $registration)
                    <div class="d-flex align-items-center gap-3 px-3 py-2 border-bottom">
                        <span class="avatar-circle flex-shrink-0">{{ Str::upper(Str::substr($registration->name, 0, 1)) }}</span>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-medium text-truncate">{{ $registration->name }}</div>
                            <div class="small text-secondary text-truncate">{{ $registration->phone }} · {{ $registration->email }}</div>
                            <div class="small text-secondary"><x-rider-status :rider="$registration" class="me-1" />{{ $registration->created_at->diffForHumans() }}</div>
                        </div>
                        @if($registration->needsRole())
                            @include('admin.users.partials.assign-role', ['user' => $registration])
                        @else
                        <form method="POST" action="{{ route('admin.delivery-men.approve', $registration) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-success" title="Approve"><i class="bi bi-check-lg"></i><span class="d-none d-sm-inline ms-1">Approve</span></button>
                        </form>
                        @endif
                        <form method="POST" action="{{ route('admin.delivery-men.reject', $registration) }}" data-confirm="Reject {{ $registration->name }}?" data-confirm-danger>
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Reject"><i class="bi bi-x-lg"></i></button>
                        </form>
                    </div>
                @empty
                    <div class="empty-state"><i class="bi bi-person-check"></i>No pending registrations.</div>
                @endforelse
                @if($pendingCount > $pendingRegistrations->count())
                    <a href="{{ route('admin.users.index') }}" class="d-block text-center small py-2">See all {{ $pendingCount }}</a>
                @endif
            </div>
        </div>
    </div>
</x-admin-layout>
