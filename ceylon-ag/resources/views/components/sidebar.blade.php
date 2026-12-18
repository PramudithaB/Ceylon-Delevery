{{--
    The dark-green sidebar shared by the Admin and Rider layouts. Each layout passes only the
    items its role may use; items whose route does not exist are left out.

    $groups: ['Section' => [[label, route name, active patterns, icon], …], …]
    Active patterns: route names separated by |, a leading ! excludes (e.g. 'admin.finance.*|!admin.finance.reports*').
--}}
@props(['groups', 'id' => 'appSidebar', 'home', 'subtitle' => 'Delivery Management', 'footer' => null])
@php
    $isActive = function (string $patterns): bool {
        $parts = explode('|', $patterns);
        $exclude = array_map(fn ($p) => substr($p, 1), array_filter($parts, fn ($p) => str_starts_with($p, '!')));
        $include = array_filter($parts, fn ($p) => ! str_starts_with($p, '!'));

        return request()->routeIs(...$include) && ! ($exclude && request()->routeIs(...$exclude));
    };
@endphp
<aside {{ $attributes->class(['offcanvas-lg offcanvas-start app-sidebar']) }} tabindex="-1" id="{{ $id }}" aria-labelledby="{{ $id }}-label">
    <div class="sidebar-brand">
        <a href="{{ route($home) }}" class="sidebar-brand-link" id="{{ $id }}-label">
            <img src="{{ asset('images/brand/ceylon-ag-logo-96.webp') }}" alt="Ceylon AG logo" width="42" height="42" class="sidebar-logo">
            <span class="min-w-0">
                <span class="sidebar-name">Ceylon AG</span>
                <span class="sidebar-sub">{{ $subtitle }}</span>
            </span>
        </a>
        <button type="button" class="sidebar-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#{{ $id }}" aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
    </div>
    <nav class="sidebar-nav" aria-label="Main menu">
        @foreach($groups as $group => $items)
            @php $items = array_values(array_filter($items, fn ($i) => Route::has($i[1]))); @endphp
            @continue(! $items)
            <div class="sidebar-section">
                <div class="sidebar-heading">{{ $group }}</div>
                @foreach($items as [$label, $route, $pattern, $icon])
                    @php $active = $isActive($pattern); @endphp
                    <a href="{{ route($route) }}" @class(['sidebar-link', 'active' => $active]) @if($active) aria-current="page" @endif>
                        <i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach
    </nav>
    <div class="sidebar-foot">{{ $footer ?? '© '.date('Y').' Ceylon AG' }}</div>
</aside>
