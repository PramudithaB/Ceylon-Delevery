<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Enums\CollectionMethod;
use App\Http\Controllers\Controller;
use App\Models\CodCollection;
use App\Models\User;
use App\Services\Finance\FinanceReports;
use App\Support\Csv;
use App\Support\Filters\Period;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceReportController extends Controller
{
    public function index(Request $request, FinanceReports $reports): View
    {
        $this->authorize('viewAny', CodCollection::class);
        [$type, $period, $f] = $this->input($request);
        $report = $reports->build($type, $period, $f);

        if (isset($report['query'])) {
            $page = $report['query']->paginate(50)->withQueryString();
            $rows = $page->getCollection()->map($report['map'])->all();
        } else {
            $all = $report['rows'];
            $current = LengthAwarePaginator::resolveCurrentPage();
            $page = new LengthAwarePaginator(array_slice($all, ($current - 1) * 50, 50), count($all), 50, $current, ['path' => $request->url(), 'query' => $request->query()]);
            $rows = $page->items();
        }

        return view('admin.finance.reports', [
            'type' => $type, 'period' => $period, 'filters' => $f, 'report' => $report, 'rows' => $rows, 'page' => $page,
            'riders' => User::deliveryMen()->where('status', User::STATUS_APPROVED)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request, FinanceReports $reports): StreamedResponse
    {
        $this->authorize('viewAny', CodCollection::class);
        [$type, $period, $f] = $this->input($request);
        $report = $reports->build($type, $period, $f);
        $money = array_flip($report['money']);
        $format = fn (array $row) => array_map(fn ($v, $i) => Csv::safe(isset($money[$i]) && is_int($v) ? Money::fromCents($v) : $v), $row, array_keys($row));
        $name = 'ceylon-ag-'.$type.'-'.($period->preset === 'custom' ? ($period->from?->toDateString() ?? 'start').'-to-'.($period->to?->subDay()->toDateString() ?? 'today') : $period->preset).'.csv';

        return response()->streamDownload(function () use ($report, $format) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Sinhala / Tamil names correctly
            fputcsv($out, $report['columns']);
            if (isset($report['query'])) {
                foreach ($report['query']->lazy(500) as $model) {
                    fputcsv($out, $format(($report['map'])($model)));
                }
            } else {
                foreach ($report['rows'] as $row) {
                    fputcsv($out, $format($row));
                }
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: string, 1: Period, 2: array} */
    private function input(Request $request): array
    {
        $f = array_filter($request->validate([
            'type' => ['nullable', Rule::in(array_keys(FinanceReports::TYPES))],
            'rider' => ['nullable', 'integer'],
            'method' => ['nullable', Rule::enum(CollectionMethod::class)],
            'group' => ['nullable', 'in:day,week,month'],
        ]), fn ($v) => $v !== null && $v !== '');

        return [$f['type'] ?? 'summary', Period::fromRequest($request), Arr::except($f, 'type')];
    }
}
