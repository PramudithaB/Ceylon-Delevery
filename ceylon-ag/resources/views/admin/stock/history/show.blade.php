@php use App\Enums\ImportBatchStatus; use App\Enums\PrintJobStatus; use App\Enums\StockUnitStatus; use App\Support\Money;
    $confirmed = $batch->status === ImportBatchStatus::Printed;
    $pending = $batch->status->needsPrinting();
    $total = $counts->sum();
@endphp
<x-admin-layout :title="'Batch '.$batch->batch_code" :subtitle="number_format($total).' parcels · created '.$batch->created_at->local()->format('d M Y, h:i A').' by '.($batch->creator?->name ?? '—')">
    <x-slot:actions>
        <a href="{{ route('admin.bulk-history.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Bulk Order History</a>
    </x-slot:actions>

    <div class="row g-3 mb-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                        @if($confirmed)<span class="badge rounded-pill text-bg-success fs-6">Print Confirmed</span>
                        @elseif($pending)<span class="badge rounded-pill text-bg-warning fs-6">Pending Print</span>
                        @else<x-status-badge :status="$batch->status" />@endif
                        <span class="small text-secondary">{{ number_format($printed) }} of {{ number_format($total) }} labels printed and confirmed</span>
                    </div>
                    <div class="row g-2 small">
                        @foreach(StockUnitStatus::cases() as $s)
                            @if($counts[$s->value] ?? 0)
                                <div class="col-6 col-md-4"><a href="{{ route('admin.bulk-history.show', [$batch, 'status' => $s->value]) }}" class="d-flex justify-content-between border rounded px-2 py-1 text-decoration-none text-body"><span>{{ $s->label() }}</span><strong>{{ number_format($counts[$s->value]) }}</strong></a></div>
                            @endif
                        @endforeach
                        @if($deleted)<div class="col-6 col-md-4"><span class="d-flex justify-content-between border rounded px-2 py-1 text-secondary"><span>Deleted</span><strong>{{ number_format($deleted) }}</strong></span></div>@endif
                    </div>
                    @if($pending)
                        <div class="alert alert-warning small mt-3 mb-0"><i class="bi bi-info-circle me-1"></i>These parcels are not in the warehouse yet. They move to In Warehouse only when an Admin clicks <strong>Confirm Print Completed</strong>.</div>
                    @endif
                </div>
                <div class="card-footer bg-white d-flex flex-wrap gap-2">
                    @if($total)
                        <a href="{{ route('admin.stock-imports.labels', [$batch, 'print' => 1]) }}" target="_blank" class="btn btn-ceylon btn-sm"><i class="bi bi-printer me-1"></i>Print Labels</a>
                        <a href="{{ route('admin.stock-imports.labels-pdf', $batch) }}" class="btn btn-outline-ceylon btn-sm" download><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
                    @endif
                    @if($openJob)
                        <a href="{{ route('admin.stock-print-jobs.show', $openJob) }}" class="btn btn-success btn-sm ms-auto"><i class="bi bi-check2-circle me-1"></i>Confirm Print Completed ({{ $openJob->job_code }})</a>
                    @elseif($pending)
                        <form method="POST" action="{{ route('admin.stock-imports.print', $batch) }}" class="ms-auto">@csrf
                            <button class="btn btn-success btn-sm"><i class="bi bi-check2-circle me-1"></i>Print and confirm</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header fw-semibold small"><i class="bi bi-patch-check me-1"></i>Print confirmations</div>
                @if($batch->printJobs->isEmpty())
                    <div class="card-body small text-secondary">No label print has been opened for this batch yet.</div>
                @else
                    <ul class="list-group list-group-flush small">
                        @foreach($batch->printJobs as $job)
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <a href="{{ route('admin.stock-print-jobs.show', $job) }}" class="font-monospace">{{ $job->job_code }}</a>
                                    <x-status-badge :status="$job->status" />
                                </div>
                                <div class="text-secondary">{{ $job->type === 'reprint' ? 'Reprint' : 'First print' }} · {{ number_format($job->units_count) }} labels · opened by {{ $job->opener?->name }} {{ $job->opened_at->local()->format('d M Y, h:i A') }}</div>
                                @if($job->confirmer)
                                    <div>{{ $job->status === PrintJobStatus::Confirmed ? 'Confirmed' : 'Closed' }} by <strong>{{ $job->confirmer->name }}</strong> · {{ $job->confirmed_at->local()->format('d M Y, h:i A') }}@if($job->labels_confirmed) · {{ number_format($job->labels_confirmed) }} labels @endif</div>
                                @endif
                                @if($job->notes)<div class="text-secondary">{{ $job->notes }}</div>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-0">
        <li class="nav-item"><a @class(['nav-link', 'active' => $tab === 'parcels']) href="{{ route('admin.bulk-history.show', array_filter([$batch, 'q' => $q])) }}">Parcels</a></li>
        <li class="nav-item"><a @class(['nav-link', 'active' => $tab === 'history']) href="{{ route('admin.bulk-history.show', array_filter([$batch, 'tab' => 'history', 'q' => $q])) }}">Status history</a></li>
    </ul>
    <div class="card border-top-0 rounded-top-0">
        <x-filter-bar :action="route('admin.bulk-history.show', $batch)" :keep="array_filter(['tab' => $tab === 'history' ? 'history' : null])" :collapsible="false"
                      class="border-0 border-bottom rounded-0 shadow-none mb-0"
                      search="q" :search-value="$q" search-label="Search this batch" search-placeholder="Item ID, Waybill ID, barcode, order number, customer, phone or city">
            @if($tab === 'parcels')
                <div class="filter-field">
                    <label for="b-status" class="form-label">Status</label>
                    <select id="b-status" name="status" class="form-select form-select-sm" data-autosubmit>
                        <option value="">Any status</option>
                        @foreach(StockUnitStatus::cases() as $s)
                            @if($counts[$s->value] ?? 0)<option value="{{ $s->value }}" @selected($status === $s)>{{ $s->label() }}</option>@endif
                        @endforeach
                    </select>
                </div>
            @endif
        </x-filter-bar>

        @if($tab === 'parcels')
            @if($parcels->isEmpty())
                <div class="empty-state"><i class="bi bi-box-seam"></i>No parcels match.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light"><tr><th>Item ID</th><th>Waybill ID</th><th>Barcode</th><th>Order</th><th>Customer</th><th>Address</th><th>Phone</th><th>City</th><th class="text-end">COD</th><th>Remarks</th><th>Status</th></tr></thead>
                        <tbody>
                        @foreach($parcels as $p)
                            <tr @class(['text-secondary' => $p->trashed()])>
                                <td class="font-monospace fw-semibold">@if($p->trashed()){{ $p->unit_code }}@else<a href="{{ route('admin.stock-units.show', $p) }}">{{ $p->unit_code }}</a>@endif</td>
                                <td class="font-monospace">{{ $p->waybill_code }}</td>
                                <td class="font-monospace">{{ $p->barcode }}</td>
                                <td>{{ $p->order_number ?? $p->deleted_order_number }}</td>
                                <td>{{ $p->customer_name }}</td>
                                <td style="min-width:12rem">{{ $p->customer_address }}</td>
                                <td class="text-nowrap">{{ collect([$p->customer_phone, $p->customer_phone_2])->filter()->implode(' / ') }}</td>
                                <td>{{ $p->city }}</td>
                                <td class="text-end text-nowrap">{{ Money::format($p->cod_amount) }}</td>
                                <td>{{ $p->remarks }}</td>
                                <td class="text-nowrap">
                                    @if($p->trashed())<span class="badge rounded-pill text-bg-light border">Deleted</span>@else<x-status-badge :status="$p->status" />@endif
                                    @if($p->rider)<div class="text-secondary">{{ $p->rider->name }}</div>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-white">{{ $parcels->links() }}</div>
            @endif
        @else
            @if($history->isEmpty())
                <div class="empty-state"><i class="bi bi-list-columns-reverse"></i>No status changes match.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light"><tr><th>When</th><th>Item ID</th><th>Order / customer</th><th>From</th><th>To</th><th>By</th><th>Note</th></tr></thead>
                        <tbody>
                        @foreach($history as $m)
                            <tr>
                                <td class="text-nowrap">{{ $m->created_at->local()->format('d M Y, h:i A') }}</td>
                                <td class="font-monospace">{{ $m->unit?->unit_code }}</td>
                                <td>{{ $m->unit?->order_number }}<div class="text-secondary">{{ $m->unit?->customer_name }}</div></td>
                                <td>@if($m->from_status)<x-status-badge :status="$m->from_status" />@else<span class="text-secondary">—</span>@endif</td>
                                <td><x-status-badge :status="$m->to_status" /></td>
                                <td>{{ $m->user?->name ?? 'System' }}</td>
                                <td class="text-secondary">{{ $m->notes }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-white">{{ $history->links() }}</div>
            @endif
        @endif
    </div>
</x-admin-layout>
