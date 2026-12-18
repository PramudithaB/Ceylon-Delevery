@php use App\Http\Controllers\Delivery\RiderParcelController; @endphp
<x-rider-layout title="My Parcels">
    <x-filter-bar :action="route('delivery.parcels.index')" dates="period" :period="$period" :keep="['status' => $status]" :collapsible="false" class="rider-filter"
                  search="q" :search-value="$filters['q'] ?? ''" search-label="Search my parcels" search-placeholder="Order, Waybill, Item ID, name or phone" />

    <div class="rider-chips mb-3" role="tablist" aria-label="Status">
        @foreach(RiderParcelController::FILTERS as $value => $label)
            @php $n = $value === 'all' ? $counts->sum() : ($counts[$value] ?? 0); @endphp
            <a href="{{ route('delivery.parcels.index', array_filter(['status' => $value, 'q' => $filters['q'] ?? null] + $period->query())) }}"
               @class(['btn btn-sm rounded-pill', 'btn-ceylon' => $status === $value, 'btn-light border' => $status !== $value]) role="tab" aria-selected="{{ $status === $value ? 'true' : 'false' }}">
                {{ $label }} <span class="badge rounded-pill text-bg-light ms-1">{{ $n }}</span>
            </a>
        @endforeach
    </div>


    @forelse($parcels as $unit)
        <x-rider-parcel-card :unit="$unit" class="mb-2" />
    @empty
        <div class="card"><div class="empty-state"><i class="bi bi-box-seam"></i>{{ ($filters['q'] ?? null) || $period->preset !== 'all' ? 'No parcels match.' : 'No parcels here.' }}</div></div>
    @endforelse
    @if($parcels->hasPages())<div class="mt-3">{{ $parcels->links() }}</div>@endif
</x-rider-layout>
