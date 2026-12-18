@php
    use App\Enums\ParcelStatus;
    use App\Enums\PaymentMethod;
    use App\Enums\PaymentStatus;
    use App\Support\Money;
    $activeFilters = collect($filters)->except('q')->count();
@endphp
<x-admin-layout title="Parcels" subtitle="Create, track and print parcels">
    <x-slot:actions>
        <a href="{{ route('admin.parcels.export', request()->query()) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download me-1"></i>Export CSV</a>
        <a href="{{ route('admin.parcels.create') }}" class="btn btn-ceylon btn-sm"><i class="bi bi-plus-lg me-1"></i>New Parcel</a>
    </x-slot:actions>

    <x-filter-bar :action="route('admin.parcels.index')" dates="range" :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" date-label="Created"
                  search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Tracking no, name or phone" :keep="array_filter(['status' => $filters['status'] ?? null])">
        <div class="filter-field">
            <label class="form-label" for="f-dm">Delivery man</label>
            <select id="f-dm" name="delivery_man" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any</option>
                <option value="none" @selected(($filters['delivery_man'] ?? '') === 'none')>Not assigned</option>
                @foreach($deliveryMen as $dm)<option value="{{ $dm->id }}" @selected(($filters['delivery_man'] ?? '') == $dm->id)>{{ $dm->name }}</option>@endforeach
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label" for="f-pay">Payment</label>
            <select id="f-pay" name="payment_status" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any</option>
                @foreach(PaymentStatus::options() as $value => $label)<option value="{{ $value }}" @selected(($filters['payment_status'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label" for="f-method">Method</label>
            <select id="f-method" name="payment_method" class="form-select form-select-sm" data-autosubmit>
                <option value="">Any</option>
                @foreach(PaymentMethod::options() as $value => $label)<option value="{{ $value }}" @selected(($filters['payment_method'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
    </x-filter-bar>

    {{-- Status quick filters --}}
    <div class="d-flex gap-2 overflow-auto pb-2 mb-3">
        <a href="{{ route('admin.parcels.index', collect($filters)->except('status')->all()) }}"
           @class(['btn btn-sm text-nowrap', 'btn-ceylon' => empty($filters['status']), 'btn-light border' => ! empty($filters['status'])])>
            All <span class="badge text-bg-light ms-1">{{ $counts->sum() }}</span>
        </a>
        @foreach(ParcelStatus::cases() as $status)
            <a href="{{ route('admin.parcels.index', [...$filters, 'status' => $status->value]) }}"
               @class(['btn btn-sm text-nowrap', 'btn-ceylon' => ($filters['status'] ?? null) === $status->value, 'btn-light border' => ($filters['status'] ?? null) !== $status->value])>
                {{ $status->label() }} <span class="badge text-bg-light ms-1">{{ $counts[$status->value] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('admin.parcels.labels') }}" target="_blank" id="bulkLabels">
        <div class="card">
            <div class="card-header d-flex flex-wrap align-items-center gap-2 py-2">
                <span class="me-auto">{{ number_format($parcels->total()) }} {{ Str::plural('parcel', $parcels->total()) }}</span>
                <button type="submit" class="btn btn-sm btn-outline-ceylon" id="bulkPrintBtn" disabled>
                    <i class="bi bi-printer me-1"></i>Print selected labels <span id="bulkCount"></span>
                </button>
            </div>
            @if($parcels->isEmpty())
                <div class="empty-state">
                    <i class="bi bi-box-seam"></i>
                    @if($filters)
                        No parcels match these filters.
                    @else
                        No parcels yet. <a href="{{ route('admin.parcels.create') }}">Create the first one</a>.
                    @endif
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th style="width:36px"><input type="checkbox" class="form-check-input" id="selectAll" aria-label="Select all"></th>
                            <th>Tracking No</th>
                            <th>Customer</th>
                            <th class="d-none d-lg-table-cell">Products</th>
                            <th class="text-end">Total / COD</th>
                            <th>Status</th>
                            <th class="d-none d-md-table-cell">Delivery Man</th>
                            <th class="d-none d-xl-table-cell">Created</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($parcels as $parcel)
                            <tr>
                                <td><input type="checkbox" class="form-check-input row-check" name="ids[]" value="{{ $parcel->id }}" aria-label="Select {{ $parcel->tracking_number }}"></td>
                                <td>
                                    <a href="{{ route('admin.parcels.show', $parcel) }}" class="fw-semibold text-decoration-none font-monospace">{{ $parcel->tracking_number }}</a>
                                    <div class="small"><x-status-badge :status="$parcel->payment_status" /></div>
                                </td>
                                <td class="min-w-0">
                                    <div class="fw-medium">{{ $parcel->recipient_name }}</div>
                                    <div class="small text-secondary">{{ $parcel->recipient_phone }} · {{ $parcel->city ?: $parcel->district }}</div>
                                </td>
                                <td class="d-none d-lg-table-cell small">
                                    {{ $parcel->items->map(fn ($i) => $i->product_name.' × '.$i->quantity)->implode(', ') }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="fw-semibold">{{ Money::format($parcel->total_amount) }}</div>
                                    <div class="small text-secondary">COD {{ Money::format($parcel->cod_amount) }}</div>
                                </td>
                                <td><x-status-badge :status="$parcel->status" /></td>
                                <td class="d-none d-md-table-cell small">{{ $parcel->deliveryMan?->name ?? '—' }}</td>
                                <td class="d-none d-xl-table-cell small text-secondary text-nowrap">{{ $parcel->created_at->local()->format('d M Y, H:i') }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('admin.parcels.label', $parcel) }}" target="_blank" class="btn btn-sm btn-light border" title="Print label"><i class="bi bi-printer"></i></a>
                                    <a href="{{ route('admin.parcels.show', $parcel) }}" class="btn btn-sm btn-light border" title="View"><i class="bi bi-eye"></i></a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </form>

    <div class="mt-3">{{ $parcels->links('pagination::bootstrap-5') }}</div>

    @push('scripts')
    <script>
        (() => {
            const checks = [...document.querySelectorAll('.row-check')];
            const all = document.getElementById('selectAll');
            const btn = document.getElementById('bulkPrintBtn');
            const count = document.getElementById('bulkCount');
            const refresh = () => {
                const n = checks.filter(c => c.checked).length;
                btn.disabled = n === 0;
                count.textContent = n ? `(${n})` : '';
                if (all) all.checked = n > 0 && n === checks.length;
            };
            all?.addEventListener('change', () => { checks.forEach(c => c.checked = all.checked); refresh(); });
            checks.forEach(c => c.addEventListener('change', refresh));
        })();
    </script>
    @endpush
</x-admin-layout>
