@php use App\Enums\ImportBatchStatus; @endphp
<x-admin-layout title="Bulk Order History" subtitle="Every saved bulk order batch, its parcels and its label printing">
    <x-slot:actions>
        <a href="{{ route('admin.order-entry.create') }}" class="btn btn-ceylon btn-sm"><i class="bi bi-plus-lg me-1"></i>New bulk order</a>
    </x-slot:actions>

    <x-filter-bar :action="route('admin.bulk-history.index')" dates="period" :period="$period" date-label="Created"
                  search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Batch ID, order number, Waybill ID, Item ID or customer name">
        <div class="filter-field">
            <label for="h-admin" class="form-label">Created by</label>
            <select id="h-admin" name="admin" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any Admin</option>
                @foreach($admins as $a)<option value="{{ $a->id }}" @selected((int) ($filters['admin'] ?? 0) === $a->id)>{{ $a->name }}</option>@endforeach
            </select>
        </div>
        <div class="filter-field">
            <label for="h-print" class="form-label">Print status</label>
            <select id="h-print" name="print" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any</option>
                <option value="pending" @selected(($filters['print'] ?? '') === 'pending')>Pending Print</option>
                <option value="confirmed" @selected(($filters['print'] ?? '') === 'confirmed')>Print Confirmed</option>
            </select>
        </div>
    </x-filter-bar>



    <div class="card">
        <div class="card-header d-flex justify-content-between"><span class="fw-semibold">Batches</span><span class="small text-secondary">{{ number_format($batches->total()) }}</span></div>
        @if($batches->isEmpty())
            <div class="empty-state"><i class="bi bi-clock-history"></i>No saved bulk orders match these filters.</div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light"><tr><th>Batch</th><th>Created</th><th>By</th><th class="text-end">Parcels</th><th class="text-end">Labels confirmed</th><th>Print status</th><th>Where the parcels are</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    @foreach($batches as $b)
                        @php
                            $confirmed = $b->status === ImportBatchStatus::Printed;
                            $pending = in_array($b->status, [ImportBatchStatus::PendingPrint, ImportBatchStatus::Printing, ImportBatchStatus::PrintFailed], true);
                        @endphp
                        <tr>
                            <td class="font-monospace fw-semibold"><a href="{{ route('admin.bulk-history.show', $b) }}">{{ $b->batch_code }}</a></td>
                            <td class="text-nowrap">{{ $b->created_at->local()->format('d M Y') }}<div class="text-secondary">{{ $b->created_at->local()->format('h:i A') }}</div></td>
                            <td>{{ $b->creator?->name ?? '—' }}</td>
                            <td class="text-end">{{ number_format($b->parcels) }}</td>
                            <td class="text-end">{{ number_format($b->printed) }} / {{ number_format($b->parcels) }}</td>
                            <td>
                                @if($confirmed)
                                    <span class="badge rounded-pill text-bg-success">Print Confirmed</span>
                                    <div class="text-secondary">{{ $b->printer?->name }} · {{ $b->printed_at?->local()->format('d M, h:i A') }}</div>
                                @elseif($pending)
                                    <span class="badge rounded-pill text-bg-warning">Pending Print</span>
                                    @if($b->status === ImportBatchStatus::PrintFailed)<div class="text-danger">Last print failed</div>@endif
                                @else
                                    <x-status-badge :status="$b->status" />
                                @endif
                            </td>
                            <td class="text-nowrap">
                                @if($pending)
                                    <span class="text-secondary">Not in the warehouse yet</span>
                                @else
                                    @foreach(['in_warehouse' => 'In Warehouse', 'out' => 'Shipping', 'delivered' => 'Delivered', 'returned' => 'Returned / Rescheduled'] as $k => $label)
                                        @if($b->{$k})<div>{{ $label }}: <strong>{{ number_format($b->{$k}) }}</strong></div>@endif
                                    @endforeach
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.bulk-history.show', $b) }}" class="btn btn-light border btn-sm" title="View batch details"><i class="bi bi-eye"></i><span class="visually-hidden">View {{ $b->batch_code }}</span></a>
                                @if($b->parcels)
                                    <a href="{{ route('admin.stock-imports.labels', [$b, 'print' => 1]) }}" target="_blank" class="btn btn-light border btn-sm" title="Print Labels"><i class="bi bi-printer"></i><span class="visually-hidden">Print labels of {{ $b->batch_code }}</span></a>
                                    <a href="{{ route('admin.stock-imports.labels-pdf', $b) }}" class="btn btn-light border btn-sm" title="Download PDF" download><i class="bi bi-file-earmark-pdf"></i><span class="visually-hidden">Download PDF of {{ $b->batch_code }}</span></a>
                                @endif
                                <a href="{{ route('admin.bulk-history.show', [$b, 'tab' => 'history']) }}" class="btn btn-light border btn-sm" title="Status history"><i class="bi bi-list-columns-reverse"></i><span class="visually-hidden">Status history of {{ $b->batch_code }}</span></a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">{{ $batches->links() }}</div>
        @endif
    </div>
</x-admin-layout>
