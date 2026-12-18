@props(['icon', 'title'])
<div {{ $attributes->class(['feature-card h-100']) }}>
    <span class="feature-icon" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
    <h3 class="h5 fw-bold mt-3 mb-2">{{ $title }}</h3>
    <p class="text-secondary mb-0">{{ $slot }}</p>
</div>
