<?php

namespace App\Services\Stock;

use App\Enums\ImportBatchStatus;
use App\Enums\ImportRowStatus;
use App\Enums\StockUnitStatus;
use App\Jobs\SaveStockBatch;
use App\Models\StockImportBatch;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Stock\Import\StockRowValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Save and print": turns a validated batch into items (one per row).
 *
 * - The batch row is locked and must be Validated, so a double click, a second tab
 *   or a retried request can never save it twice.
 * - Rows are re-checked just before saving (a product may have been deactivated,
 *   or the same reference imported by another batch in the meantime).
 * - Small batches are saved in one transaction during the request. Bigger ones are
 *   marked Processing and saved by a queued job in chunks, with progress.
 */
class StockBatchSaver
{
    /** Items per transaction when saving on the queue. */
    public const CHUNK_UNITS = 1000;

    public function __construct(
        private readonly StockUnitIssuer $issuer,
        private readonly StockRowValidator $validator,
        private readonly StockLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  bool  $now  save every row in this request, however many (Bulk Order Entry: one
     *                     all-or-nothing transaction); otherwise big batches go to the queue
     * @return bool true when saved now, false when queued
     */
    public function save(StockImportBatch $batch, User $by, bool $now = false): bool
    {
        $outcome = DB::transaction(function () use ($batch, $by, $now): string {
            $locked = StockImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ImportBatchStatus::Validated) {
                throw ValidationException::withMessages(['batch' => match ($locked->status) {
                    ImportBatchStatus::Processing => "{$locked->batch_code} is already being saved.",
                    ImportBatchStatus::Draft => "{$locked->batch_code} still has rows to fix.",
                    default => "{$locked->batch_code} is {$locked->status->label()} and can't be saved again.",
                }]);
            }

            // Re-check; if something became invalid, keep the new row errors (commit) and report it.
            $this->validator->validate($locked);
            if ($locked->status !== ImportBatchStatus::Validated) {
                return 'invalid';
            }

            $this->audit->log('stock_import.save_started', $locked, new: [
                'batch_code' => $locked->batch_code, 'items' => $locked->total_units,
            ], user: $by);

            if (! $now && $locked->total_units > config('stock.sync_unit_limit')) {
                $locked->update(['status' => ImportBatchStatus::Processing, 'units_created' => 0, 'error_message' => null]);
                SaveStockBatch::dispatch($locked->id, $by->id)->afterCommit();

                return 'queued';
            }

            $locked->update(['status' => ImportBatchStatus::Processing]);
            $this->issuer->issue($locked, $this->validRowIds($locked), $by);
            $this->finish($locked, $by);

            return 'saved';
        });

        $batch->refresh();

        if ($outcome === 'invalid') {
            throw ValidationException::withMessages(['batch' => 'Some rows are no longer valid (see below). Fix or exclude them, then save again.']);
        }

        return $outcome === 'saved';
    }

    /** Queue side: issue the remaining valid rows chunk by chunk. Safe to re-run after a crash. */
    public function process(StockImportBatch $batch, ?User $by): void
    {
        if ($batch->status !== ImportBatchStatus::Processing) {
            return; // already finished, failed or cancelled
        }

        $ids = $batch->rows()->where('status', ImportRowStatus::Valid->value)->orderBy('row_number')->pluck('id');

        foreach ($ids->chunk(self::CHUNK_UNITS) as $group) {
            $this->issuer->issue($batch, $group, $by, 'queue');
        }

        DB::transaction(function () use ($batch, $by) {
            $locked = StockImportBatch::whereKey($batch->id)->lockForUpdate()->first();
            if ($locked->status === ImportBatchStatus::Processing) {
                $this->finish($locked, $by);
            }
        });
    }

    /**
     * The queued save gave up. Units already created are cancelled (not deleted: their
     * history stays) and the file can be uploaded again.
     */
    public function fail(StockImportBatch $batch, ?User $by, string $reason): void
    {
        DB::transaction(function () use ($batch, $by, $reason) {
            $locked = StockImportBatch::whereKey($batch->id)->lockForUpdate()->first();
            if ($locked->status !== ImportBatchStatus::Processing) {
                return;
            }

            $ids = $locked->units()->where('status', StockUnitStatus::SavedPendingPrint->value)->pluck('id');
            $this->ledger->transition($ids, StockUnitStatus::Cancelled, $by, [
                'source' => 'queue', 'reference' => $locked, 'notes' => 'Bulk save failed: '.mb_substr($reason, 0, 200),
            ]);

            $locked->update([
                'status' => ImportBatchStatus::Failed,
                'file_hash' => null,
                'error_message' => 'Saving failed, so no items were registered. '.mb_substr($reason, 0, 300),
            ]);
            $this->audit->log('stock_import.save_failed', $locked, new: ['batch_code' => $locked->batch_code, 'reason' => $reason, 'units_cancelled' => $ids->count()], user: $by);
        });
    }

    private function finish(StockImportBatch $batch, ?User $by): void
    {
        $created = $batch->units()->count();

        $batch->update([
            'status' => ImportBatchStatus::PendingPrint,
            'units_created' => $created,
            'processed_at' => now(),
        ]);

        $this->audit->log('stock_import.saved', $batch, new: ['batch_code' => $batch->batch_code, 'items' => $created], user: $by);
    }

    private function validRowIds(StockImportBatch $batch): array
    {
        return $batch->rows()->where('status', ImportRowStatus::Valid->value)->pluck('id')->all();
    }
}
