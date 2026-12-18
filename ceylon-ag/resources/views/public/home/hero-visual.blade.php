{{-- Decorative illustration (no data): warehouse → van on the route → home, with the delivery steps. --}}
<div class="hero-visual" aria-hidden="true">
    <svg viewBox="0 0 560 440" class="hero-svg" xmlns="http://www.w3.org/2000/svg" focusable="false">
        <defs>
            <linearGradient id="hv-card" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#f1f7f3"/></linearGradient>
            <linearGradient id="hv-van" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1f7a45"/><stop offset="1" stop-color="#14532d"/></linearGradient>
            <filter id="hv-shadow" x="-20%" y="-20%" width="140%" height="150%"><feDropShadow dx="0" dy="18" stdDeviation="18" flood-color="#04210f" flood-opacity=".28"/></filter>
        </defs>

        <rect x="30" y="30" width="500" height="380" rx="34" fill="url(#hv-card)" filter="url(#hv-shadow)"/>
        <g opacity=".5" stroke="#d8e8dd" stroke-width="1">
            @for($x = 70; $x <= 490; $x += 42)<line x1="{{ $x }}" y1="60" x2="{{ $x }}" y2="380"/>@endfor
            @for($y = 70; $y <= 380; $y += 42)<line x1="50" y1="{{ $y }}" x2="510" y2="{{ $y }}"/>@endfor
        </g>

        {{-- Route --}}
        <path d="M110 300 C 170 300, 170 190, 250 190 S 340 120, 440 128" fill="none" stroke="#14532d" stroke-opacity=".18" stroke-width="18" stroke-linecap="round"/>
        <path class="hv-route" d="M110 300 C 170 300, 170 190, 250 190 S 340 120, 440 128" fill="none" stroke="#14532d" stroke-width="4" stroke-linecap="round" stroke-dasharray="2 12"/>

        {{-- Warehouse --}}
        <g transform="translate(64 250)">
            <rect x="0" y="22" width="92" height="66" rx="10" fill="#14532d"/>
            <path d="M-6 28 L46 0 L98 28" fill="none" stroke="#0f3d22" stroke-width="8" stroke-linejoin="round" stroke-linecap="round"/>
            <rect x="28" y="48" width="36" height="40" rx="4" fill="#d4a72c"/>
            <path d="M28 60 H64 M28 72 H64" stroke="#b88d1e" stroke-width="3"/>
        </g>

        {{-- Home --}}
        <g transform="translate(404 62)">
            <circle cx="36" cy="64" r="44" fill="#e8f2ec"/>
            <path d="M8 62 L36 38 L64 62 V92 H8 Z" fill="#fff" stroke="#14532d" stroke-width="4" stroke-linejoin="round"/>
            <rect x="28" y="70" width="16" height="22" rx="3" fill="#14532d"/>
            <circle cx="62" cy="34" r="15" fill="#1f9d55"/>
            <path d="M55 34 l5 5 l9 -10" fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
        </g>

        {{-- Van --}}
        <g class="hv-van" transform="translate(206 150)">
            <rect x="0" y="6" width="62" height="40" rx="8" fill="url(#hv-van)"/>
            <path d="M62 16 H80 L94 30 V46 H62 Z" fill="#1f7a45"/>
            <path d="M67 20 H78 L87 30 H67 Z" fill="#cfe7d7"/>
            <rect x="10" y="16" width="30" height="5" rx="2.5" fill="#d4a72c"/>
            <circle cx="20" cy="48" r="9" fill="#0f3d22"/><circle cx="20" cy="48" r="3.5" fill="#fff"/>
            <circle cx="74" cy="48" r="9" fill="#0f3d22"/><circle cx="74" cy="48" r="3.5" fill="#fff"/>
        </g>

        {{-- Parcel --}}
        <g transform="translate(300 252)">
            <rect x="0" y="0" width="78" height="64" rx="8" fill="#d4a72c"/>
            <path d="M0 18 H78" stroke="#b88d1e" stroke-width="3"/>
            <rect x="31" y="0" width="16" height="64" fill="#e9c35a"/>
            <rect x="50" y="34" width="22" height="22" rx="2" fill="#fff"/>
            <g fill="#14532d">
                @foreach([0, 3, 5, 9, 11, 14, 17] as $i => $x)<rect x="{{ 53 + $x }}" y="38" width="{{ $i % 3 === 0 ? 2 : 1.2 }}" height="14"/>@endforeach
            </g>
        </g>
    </svg>

    {{-- Floating step chips --}}
    <div class="hv-chip hv-chip-1"><span class="hv-dot bg-success"></span>In Warehouse</div>
    <div class="hv-chip hv-chip-2"><i class="bi bi-truck text-primary"></i>Shipping</div>
    <div class="hv-chip hv-chip-3"><i class="bi bi-check2-circle text-success"></i>Delivered</div>
</div>
