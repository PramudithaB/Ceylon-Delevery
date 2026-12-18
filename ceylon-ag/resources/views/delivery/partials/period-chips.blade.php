{{-- Rider date filter: Today, Yesterday, This week, This month, Last month, All, or a custom range. $period, $route, $keep --}}
<x-filter-bar :action="route($route)" dates="period" :period="$period" :keep="$keep ?? []" :collapsible="false" class="rider-filter" />
