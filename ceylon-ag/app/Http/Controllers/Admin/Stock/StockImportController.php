<?php

namespace App\Http\Controllers\Admin\Stock;

use App\Enums\ImportBatchStatus;
use App\Enums\ImportRowStatus;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockImportRow;
use App\Services\Stock\BatchDeleter;
use App\Services\Stock\Import\ImportFields;
use App\Services\Stock\Import\StockImportService;
use App\Services\Stock\StockBatchSaver;
use App\Services\Stock\StockPrintService;
use App\Support\LocalTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StockImportController extends Controller
{
    public function __construct(private readonly StockImportService $imports) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', StockImportBatch::class);

        $status = ImportBatchStatus::tryFrom((string) $request->query('status'));
        $filters = array_filter($request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]));
        // Dates are Sri Lanka days, on the date each batch was created.
        $dated = fn ($q) => $q->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', LocalTime::startOfDay($d)))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', LocalTime::dayRange($d)[1]));

        $batches = $dated(StockImportBatch::query())
            ->with('creator:id,name')
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $counts = $dated(StockImportBatch::query())->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.stock.imports.index', [
            'batches' => $batches, 'counts' => $counts, 'status' => $status,
            'filters' => $filters + ($status ? ['status' => $status->value] : []),
        ]);
    }

    /** Delete the selected batches (all or none). See BatchDeleter for what happens to each. */
    public function bulkDestroy(Request $request, BatchDeleter $deleter): RedirectResponse
    {
        $this->authorize('deleteAny', StockImportBatch::class);
        $data = $request->validate([
            'batches' => ['required', 'array', 'min:1', 'max:100'],
            'batches.*' => ['integer', 'distinct'],
            'expected' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ], ['batches.required' => 'Select the batches to delete.', 'confirm.accepted' => 'Tick the box to confirm the delete.']);
        if ((int) $data['expected'] !== count($data['batches'])) {
            return back()->withErrors(['batches' => 'The selection changed. Nothing was deleted; check it and try again.']);
        }

        $n = $deleter->deleteMany($data['batches'], $request->user(), $data['reason'] ?? null);

        return redirect()->route('admin.stock-imports.index')->with('status', $n.' '.Str::plural('batch', $n).' deleted. Batches with items keep them in the audit log, marked Cancelled.');
    }

    public function show(Request $request, StockImportBatch $batch): View|RedirectResponse
    {
        $this->authorize('view', $batch);

        $hasUnits = $batch->units_created > 0;
        $tab = $hasUnits && $request->query('tab') !== 'rows' ? 'units' : 'rows';

        $filter = ImportRowStatus::tryFrom((string) $request->query('rows'));
        $rows = $tab === 'rows'
            ? $batch->rows()->when($filter, fn ($q) => $q->where('status', $filter->value))->paginate(100)->withQueryString()
            : null;
        $units = $tab === 'units'
            ? $batch->units()->with('product:id,name')->orderBy('id')->paginate(100)->withQueryString()
            : null;

        return view('admin.stock.imports.show', [
            'batch' => $batch->load(['creator:id,name', 'printer:id,name', 'printJobs.opener:id,name', 'printJobs.confirmer:id,name']),
            'unprinted' => $hasUnits ? $batch->unprintedUnits()->count() : 0,
            'tab' => $tab,
            'rows' => $rows,
            'units' => $units,
            'filter' => $filter,
            'products' => Product::active()->orderBy('name')->get(['id', 'name', 'sku']),
        ]);
    }

    public function updateRow(Request $request, StockImportBatch $batch, StockImportRow $row): RedirectResponse
    {
        $this->authorize('update', $batch);
        $rules = array_fill_keys(ImportFields::keys(), ['nullable', 'string', 'max:1000']);
        $data = $request->validate($rules);

        $this->imports->updateRow($row, $data);

        return back()->with('status', "Row {$row->row_number} updated and re-checked.");
    }

    public function toggleRow(Request $request, StockImportBatch $batch, StockImportRow $row): RedirectResponse
    {
        $this->authorize('update', $batch);
        $exclude = $row->status !== ImportRowStatus::Excluded;

        $this->imports->setExcluded($row, $exclude);

        return back()->with('status', "Row {$row->row_number} ".($exclude ? 'excluded.' : 'included again and re-checked.'));
    }

    public function excludeInvalid(StockImportBatch $batch): RedirectResponse
    {
        $this->authorize('update', $batch);
        $n = $batch->invalid_rows;

        $this->imports->excludeInvalid($batch);

        return redirect()->route('admin.stock-imports.show', $batch)->with('status', "{$n} invalid ".Str::plural('row', $n).' excluded. They will not be imported.');
    }

    /**
     * "Save and print": registers every valid row as an item, then opens the bulk
     * label printing page straight away. Big uploads save on the queue first; their
     * page opens printing by itself when saving finishes.
     */
    public function save(Request $request, StockImportBatch $batch, StockBatchSaver $saver, StockPrintService $printing): RedirectResponse
    {
        $this->authorize('update', $batch);

        if (! $saver->save($batch, $request->user())) {
            return redirect()->route('admin.stock-imports.show', $batch)
                ->with('status', 'Saving '.number_format($batch->total_units).' items in the background. Label printing opens by itself when it is done.');
        }

        $job = $printing->open($batch, $request->user(), config('stock.default_label_size'));

        return redirect()->route('admin.stock-print-jobs.show', $job)->with('status', number_format($batch->units_created)
            .' items saved, each with its own Item ID, Waybill ID and barcode. Print the labels, then confirm: items show In Warehouse only after that.');
    }

    /** Polled by the batch page while a big upload is saving. */
    public function progress(StockImportBatch $batch): JsonResponse
    {
        $this->authorize('view', $batch);

        $created = $batch->status === ImportBatchStatus::Processing ? $batch->units()->count() : $batch->units_created;

        return response()->json([
            'status' => $batch->status->value,
            'label' => $batch->status->label(),
            'created' => $created,
            'total' => $batch->total_units,
            'percent' => $batch->total_units ? (int) floor($created / $batch->total_units * 100) : 0,
        ]);
    }

    public function cancel(Request $request, StockImportBatch $batch): RedirectResponse
    {
        $this->authorize('update', $batch);
        $this->imports->cancel($batch, $request->user());

        return redirect()->route('admin.stock-imports.index')->with('status', "{$batch->batch_code} cancelled. No items were registered.");
    }
}
