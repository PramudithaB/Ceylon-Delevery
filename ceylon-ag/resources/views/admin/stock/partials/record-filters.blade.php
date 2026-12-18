{{-- Filter bar shared by In Warehouse, Shipping, Returned, Rescheduled and Delivered. $route, $filters, $cities, $riders (optional), $dateLabel --}}
<x-filter-bar :action="route($route)" dates="range" :from="$filters['from'] ?? null" :to="$filters['to'] ?? null" :date-label="$dateLabel"
              search="q" :search-value="$filters['q'] ?? ''" search-placeholder="Barcode, Item ID, Waybill ID, order number, customer or phone"
              :keep="array_filter(['batch' => $filters['batch'] ?? null])">
    <div class="filter-field">
        <label class="form-label" for="f-city">City</label>
        <select id="f-city" name="city" class="form-select form-select-sm" data-autosubmit>
            <option value="">All cities</option>
            @foreach($cities as $c)<option value="{{ $c }}" @selected(($filters['city'] ?? null) === $c)>{{ $c }}</option>@endforeach
        </select>
    </div>
    @isset($riders)
        <div class="filter-field">
            <label class="form-label" for="f-rider">Rider</label>
            <select id="f-rider" name="rider" class="form-select form-select-sm" data-autosubmit>
                <option value="">All riders</option>
                @foreach($riders as $r)<option value="{{ $r->id }}" @selected((int) ($filters['rider'] ?? 0) === $r->id)>{{ $r->name }}{{ $r->is_active ? '' : ' (deactivated)' }}</option>@endforeach
            </select>
        </div>
    @endisset
    @isset($filters['batch'])
        <x-slot:chips>
            <div class="filter-chips">
                <span class="filter-chip font-monospace">Batch {{ $filters['batch'] }}
                    <a href="{{ route($route, collect($filters)->except('batch')->all()) }}" aria-label="Show all batches"><i class="bi bi-x"></i></a></span>
            </div>
        </x-slot:chips>
    @endisset
</x-filter-bar>
