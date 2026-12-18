{{--
    A tracking result: only customer-safe fields (see App\Services\Tracking\PublicTracking).
    Used by the /track page and, rendered on the server, by the in-place JavaScript result.
--}}
@php
    $tz = config('ceylon.display_timezone', 'Asia/Colombo');
    $fmt = fn ($at, $f = 'd M Y, h:i A') => $at ? $at->copy()->timezone($tz)->format($f) : null;
    $s = $track['status'];
@endphp
<article class="track-result-card tone-{{ $s['tone'] }}" aria-labelledby="track-status-title">
    <header class="track-result-head">
        <div class="d-flex align-items-center gap-3">
            <span class="track-status-icon" aria-hidden="true"><i class="bi {{ $s['icon'] }}"></i></span>
            <div>
                <div class="small text-secondary fw-semibold text-uppercase ls-1">Current status</div>
                <h3 id="track-status-title" class="h3 fw-bold mb-0"><span class="track-badge">{{ $s['label'] }}</span></h3>
            </div>
        </div>
        <p class="track-status-text mb-0">{{ $s['description'] }}</p>
    </header>

    <dl class="track-ids">
        <div><dt>Order ID</dt><dd class="font-monospace">{{ $track['order_id'] }}</dd></div>
        <div><dt>Waybill ID</dt><dd class="font-monospace">{{ $track['waybill_id'] }}</dd></div>
        <div><dt>Last update</dt><dd>{{ $fmt($track['updated_at']) }}</dd></div>
    </dl>

    <ol class="track-stepper" aria-label="Delivery progress">
        @foreach($track['stages'] as $stage)
            <li class="track-step is-{{ $stage['state'] }}" @if(in_array($stage['state'], ['current', 'alert', 'warning'], true)) aria-current="step" @endif>
                <span class="track-step-dot" aria-hidden="true"><i class="bi {{ $stage['state'] === 'done' ? 'bi-check-lg' : $stage['icon'] }}"></i></span>
                <span class="track-step-body">
                    <span class="track-step-label">{{ $stage['label'] }}</span>
                    <span class="track-step-date">
                        @if($stage['at'])
                            <time datetime="{{ $stage['at']->toIso8601String() }}">{{ $fmt($stage['at'], 'd M Y') }}<span class="d-block">{{ $fmt($stage['at'], 'h:i A') }}</span></time>
                        @else
                            <span class="visually-hidden">Not yet</span><span aria-hidden="true">—</span>
                        @endif
                    </span>
                </span>
            </li>
        @endforeach
    </ol>

    <div class="track-history">
        <h4 class="h6 fw-bold mb-3"><i class="bi bi-clock-history me-2 text-ceylon"></i>Delivery history</h4>
        <ul class="track-timeline list-unstyled mb-0">
            @foreach($track['events'] as $i => $event)
                <li @class(['tone-'.$event['tone'], 'is-latest' => $i === 0])>
                    <span class="track-timeline-dot" aria-hidden="true"><i class="bi {{ $event['icon'] }}"></i></span>
                    <div class="d-flex flex-column flex-sm-row justify-content-between gap-1">
                        <strong>{{ $event['label'] }}</strong>
                        @if($event['at'])<time class="small text-secondary text-nowrap" datetime="{{ $event['at']->toIso8601String() }}">{{ $fmt($event['at']) }}</time>@endif
                    </div>
                    <div class="small text-secondary">{{ $event['description'] }}</div>
                </li>
            @endforeach
        </ul>
        <p class="small text-secondary mt-3 mb-0"><i class="bi bi-globe2 me-1"></i>Times are {{ $tz === 'Asia/Colombo' ? 'Sri Lanka time' : str_replace('_', ' ', $tz).' time' }}.</p>
    </div>
</article>
