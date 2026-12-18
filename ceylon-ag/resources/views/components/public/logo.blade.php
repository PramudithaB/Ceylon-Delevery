@props(['size' => 44, 'light' => false])
<span {{ $attributes->class(['public-logo d-inline-flex align-items-center gap-2']) }}>
    <picture>
        <source srcset="{{ asset('images/brand/ceylon-ag-logo-96.webp') }} 1x, {{ asset('images/brand/ceylon-ag-logo-192.webp') }} 2x" type="image/webp">
        <img src="{{ asset('images/brand/ceylon-ag-logo-96.jpg') }}" srcset="{{ asset('images/brand/ceylon-ag-logo-192.jpg') }} 2x" width="{{ $size }}" height="{{ $size }}" alt="" class="rounded-circle public-logo-img">
    </picture>
    <span class="lh-1">
        <span @class(['d-block fw-bold public-logo-name', 'text-white' => $light])>Ceylon AG</span>
        <span @class(['d-block public-logo-tag', 'text-white-50' => $light, 'text-secondary' => ! $light])>Parcel Delivery</span>
    </span>
</span>
