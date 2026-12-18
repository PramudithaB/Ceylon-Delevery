@props(['number', 'icon', 'title'])
<li {{ $attributes->class(['step-card']) }}>
    <div class="d-flex align-items-center justify-content-between mb-3">
        <span class="step-icon" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
        <span class="step-number" aria-hidden="true">{{ $number }}</span>
    </div>
    <h3 class="h5 fw-bold mb-2"><span class="visually-hidden">Step {{ ltrim($number, '0') }}: </span>{{ $title }}</h3>
    <p class="text-secondary mb-0">{{ $slot }}</p>
</li>
