@php use App\Support\Money; use App\Support\LocalTime; $today = LocalTime::date(); $yesterday = LocalTime::now()->subDay()->toDateString(); @endphp
<x-admin-layout title="Rider Reconciliation" subtitle="One rider's day: scan back what wasn't delivered, confirm the rest, see the COD due">
    {{-- Rider and date --}}
    {{-- One rider and one day (not a range): the reconciliation always covers a single day. --}}
    <form method="GET" class="filter-bar" id="recon-pick" data-filter-bar aria-label="Rider and date">
        <div class="filter-bar-body">
            <div class="filter-field grow">
                <label for="recon-rider" class="form-label">Rider</label>
                <select id="recon-rider" name="rider" class="form-select form-select-sm" data-autosubmit required>
                    <option value="">Choose a delivery man…</option>
                    @foreach($riders as $r)<option value="{{ $r->id }}" @selected($rider?->id === $r->id)>{{ $r->name }}{{ $r->is_active ? '' : ' (deactivated)' }}</option>@endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="recon-day" class="form-label">Date parcels were given</label>
                <input type="date" id="recon-day" name="day" value="{{ $day }}" max="{{ $today }}" class="form-control form-control-sm" data-autosubmit>
            </div>
            <div class="filter-field">
                <span class="form-label">Quick dates</span>
                <div class="segmented">
                    <a href="{{ route('admin.reconciliation.index', array_filter(['rider' => $rider?->id, 'day' => $today])) }}" @class(['active' => $day === $today])>Today</a>
                    <a href="{{ route('admin.reconciliation.index', array_filter(['rider' => $rider?->id, 'day' => $yesterday])) }}" @class(['active' => $day === $yesterday])>Yesterday</a>
                </div>
            </div>
            @if($rider)
                <div class="filter-actions">
                    <a href="{{ route('admin.assignments.index', ['rider' => $rider->id]) }}" class="btn btn-sm btn-light"><i class="bi bi-list-ul me-1"></i>All of {{ $rider->name }}'s parcels</a>
                </div>
            @endif
        </div>
    </form>

    @if(! $rider)
        <div class="card"><div class="empty-state"><i class="bi bi-person-check"></i>Choose a rider and the date to reconcile their parcels.</div></div>
    @else
        @php $s = $summary; @endphp
        <div id="recon" data-scan-url="{{ route('admin.reconciliation.scan') }}" data-rider="{{ $rider->id }}" data-day="{{ $day }}">
            <div class="row g-2 mb-3 recon-figures">
                <div class="col-4 col-md-2"><div class="recon-figure"><span>Assigned</span><strong data-sum="assigned">{{ $s['assigned'] }}</strong></div></div>
                <div class="col-4 col-md-2"><div class="recon-figure pending"><span>Awaiting delivery</span><strong data-sum="pending">{{ $s['pending'] }}</strong></div></div>
                <div class="col-4 col-md-2"><div class="recon-figure returned"><span>Returned</span><strong data-sum="returned">{{ $s['returned'] }}</strong></div></div>
                <div class="col-4 col-md-2"><div class="recon-figure rescheduled"><span>Rescheduled</span><strong data-sum="rescheduled">{{ $s['rescheduled'] }}</strong></div></div>
                <div class="col-4 col-md-2"><div class="recon-figure delivered"><span>Delivered</span><strong data-sum="delivered">{{ $s['delivered'] }}</strong></div></div>
                <div class="col-4 col-md-2"><div class="recon-figure"><span>COD of all assigned</span><strong data-sum="assigned_cod" data-money>{{ Money::format($s['assigned_cod']) }}</strong></div></div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-lg-7">
                    {{-- Scanner: USB scanners type the code and press Enter --}}
                    <div class="card h-100">
                        <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                            <span class="fw-semibold me-auto"><i class="bi bi-upc-scan me-1"></i>Scan parcels not delivered</span>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Scan mode">
                                <input type="radio" class="btn-check" name="recon-mode" id="mode-returned" value="returned" checked>
                                <label class="btn btn-outline-danger" for="mode-returned"><i class="bi bi-arrow-return-left me-1"></i>Returned</label>
                                <input type="radio" class="btn-check" name="recon-mode" id="mode-rescheduled" value="rescheduled">
                                <label class="btn btn-outline-warning" for="mode-rescheduled"><i class="bi bi-calendar-event me-1"></i>Rescheduled</label>
                            </div>
                        </div>
                        <div class="card-body">
                            <form id="recon-scan" autocomplete="off">
                                <label for="recon-code" class="form-label small mb-1">Barcode, Item ID or Waybill ID · mode: <strong data-mode-label>Returned</strong></label>
                                <div class="input-group input-group-lg">
                                    <input id="recon-code" class="form-control font-monospace" placeholder="Scan or type, then Enter" autofocus @disabled(! $s['pending'])>
                                    <button class="btn btn-ceylon" @disabled(! $s['pending'])>Scan</button>
                                </div>
                            </form>
                            @unless($s['pending'])<p class="small text-secondary mt-2 mb-0">Nothing is awaiting delivery for this rider and date.</p>@endunless
                            <ul class="list-unstyled small mt-3 mb-0 recon-log" id="recon-log" aria-live="polite"></ul>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    {{-- Result of the day --}}
                    <div class="card h-100 recon-money">
                        <div class="card-header fw-semibold"><i class="bi bi-cash-coin me-1"></i>Delivered COD · {{ \Carbon\Carbon::parse($day)->format('d M Y') }}</div>
                        <div class="card-body">
                            <dl class="row mb-0 small">
                                <dt class="col-7 fw-normal">COD of Delivered parcels</dt><dd class="col-5 text-end fw-bold fs-5 mb-1" data-sum="delivered_cod" data-money>{{ Money::format($s['delivered_cod']) }}</dd>
                                <dt class="col-7 fw-normal text-secondary">Cash collected by rider</dt><dd class="col-5 text-end" data-sum="cash_collected" data-money>{{ Money::format($s['cash_collected']) }}</dd>
                                @if((float) $s['paid_direct'] > 0)<dt class="col-7 fw-normal text-secondary">Paid to company (QR, bank, card)</dt><dd class="col-5 text-end" data-sum="paid_direct" data-money>{{ Money::format($s['paid_direct']) }}</dd>@endif
                                <dt class="col-7 fw-normal text-secondary">Already received by Admin</dt><dd class="col-5 text-end" data-sum="handed" data-money>{{ Money::format($s['handed']) }}</dd>
                                <dt class="col-7">Still to hand over</dt><dd class="col-5 text-end fw-bold fs-5 text-danger mb-0" data-sum="due" data-money>{{ Money::format($s['due']) }}</dd>
                            </dl>
                            <div class="mt-2"><span class="badge rounded-pill text-bg-{{ $s['status']['color'] }}" data-sum-status>{{ $s['status']['label'] }}</span></div>
                            @if($s['not_recorded'])<div class="alert alert-warning small mt-3 mb-0">{{ $s['not_recorded'] }} delivered {{ Str::plural('parcel', $s['not_recorded']) }} {{ $s['not_recorded'] === 1 ? 'has' : 'have' }} no COD collection recorded yet. Confirming below records {{ $s['not_recorded'] === 1 ? 'its' : 'their' }} cash COD.</div>@endif
                        </div>
                        <div class="card-footer bg-white d-flex flex-wrap gap-2">
                            @if($s['pending'] || $s['not_recorded'])
                                <x-confirm-action :action="route('admin.reconciliation.confirm')" title="Confirm {{ $rider->name }}'s remaining parcels as Delivered?" button="Confirm remaining as Delivered" color="success" icon="bi-check2-circle" :outline="false" confirm="Confirm Delivered">
                                    <p class="mb-2">Do this only after every Returned and Rescheduled parcel has been scanned.</p>
                                    <ul class="small mb-0">
                                        <li><strong>{{ $s['pending'] }}</strong> {{ Str::plural('parcel', $s['pending']) }} still awaiting delivery will be marked <strong>Delivered</strong>.</li>
                                        <li>Their cash COD (the COD on each parcel) is recorded as collected by {{ $rider->name }}, who then owes it.</li>
                                    </ul>
                                    <x-slot:fields>
                                        <input type="hidden" name="rider_id" value="{{ $rider->id }}"><input type="hidden" name="day" value="{{ $day }}"><input type="hidden" name="expected" value="{{ $s['pending'] }}">
                                        <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="recon-sure" required><label class="form-check-label small" for="recon-sure">Yes, these were delivered</label></div>
                                    </x-slot:fields>
                                </x-confirm-action>
                            @endif
                            <a href="{{ route('admin.finance.index', ['rider' => $rider->id, 'day' => $day]) }}#rider-payment" class="btn btn-ceylon btn-sm ms-auto"><i class="bi bi-safe2 me-1"></i>Record money received</a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between"><span class="fw-semibold"><i class="bi bi-box-seam me-1"></i>Parcels given on {{ \Carbon\Carbon::parse($day)->format('d M Y') }}</span><span class="small text-secondary">{{ $parcels->count() }}</span></div>
                @if($parcels->isEmpty())
                    <div class="empty-state"><i class="bi bi-box-seam"></i>No parcels were given to {{ $rider->name }} on this date.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light"><tr><th>Item ID</th><th>Waybill ID</th><th>Customer</th><th>City</th><th class="text-end">COD</th><th>Given</th><th>Status</th><th>Payment</th></tr></thead>
                            <tbody>
                            @foreach($parcels as $p)
                                @php $c = $p->codCollections->first(); @endphp
                                <tr data-unit="{{ $p->unit_code }}">
                                    <td class="font-monospace fw-semibold"><a href="{{ route('admin.assignments.history', $p) }}">{{ $p->unit_code }}</a><div class="text-secondary">{{ $p->order_number }}</div></td>
                                    <td class="font-monospace">{{ $p->waybill_code }}</td>
                                    <td>{{ $p->customer_name }}</td>
                                    <td>{{ $p->city }}</td>
                                    <td class="text-end text-nowrap">{{ Money::format($p->cod_amount) }}</td>
                                    <td class="text-nowrap">{{ $p->assigned_at?->local()->format('h:i A') }}</td>
                                    <td data-status><x-status-badge :status="$p->status" /></td>
                                    <td class="text-nowrap">{{ $c ? $c->payment_method->label().' · '.Money::format($c->collected_amount) : '—' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        @push('scripts')
        <script>
            (() => {
                const root = document.getElementById('recon');
                const form = document.getElementById('recon-scan'), input = document.getElementById('recon-code'), log = document.getElementById('recon-log');
                const modeKey = 'recon-mode';
                const mode = () => document.querySelector('[name="recon-mode"]:checked').value;
                const fmt = (n) => 'Rs ' + Number(n).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const setModeLabel = () => { document.querySelector('[data-mode-label]').textContent = mode() === 'returned' ? 'Returned' : 'Rescheduled'; };
                try { const saved = sessionStorage.getItem(modeKey); if (saved) document.getElementById('mode-' + saved)?.click(); } catch { /* storage unavailable */ }
                setModeLabel();
                document.querySelectorAll('[name="recon-mode"]').forEach((r) => r.addEventListener('change', () => {
                    try { sessionStorage.setItem(modeKey, mode()); } catch { /* storage unavailable */ }
                    setModeLabel(); input.focus();
                }));

                const busy = new Set(); // the same code is never sent twice at once
                const say = (ok, text) => {
                    const li = document.createElement('li');
                    li.className = 'd-flex gap-2 align-items-start py-1 border-bottom ' + (ok ? 'text-success' : 'text-danger');
                    li.innerHTML = `<i class="bi ${ok ? 'bi-check-circle-fill' : 'bi-x-circle-fill'} mt-1"></i><span></span>`;
                    li.querySelector('span').textContent = text;
                    log.prepend(li);
                    while (log.children.length > 15) log.lastChild.remove();
                };
                const apply = (s) => {
                    Object.entries(s).forEach(([k, v]) => root.querySelectorAll(`[data-sum="${k}"]`).forEach((el) => { el.textContent = el.hasAttribute('data-money') ? fmt(v) : v; }));
                    const badge = root.querySelector('[data-sum-status]');
                    if (badge) { badge.textContent = s.status; badge.className = 'badge rounded-pill text-bg-' + s.status_color; }
                };

                form.addEventListener('submit', async (e) => {
                    e.preventDefault();
                    const code = input.value.trim().toUpperCase();
                    input.value = '';
                    input.focus();
                    if (!code || busy.has(code)) return;
                    busy.add(code);
                    try {
                        const res = await fetch(root.dataset.scanUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                            body: JSON.stringify({ rider_id: root.dataset.rider, day: root.dataset.day, code, mode: mode() }),
                        });
                        const data = await res.json();
                        say(Boolean(data.ok), data.message || Object.values(data.errors || {}).flat().join(' ') || 'Scan failed.');
                        if (data.summary) apply(data.summary);
                        if (data.ok && data.unit) {
                            const cell = root.querySelector(`tr[data-unit="${data.unit.unit_code}"] [data-status]`);
                            if (cell) cell.innerHTML = `<span class="badge rounded-pill text-bg-${data.unit.status === 'returned' ? 'danger' : 'warning'}">${data.unit.status === 'returned' ? 'Returned' : 'Rescheduled'}</span>`;
                        }
                    } catch {
                        say(false, `${code}: could not reach the server. Scan it again.`);
                    } finally {
                        busy.delete(code);
                    }
                });
            })();
        </script>
        @endpush
    @endif
</x-admin-layout>
