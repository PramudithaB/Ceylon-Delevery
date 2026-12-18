{{-- Finance section tabs --}}
<ul class="nav nav-pills finance-tabs mb-3 flex-nowrap overflow-auto">
    @foreach([['Finance', 'admin.finance.index', 'admin.finance.index|admin.finance.riders.*|admin.finance.settlements.*', 'bi-wallet2'], ['Customer COD collections', 'admin.finance.collections.index', 'admin.finance.collections.*', 'bi-cash-stack'], ['Reports', 'admin.finance.reports', 'admin.finance.reports*', 'bi-graph-up']] as [$label, $route, $pattern, $icon])
        <li class="nav-item"><a href="{{ route($route) }}" @class(['nav-link text-nowrap', 'active' => request()->routeIs(...explode('|', $pattern))])><i class="bi {{ $icon }} me-1"></i>{{ $label }}</a></li>
    @endforeach
</ul>
