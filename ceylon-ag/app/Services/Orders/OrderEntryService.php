<?php

namespace App\Services\Orders;

use App\Enums\ImportBatchStatus;
use App\Models\StockImportBatch;
use App\Models\StockPrintJob;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Stock\Import\StockImportService;
use App\Services\Stock\StockBatchSaver;
use App\Services\Stock\StockPrintService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Save All Orders" on Bulk Order Entry.
 *
 * All or nothing, in one transaction: the pasted orders become one batch, every order
 * one item (Item ID, Waybill ID, Code 128 barcode), and the label sheet is opened.
 * If any order is invalid nothing is saved and every problem is returned per row.
 *
 * The same idempotency key (one per page load) always returns the first result, so a
 * double click or a resend never saves the orders twice.
 */
class OrderEntryService
{
    public function __construct(
        private readonly StockImportService $imports,
        private readonly StockBatchSaver $saver,
        private readonly StockPrintService $printing,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $orders  non-blank rows, in pasted order
     * @return array{0: StockImportBatch, 1: ?StockPrintJob, 2: bool} batch, label sheet, true when it was saved before (replay)
     *
     * @throws ValidationException errors keyed "rows.{index}.{field}"
     */
    public function save(array $orders, string $idempotencyKey, User $by): array
    {
        if ($done = $this->previous($idempotencyKey)) {
            return [...$done, true];
        }

        try {
            [$batch, $job] = DB::transaction(function () use ($orders, $idempotencyKey, $by) {
                $batch = $this->imports->createFromOrders($orders, $idempotencyKey, $by);

                if ($batch->status !== ImportBatchStatus::Validated) {
                    $errors = [];
                    foreach ($batch->rows()->whereNotNull('errors')->get(['row_number', 'errors']) as $row) {
                        foreach ($row->errors as $field => $message) {
                            $errors['rows.'.($row->row_number - 1).'.'.$field] = [$message];
                        }
                    }
                    if ($batch->error_message) {
                        $errors['rows'] = [$batch->error_message];
                    }

                    throw ValidationException::withMessages($errors); // rolls the batch back: nothing saved
                }

                $this->saver->save($batch, $by, now: true);
                $job = $this->printing->open($batch->fresh(), $by, config('stock.default_label_size'));

                $this->audit->log('order_entry.saved', $batch, new: [
                    'batch_code' => $batch->batch_code, 'orders' => $batch->total_units, 'print_job' => $job->job_code,
                ], user: $by);

                return [$batch->fresh(), $job];
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same page was submitted twice at the same moment: the other request saved it.
            if ($done = $this->previous($idempotencyKey)) {
                return [...$done, true];
            }

            throw ValidationException::withMessages(['rows' => ['An order number was registered by someone else just now. Check the orders and save again.']]);
        }

        return [$batch, $job, false];
    }

    /** @return array{0: StockImportBatch, 1: ?StockPrintJob}|null */
    private function previous(string $idempotencyKey): ?array
    {
        $batch = StockImportBatch::where('idempotency_key', $idempotencyKey)->first();

        return $batch ? [$batch, $batch->printJobs()->latest('id')->first()] : null;
    }
}
