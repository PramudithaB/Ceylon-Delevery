{{-- A rider (Delivery Man) account's state: pending, active, deactivated or rejected. --}}
@props(['rider'])
@php
    [$label, $color] = match (true) {
        $rider->role === \App\Models\User::ROLE_PENDING && $rider->status === \App\Models\User::STATUS_PENDING => ['Pending role assignment', 'warning'],
        $rider->status === \App\Models\User::STATUS_PENDING => ['Pending approval', 'warning'],
        $rider->status === \App\Models\User::STATUS_REJECTED => ['Rejected', 'danger'],
        (bool) $rider->is_active => ['Active', 'success'],
        default => ['Deactivated', 'secondary'],
    };
@endphp
<span {{ $attributes->class(["badge rounded-pill text-bg-{$color}", 'text-dark' => $color === 'warning']) }}>{{ $label }}</span>
