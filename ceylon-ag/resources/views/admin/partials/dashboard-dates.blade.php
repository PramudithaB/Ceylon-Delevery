{{--
    Date filter at the top of the Admin dashboard. Presets reload the page straight away;
    Custom opens Start / End date and changes nothing until Apply Filter. Everything is
    filtered on the server (DashboardController), in Sri Lanka days, start and end included.
--}}
@php
    use App\Support\Filters\Period;
    $presets = \Illuminate\Support\Arr::only(Period::PRESETS, ['today', 'yesterday', 'week', 'month', 'last_month']);
    $isCustom = $period->preset === 'custom';
    $openCustom = $isCustom || $errors->has('from') || $errors->has('to');
    $startValue = old('from', $isCustom ? $period->firstDay()->toDateString() : '');
    $endValue = old('to', $isCustom ? $period->lastDay()->toDateString() : '');
@endphp
<form method="GET" action="{{ route('admin.dashboard') }}" class="filter-bar dash-dates" id="dashboard-dates" role="search" aria-label="Dashboard dates">
    <div class="filter-bar-dates">
        <div class="segmented" role="group" aria-label="Date range">
            @foreach($presets as $key => $label)
                <a href="{{ route('admin.dashboard', ['period' => $key]) }}" @class(['active' => $period->preset === $key]) @if($period->preset === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
            <button type="button" @class(['active' => $isCustom]) @if($isCustom) aria-current="true" @endif data-bs-toggle="collapse" data-bs-target="#dash-custom" aria-controls="dash-custom" aria-expanded="{{ $openCustom ? 'true' : 'false' }}">
                <i class="bi bi-calendar-range me-1" aria-hidden="true"></i>Custom
            </button>
        </div>
        <div class="dash-range" aria-live="polite">
            <i class="bi bi-calendar3" aria-hidden="true"></i>
            <span><strong>{{ $isCustom ? 'Custom range' : $period->label() }}</strong><span class="dash-range-dates">{{ $rangeText }}</span></span>
        </div>
        @if($period->preset !== 'today')
            <a href="{{ route('admin.dashboard', ['period' => 'today']) }}" class="btn btn-sm btn-light dash-reset"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset</a>
        @endif
    </div>
    <div @class(['collapse', 'show' => $openCustom]) id="dash-custom">
        <div class="filter-bar-body">
            <input type="hidden" name="period" value="custom">
            <div class="filter-field">
                <label class="form-label" for="dash-from">Start date</label>
                <input type="date" id="dash-from" name="from" value="{{ $startValue }}" max="{{ \App\Support\LocalTime::date() }}" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('from')])>
            </div>
            <div class="filter-field">
                <label class="form-label" for="dash-to">End date</label>
                <input type="date" id="dash-to" name="to" value="{{ $endValue }}" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('to')])>
            </div>
            <div class="filter-actions">
                @if($isCustom)<a href="{{ route('admin.dashboard', ['period' => 'today']) }}" class="btn btn-sm btn-light"><i class="bi bi-x-lg me-1"></i>Clear</a>@endif
                <button class="btn btn-sm btn-ceylon"><i class="bi bi-funnel me-1"></i>Apply Filter</button>
            </div>
            <div class="w-100 small text-secondary">Start and end days are included. Sri Lanka time.</div>
        </div>
    </div>
</form>
