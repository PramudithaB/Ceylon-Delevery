@props(['title' => 'Dashboard', 'subtitle' => null])
@php
    // Modules appear in the sidebar as soon as their routes exist.
    // Sidebar sections. Admin pages only; riders get their own items in the rider layout.
    $nav = [
        'Overview' => [
            ['Dashboard', 'admin.dashboard', 'admin.dashboard', 'bi-grid-1x2'],
        ],
        'Orders' => [
            ['Parcels', 'admin.parcels.index', 'admin.parcels.*', 'bi-box-seam'],
            ['Bulk Order Entry', 'admin.order-entry.create', 'admin.order-entry.*|admin.stock-imports.*|admin.stock-print-jobs.*', 'bi-table'],
            ['Bulk Order History', 'admin.bulk-history.index', 'admin.bulk-history.*', 'bi-clock-history'],
        ],
        'Delivery' => [
            ['In Warehouse', 'admin.warehouse.index', 'admin.warehouse.*|admin.stock-units.*', 'bi-building'],
            ['Shipping', 'admin.shipping.index', 'admin.shipping.*', 'bi-truck'],
            ['Returned', 'admin.returned.index', 'admin.returned.*', 'bi-arrow-return-left'],
            ['Rescheduled', 'admin.rescheduled.index', 'admin.rescheduled.*', 'bi-calendar-event'],
            ['Successfully Delivered', 'admin.delivered.index', 'admin.delivered.*', 'bi-check2-circle'],
        ],
        'Riders' => [
            ['Riders', 'admin.riders.index', 'admin.riders.*', 'bi-person-badge'],
            ['Assign Parcels', 'admin.assignments.index', 'admin.assignments.*', 'bi-diagram-3'],
            ['Rider Reconciliation', 'admin.reconciliation.index', 'admin.reconciliation.*', 'bi-clipboard-check'],
        ],
        'Finance' => [
            ['Finance', 'admin.finance.index', 'admin.finance.*|!admin.finance.reports*|!admin.finance.collections.*', 'bi-cash-coin'],
            ['COD Collections', 'admin.finance.collections.index', 'admin.finance.collections.*', 'bi-wallet2'],
        ],
        'Reports' => [
            ['Finance Reports', 'admin.finance.reports', 'admin.finance.reports*', 'bi-graph-up'],
        ],
        'Settings' => [
            ['Users', 'admin.users.index', 'admin.users.*', 'bi-people'],
            ['Item API', 'admin.api-clients.index', 'admin.api-*', 'bi-plug'],
            ['My Profile', 'profile.edit', 'profile.*', 'bi-person-gear'],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · Ceylon AG</title>
    <link rel="icon" href="{{ asset('images/brand/ceylon-ag-logo.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-body">
<x-ui-shell />
<div class="admin-shell">
    <x-sidebar :groups="$nav" id="adminSidebar" home="admin.dashboard" class="admin-sidebar" :footer="'© '.date('Y').' Ceylon AG · Admin'" />

    <div class="admin-main">
        <header class="admin-topbar">
            <button class="admin-menu-btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="Open menu">
                <i class="bi bi-list fs-5"></i>
            </button>
            <div class="me-auto min-w-0">
                <h1 class="page-title text-truncate">{{ $title }}</h1>
                @if($subtitle)<div class="page-subtitle text-truncate">{{ $subtitle }}</div>@endif
            </div>
            @isset($actions)
                <div class="d-none d-md-flex gap-2 me-1">{{ $actions }}</div>
            @endisset
            <div class="dropdown">
                <button class="user-menu-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="avatar-circle">{{ Str::upper(Str::substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="d-none d-sm-inline">{{ auth()->user()->name }}</span>
                    <i class="bi bi-chevron-down small text-secondary"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li class="px-3 pt-1 pb-2 small"><div class="fw-semibold">{{ auth()->user()->name }}</div><div class="text-secondary">Admin</div></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-person me-2"></i>Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Log out</button>
                        </form>
                    </li>
                </ul>
            </div>
        </header>

        <main class="admin-content">
            @isset($actions)
                <div class="d-flex d-md-none flex-wrap gap-2 mb-3">{{ $actions }}</div>
            @endisset
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
