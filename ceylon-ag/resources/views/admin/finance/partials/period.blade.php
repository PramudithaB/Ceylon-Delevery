{{-- Date filter bar for finance pages without other filters. $period, $route, $routeParams, $keep, $clear --}}
<x-filter-bar :action="route($route, $routeParams ?? [])" dates="period" :period="$period" :keep="$keep ?? []" :clear="$clear ?? null" />
