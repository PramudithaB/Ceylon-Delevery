@props(['code', 'height' => 60, 'widthFactor' => 2])
<div {{ $attributes->class('barcode-svg') }} role="img" aria-label="Barcode {{ $code }}">
    {!! app(\App\Services\BarcodeService::class)->svg($code, $widthFactor, $height) !!}
</div>
