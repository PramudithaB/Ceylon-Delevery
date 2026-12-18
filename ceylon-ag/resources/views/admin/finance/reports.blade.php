@php use App\Support\Money; use App\Services\Finance\FinanceReports; $money = array_flip($report['money']); @endphp
<x-admin-layout title="Finance Reports" subtitle="Daily, weekly, monthly or custom: by rider, payment method and status">
    <x-slot:actions>
        <a href="{{ route('admin.finance.reports.export', request()->query()) }}" class="btn btn-ceylon btn-sm"><i class="bi bi-filetype-csv me-1"></i>Export CSV (Excel)</a>
    </x-slot:actions>
    @include('admin.finance.partials.tabs')

    <x-filter-bar :action="route('admin.finance.reports')" dates="period" :period="$period" :applied="request()->hasAny(['period', 'from', 'to', 'rider', 'method', 'group'])" :clear="route('admin.finance.reports', ['type' => $type])">
        <div class="filter-field">
            <label for="f-type" class="form-label">Report</label>
            <select id="f-type" name="type" class="form-select form-select-sm" data-autosubmit>
                @foreach(FinanceReports::TYPES as $value => $label)<option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        @if($type === 'summary')
            <div class="filter-field">
                <label for="f-group" class="form-label">Group by</label>
                <select id="f-group" name="group" class="form-select form-select-sm" data-autosubmit>
                    @foreach(['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $v => $l)<option value="{{ $v }}" @selected(($filters['group'] ?? 'day') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
        @endif
        <div class="filter-field">
            <label for="f-rider" class="form-label">Rider</label>
            <select id="f-rider" name="rider" class="form-select form-select-sm" data-autosubmit><option value="">All riders</option>@foreach($riders as $r)<option value="{{ $r->id }}" @selected((int) ($filters['rider'] ?? 0) === $r->id)>{{ $r->name }}</option>@endforeach</select>
        </div>
        @if(in_array($type, ['summary', 'delivered', 'settlements'], true))
            <div class="filter-field">
                <label for="f-method" class="form-label">Payment method</label>
                <select id="f-method" name="method" class="form-select form-select-sm" data-autosubmit><option value="">Any method</option>@foreach(\App\Enums\CollectionMethod::cases() as $m)<option value="{{ $m->value }}" @selected(($filters['method'] ?? '') === $m->value)>{{ $m->label() }}</option>@endforeach</select>
            </div>
        @endif
    </x-filter-bar>
    @if($type === 'outstanding')<p class="small text-secondary">Outstanding is the balance at the end of the chosen dates: everything collected, adjusted and handed over up to then.</p>@endif

    <div class="card">
        <div class="card-header d-flex justify-content-between">
            <span><i class="bi bi-graph-up me-1"></i>{{ FinanceReports::TYPES[$type] }} · {{ $period->label() }}</span>
            <span class="small text-secondary">{{ number_format($page->total()) }} {{ Str::plural('row', $page->total()) }}</span>
        </div>
        @if(empty($rows))
            <div class="empty-state"><i class="bi bi-graph-up"></i>Nothing to report for this selection.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light"><tr>@foreach($report['columns'] as $i => $col)<th @class(['text-end' => isset($money[$i]) || (isset($rows[0][$i]) && is_int($rows[0][$i]))])>{{ $col }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach($rows as $row)
                        <tr>@foreach($row as $i => $v)<td @class(['text-end text-nowrap' => isset($money[$i]) || is_int($v)])>{{ isset($money[$i]) ? ($v === null ? '—' : Money::format(Money::fromCents($v))) : ($v ?? '—') }}</td>@endforeach</tr>
                    @endforeach
                    </tbody>
                    @if(! isset($report['query']))
                        <tfoot class="table-light fw-semibold"><tr>
                            @foreach($report['columns'] as $i => $col)
                                @php $all = array_column($report['rows'], $i); @endphp
                                <td @class(['text-end text-nowrap' => $i > 0])>{{ $i === 0 ? 'Total' : (isset($money[$i]) ? Money::format(Money::fromCents(array_sum($all))) : (is_int($all[0] ?? null) ? number_format(array_sum($all)) : '')) }}</td>
                            @endforeach
                        </tr></tfoot>
                    @endif
                </table>
            </div>
            @if($page->hasPages())<div class="card-footer bg-white">{{ $page->links() }}</div>@endif
        @endif
    </div>
</x-admin-layout>
