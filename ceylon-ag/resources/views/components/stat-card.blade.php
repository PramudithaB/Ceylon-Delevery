@props(['label', 'value', 'icon' => 'bi-box', 'color' => 'success', 'href' => null])
<div class="card stat-card h-100">
    <div class="card-body d-flex align-items-center gap-3">
        <span class="stat-icon tone-{{ $color }}" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
        <div class="min-w-0">
            <div class="stat-label text-truncate">{{ $label }}</div>
            <div class="stat-value lh-sm text-nowrap text-truncate" title="{{ $value }}">{{ $value }}</div>
        </div>
    </div>
    @if($href)<a href="{{ $href }}" class="stretched-link" aria-label="{{ $label }}"></a>@endif
</div>
