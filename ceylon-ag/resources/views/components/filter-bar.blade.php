{{--
    The filter bar at the top of list pages. One form; every filter works on the server.

    <x-filter-bar :action="route('admin.x.index')" dates="period" :period="$period" search="q" :search-value="$filters['q'] ?? ''"
                  search-placeholder="Order number, customer…" :applied="$filters !== []">
        <div class="filter-field"> <label class="form-label" for="f-rider">Rider</label> <select …> </div>
    </x-filter-bar>

    dates:  'period' — pages using App\Support\Filters\Period (?period=today|…|custom&from&to)
            'range'  — pages filtering with ?from=&to= only (presets fill both dates)
            null     — no dates
    keep:   extra query values to carry along (hidden inputs), e.g. ['tab' => 'history']
    clear:  where "Clear filters" goes (defaults to the action without any query)
--}}
@props([
    'action',
    'dates' => null,
    'period' => null,
    'from' => null,
    'to' => null,
    'dateLabel' => 'Date',
    'search' => null,
    'searchValue' => '',
    'searchPlaceholder' => 'Search…',
    'searchLabel' => 'Search',
    'keep' => [],
    'clear' => null,
    'applied' => null,
    'apply' => true,
    'collapsible' => true,
])
@php
    use App\Support\Filters\Period;
    use Illuminate\Support\Arr;

    $query = Arr::except(request()->query(), ['page']);
    $href = fn (array $q) => $action.(($q = array_filter($q, fn ($v) => $v !== null && $v !== '')) ? '?'.Arr::query($q) : '');
    $presets = Arr::except(Period::PRESETS, ['custom']);

    if ($dates === 'period' && $period) {
        $current = $period->preset;
        $customFrom = $current === 'custom' ? $period->firstDay()?->toDateString() : '';
        $customTo = $current === 'custom' ? $period->lastDay()?->toDateString() : '';
        $summary = $period->label();
    } elseif ($dates === 'range') {
        // Only real Y-m-d dates count; anything else in the address is ignored here.
        $valid = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
        $from = $valid($from) ? $from : null;
        $to = $valid($to) ? $to : null;
        $current = ($from || $to) ? (Period::presetFor($from, $to) ?? 'custom') : 'all';
        $customFrom = $from;
        $customTo = $to;
        $summary = match (true) {
            $current === 'all' => 'All dates',
            $current !== 'custom' => $presets[$current],
            default => trim(($from ? \Carbon\Carbon::parse($from)->format('d M Y') : '…').' – '.($to ? \Carbon\Carbon::parse($to)->format('d M Y') : '…')),
        };
    }
    $applied ??= collect($query)->except(array_keys($keep))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $clear ??= $href($keep);
    $hasBody = trim($slot) !== '' || $search;
    $id = 'fb-'.substr(md5($action.json_encode($keep)), 0, 6);
@endphp
<form method="GET" action="{{ $action }}" {{ $attributes->class(['filter-bar', 'collapsible' => $collapsible && $hasBody, 'open' => $collapsible && $applied]) }} data-filter-bar role="search" aria-label="Filters">
    @foreach($keep as $k => $v)
        @if($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
    @endforeach

    @if($dates)
        <div class="filter-bar-dates">
            <div class="segmented" role="group" aria-label="{{ $dateLabel }} range">
                @foreach($presets as $value => $label)
                    @php
                        $target = $dates === 'period'
                            ? $href(array_merge(Arr::except($query, ['from', 'to']), ['period' => $value === 'all' && $current === 'all' ? 'all' : $value]))
                            : $href(array_merge(Arr::except($query, ['from', 'to', 'period']), $value === 'all' ? [] : ['from' => Period::presetDates()[$value][0], 'to' => Period::presetDates()[$value][1]]));
                    @endphp
                    <a href="{{ $target }}" @class(['active' => $current === $value]) @if($current === $value) aria-current="true" @endif>{{ $value === 'all' ? 'All' : $label }}</a>
                @endforeach
            </div>
            <div class="date-range">
                @if($dates === 'period')<input type="hidden" name="period" value="{{ $current }}">@endif
                <label class="visually-hidden" for="{{ $id }}-from">{{ $dateLabel }} from</label>
                <input type="date" id="{{ $id }}-from" name="from" value="{{ $customFrom }}" max="{{ \App\Support\LocalTime::date() }}" class="form-control form-control-sm" title="{{ $dateLabel }} from">
                <span class="date-range-sep">to</span>
                <label class="visually-hidden" for="{{ $id }}-to">{{ $dateLabel }} to</label>
                <input type="date" id="{{ $id }}-to" name="to" value="{{ $customTo }}" class="form-control form-control-sm" title="{{ $dateLabel }} to">
                @unless($hasBody)<button class="btn btn-sm btn-light">Apply</button>@endunless
            </div>
            <span class="filter-summary"><i class="bi bi-calendar3 me-1"></i>{{ $dateLabel }}: {{ $summary }}</span>
            @if(! $hasBody && $applied)<a href="{{ $clear }}" class="btn btn-sm btn-link px-1"><i class="bi bi-x-circle me-1"></i>Clear</a>@endif
        </div>
    @endif

    @if($hasBody)
        @if($collapsible)
            <button type="button" class="filter-toggle" aria-expanded="{{ $applied ? 'true' : 'false' }}">
                <span><i class="bi bi-sliders me-2"></i>Filters @if($applied)<span class="badge rounded-pill text-bg-success ms-1">On</span>@endif</span>
                <i class="bi bi-chevron-down"></i>
            </button>
        @endif
        <div class="filter-bar-body">
            @if($search)
                <div class="filter-field grow">
                    <label class="form-label" for="{{ $id }}-q">{{ $searchLabel }}</label>
                    <div class="position-relative">
                        <i class="bi bi-search position-absolute text-secondary" style="left:.7rem;top:50%;transform:translateY(-50%);font-size:.85rem" aria-hidden="true"></i>
                        <input type="search" id="{{ $id }}-q" name="{{ $search }}" value="{{ $searchValue }}" maxlength="100" class="form-control form-control-sm" style="padding-left:2rem" placeholder="{{ $searchPlaceholder }}" autocomplete="off">
                    </div>
                </div>
            @endif
            {{ $slot }}
            <div class="filter-actions">
                @if($applied)<a href="{{ $clear }}" class="btn btn-sm btn-light"><i class="bi bi-x-lg me-1"></i>Clear filters</a>@endif
                @if($apply)<button class="btn btn-sm btn-ceylon"><i class="bi bi-funnel me-1"></i>Apply</button>@endif
            </div>
        </div>
    @endif
    {{ $chips ?? '' }}
</form>
