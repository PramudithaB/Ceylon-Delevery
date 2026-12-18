@props(['title' => 'My Dashboard', 'back' => null])
@php
    $tabs = [
        ['Home', 'delivery.dashboard', 'delivery.dashboard', 'bi-house'],
        ['Parcels', 'delivery.parcels.index', 'delivery.parcels.*', 'bi-box-seam'],
        ['Money', 'delivery.money', 'delivery.money', 'bi-wallet2'],
        ['Profile', 'profile.edit', 'profile.*', 'bi-person'],
    ];
    // The same items in the sidebar (wide screens). Riders only see their own pages.
    $nav = [
        'Overview' => [['Home', 'delivery.dashboard', 'delivery.dashboard', 'bi-house']],
        'Deliveries' => [['My Parcels', 'delivery.parcels.index', 'delivery.parcels.*', 'bi-box-seam']],
        'Money' => [['My Money', 'delivery.money', 'delivery.money', 'bi-wallet2']],
        'Settings' => [['My Profile', 'profile.edit', 'profile.*', 'bi-person-gear']],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#14532d">
    <title>{{ $title }} · Ceylon AG Rider</title>
    <link rel="icon" href="{{ asset('images/brand/ceylon-ag-logo.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="rider-body">
<x-ui-shell />
<div class="rider-shell">
    <x-sidebar :groups="$nav" id="riderSidebar" home="delivery.dashboard" subtitle="Rider" class="rider-sidebar" :footer="auth()->user()->name.' · Rider'" />
    <div class="rider-content">
        <header class="rider-top">
            <div class="rider-wrap d-flex align-items-center gap-2">
                @if($back)
                    <a href="{{ $back }}" class="btn btn-sm text-white px-1" aria-label="Back"><i class="bi bi-chevron-left fs-5"></i></a>
                @else
                    <img src="{{ asset('images/brand/ceylon-ag-logo-96.webp') }}" alt="" width="34" height="34" class="rounded-circle bg-white">
                @endif
                <div class="min-w-0 me-auto">
                    <div class="fw-bold lh-1 text-truncate">{{ $title }}</div>
                    <div class="small text-white-50 text-truncate">{{ auth()->user()->name }} · Rider</div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-light"><i class="bi bi-box-arrow-right"></i><span class="d-none d-sm-inline ms-1">Log out</span><span class="visually-hidden d-sm-none">Log out</span></button>
                </form>
            </div>
        </header>

        <main class="rider-wrap rider-main">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</div>

<nav class="rider-tabs" aria-label="Rider menu">
    <div class="rider-wrap d-flex">
        @foreach($tabs as [$label, $route, $pattern, $icon])
            <a href="{{ route($route) }}" @class(['rider-tab', 'active' => request()->routeIs($pattern)]) @if(request()->routeIs($pattern)) aria-current="page" @endif>
                <i class="bi {{ $icon }}"></i><span>{{ $label }}</span>
            </a>
        @endforeach
    </div>
</nav>
@stack('scripts')
</body>
</html>
