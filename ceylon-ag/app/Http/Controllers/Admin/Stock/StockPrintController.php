<?php

namespace App\Http\Controllers\Admin\Stock;

use App\Enums\ImportBatchStatus;
use App\Http\Controllers\Controller;
use App\Models\StockImportBatch;
use App\Models\StockPrintJob;
use App\Models\StockUnit;
use App\Services\AuditLogger;
use App\Services\Labels\LabelPdf;
use App\Services\Stock\StockPrintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockPrintController extends Controller
{
    public function __construct(private readonly StockPrintService $printing) {}

    public function open(Request $request, StockImportBatch $batch): RedirectResponse
    {
        $this->authorize('create', StockPrintJob::class);
        $data = $request->validate(['label_size' => ['nullable', Rule::in(array_keys(config('stock.label_sizes')))]]);

        $job = $this->printing->open($batch, $request->user(), $data['label_size'] ?? config('stock.default_label_size'));

        return redirect()->route('admin.stock-print-jobs.show', $job);
    }

    public function reprint(Request $request, StockImportBatch $batch): RedirectResponse
    {
        $this->authorize('create', StockPrintJob::class);
        $data = $request->validate([
            'label_size' => ['nullable', Rule::in(array_keys(config('stock.label_sizes')))],
            'reason' => ['required', 'string', 'max:255'],
            'unit_codes' => ['nullable', 'string', 'max:20000'],
        ]);

        // Item IDs separated by commas, spaces or new lines; blank = every printed unit of the batch.
        $codes = array_values(array_unique(array_map('strtoupper', preg_split('/[\s,;]+/', (string) ($data['unit_codes'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))));
        $ids = $codes === []
            ? $batch->units()->whereNotNull('printed_at')->pluck('id')->all()
            : StockUnit::where('stock_import_batch_id', $batch->id)->whereIn('unit_code', $codes)->pluck('id')->all();

        $job = $this->printing->reprint($batch, $ids, $request->user(), $data['label_size'] ?? config('stock.default_label_size'), $data['reason']);

        return redirect()->route('admin.stock-print-jobs.show', $job);
    }

    public function show(StockPrintJob $job): View
    {
        $this->authorize('view', $job);
        $job->load(['batch', 'opener:id,name', 'confirmer:id,name']);

        return view('admin.stock.print.show', [
            'job' => $job,
            'remaining' => $job->batch->unprintedUnits()->count(),
        ]);
    }

    /**
     * Download All Labels (PDF): the labels of this sheet, one 4 × 6 inch label per page.
     * Downloading marks nothing as printed: only "Confirm Print Completed" does.
     */
    public function pdf(Request $request, StockPrintJob $job, LabelPdf $labels, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('view', $job);
        $job->load('batch:id,batch_code');

        $units = $job->units()->with(['product:id,name,size,sku', 'batch:id,batch_code'])->orderBy('stock_units.id');
        $total = (clone $units)->count();
        $audit->log('stock_print.pdf_downloaded', $job, new: ['job' => $job->job_code, 'labels' => $total], user: $request->user());

        return $this->download($labels->render($units->lazy(500), [
            'total' => $total,
            'footer' => $job->job_code,
            'reprint' => $job->type === 'reprint',
            'title' => "Ceylon AG labels {$job->job_code} ({$job->batch->batch_code})",
        ]), 'CeylonAG_Bulk_Labels_'.now()->format('Y-m-d_H-i').'_'.$job->job_code.'.pdf');
    }

    /** Every label of a saved batch in one PDF (all its sheets). Marks nothing as printed. */
    public function batchPdf(Request $request, StockImportBatch $batch, LabelPdf $labels, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('view', $batch);

        $units = $batch->units()->where('status', '!=', 'cancelled')->with(['product:id,name,size,sku', 'batch:id,batch_code'])->orderBy('id');
        $total = (clone $units)->count();
        abort_if($total === 0, 404, 'This batch has no labels.');
        $audit->log('stock_print.pdf_downloaded', $batch, new: ['batch' => $batch->batch_code, 'labels' => $total], user: $request->user());

        return $this->download($labels->render($units->lazyById(500), [
            'total' => $total,
            'footer' => $batch->batch_code,
            'title' => "Ceylon AG labels {$batch->batch_code}",
        ]), 'CeylonAG_Bulk_Labels_'.now()->format('Y-m-d_H-i').'_'.$batch->batch_code.'.pdf');
    }

    /** @param  resource  $stream */
    private function download($stream, string $filename): StreamedResponse
    {
        $size = fstat($stream)['size'] ?? null;

        return response()->streamDownload(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, $filename, array_filter([
            'Content-Type' => 'application/pdf',
            'Content-Length' => $size,
            'Cache-Control' => 'no-store, private',
        ]));
    }

    /**
     * The label sheet itself: one 4 × 6 inch label per page, every label of the job.
     * ?print=1 opens the browser print dialog by itself. Opening it changes nothing.
     */
    public function labels(Request $request, StockPrintJob $job): View
    {
        $this->authorize('view', $job);

        return $this->sheet($request, $job->job_code, $job->type === 'reprint', $job->label_size,
            $job->units()->with(['product:id,name,size', 'batch:id,batch_code'])->orderBy('stock_units.id')->get());
    }

    /**
     * Print Labels for a whole saved batch (Bulk Order History, any time): every label in the
     * order saved. Read only: no print job, no status change, no new codes.
     */
    public function batchLabels(Request $request, StockImportBatch $batch, AuditLogger $audit): View
    {
        $this->authorize('view', $batch);

        $units = $batch->units()->where('status', '!=', 'cancelled')->with(['product:id,name,size', 'batch:id,batch_code'])->orderBy('id')->get();
        abort_if($units->isEmpty(), 404, 'This batch has no labels.');
        if (! $request->boolean('embed')) {
            $audit->log('stock_print.print_page_opened', $batch, new: ['batch' => $batch->batch_code, 'labels' => $units->count()], user: $request->user());
        }

        return $this->sheet($request, $batch->batch_code, $batch->status === ImportBatchStatus::Printed, config('stock.default_label_size'), $units);
    }

    private function sheet(Request $request, string $code, bool $reprint, string $size, $units): View
    {
        [, $width, $height] = config("stock.label_sizes.{$size}");

        return view('admin.stock.print.labels', [
            'code' => $code,
            'reprint' => $reprint,
            'units' => $units,
            'width' => $width,
            'height' => $height,
            'autoprint' => $request->boolean('print') && ! $request->boolean('embed'),
        ]);
    }

    public function confirm(Request $request, StockPrintJob $job): RedirectResponse
    {
        $this->authorize('update', $job);
        $data = $request->validate(['labels_printed' => ['required', 'integer', 'min:1'], 'checked' => ['accepted']], [
            'checked.accepted' => 'Tick the box to confirm you checked the printed labels.',
        ]);

        $this->printing->confirm($job, $request->user(), (int) $data['labels_printed']);

        if ($job->type === 'reprint') {
            return redirect()->route('admin.stock-imports.show', $job->batch)->with('status', "{$job->units_count} replacement labels recorded.");
        }

        $batch = $job->batch->refresh();
        if ($batch->status->needsPrinting()) {
            // Big batches print in sheets: open the next one straight away.
            $remaining = $batch->unprintedUnits()->count();
            try {
                $next = $this->printing->open($batch, $request->user(), $job->label_size);
            } catch (ValidationException) {
                return redirect()->route('admin.stock-imports.show', $batch)
                    ->with('status', "{$job->units_count} labels confirmed and In Warehouse. Print the next labels of this batch.");
            }

            return redirect()->route('admin.stock-print-jobs.show', $next)
                ->with('status', number_format($job->units_count).' labels confirmed and In Warehouse. Next sheet: '
                    .number_format($next->units_count).' of the '.number_format($remaining).' labels still to print.');
        }

        return redirect()->route('admin.warehouse.index', ['batch' => $batch->batch_code])
            ->with('status', number_format($job->units_count).' labels confirmed. '.number_format($batch->units_created).' items of '.$batch->batch_code.' are now In Warehouse.');
    }

    public function fail(Request $request, StockPrintJob $job): RedirectResponse
    {
        $this->authorize('update', $job);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->printing->fail($job, $request->user(), $data['reason'] ?? null);

        return redirect()->route('admin.stock-imports.show', $job->batch)->with('status', "{$job->job_code} marked as failed. Its labels are ready to print again.");
    }

    public function cancel(Request $request, StockPrintJob $job): RedirectResponse
    {
        $this->authorize('update', $job);

        $this->printing->cancel($job, $request->user());

        return redirect()->route('admin.stock-imports.show', $job->batch)->with('status', "{$job->job_code} cancelled. Nothing was marked as printed.");
    }
}
