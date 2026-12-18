@props(['status'])
@php
    // One colour per status everywhere (the status enum decides it); ui.css draws the soft pill.
    $label = $status?->label() ?? '—';
    $color = is_object($status) && method_exists($status, 'color') ? $status->color() : 'secondary';
@endphp
<span {{ $attributes->class(["badge rounded-pill status-dot text-bg-{$color}"]) }}>{{ $label }}</span>
