{{--
    Scanner box with modes (Shipping: Returned / Rescheduled; Rescheduled: To Shipping / Return).
    Choose a mode once, then scan many; the mode stays on until the other one is chosen.
    @param string $url        scan endpoint
    @param string $key        sessionStorage key that remembers the mode on this page
    @param string $heading
    @param string $only       e.g. "Only parcels in Shipping can be scanned here."
    @param array  $modes      [value => [label, icon, colour, mode title, hint]]
--}}
<div class="card mb-3 scan-hero" id="ship-scan" data-url="{{ $url }}" data-mode-key="{{ $key }}" data-modes="{{ implode(' ', array_keys($modes)) }}">
    <div class="card-body">
        <div class="row g-3 align-items-start">
            <div class="col-12 col-xl-7">
                <div class="fw-semibold mb-2"><i class="bi bi-upc-scan me-1"></i>{{ $heading }}</div>
                <div class="d-flex flex-wrap gap-2 mb-2" role="group" aria-label="Scanning mode">
                    @foreach($modes as $value => [$label, $icon, $colour, $title, $hint])
                        <button type="button" @class(['btn', 'btn-outline-'.$colour, 'mode-btn', 'text-dark' => $colour === 'warning'])
                                data-mode="{{ $value }}" data-colour="{{ $colour }}" data-title="{{ $title }}" data-hint="{{ $hint }}" aria-pressed="false">
                            <i class="bi {{ $icon }} me-1"></i>{{ $label }}
                        </button>
                    @endforeach
                    <span class="align-self-center small" id="mode-label"><span class="text-secondary">Choose a mode to start scanning.</span></span>
                </div>
                <form method="POST" action="{{ $url }}" id="ship-form" autocomplete="off">
                    @csrf
                    <input type="hidden" name="mode" value="">
                    <label class="visually-hidden" for="ship-code">Parcel barcode</label>
                    <div class="input-group input-group-lg">
                        <span class="input-group-text bg-white"><i class="bi bi-upc"></i></span>
                        <input type="text" id="ship-code" name="code" class="form-control font-monospace" maxlength="64" spellcheck="false"
                               placeholder="Choose {{ collect($modes)->pluck(0)->join(', ', ' or ') }} first" disabled>
                        <button class="btn btn-ceylon px-4" id="ship-submit" disabled>Scan</button>
                    </div>
                    <div class="small text-secondary mt-1">
                        <span class="badge rounded-pill text-bg-secondary" id="scanner-ready">Scanner off</span>
                        The mode stays on for every scan until you choose the other one. {{ $only }}
                    </div>
                </form>
                <div class="ship-result mt-3 d-none" id="ship-result" role="status" aria-live="assertive"></div>
            </div>
            <div class="col-12 col-xl-5">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="small fw-semibold text-secondary">This session</span>
                    <span class="small"><span class="badge text-bg-success" id="ship-ok-count">0 done</span> <span class="badge text-bg-danger" id="ship-bad-count">0 refused</span></span>
                </div>
                <ul class="list-group ship-log small" id="ship-log">
                    <li class="list-group-item text-secondary ship-log-empty">Scanned parcels appear here.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
