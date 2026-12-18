<?php

namespace App\Services\Stock;

use App\Enums\ImportBatchStatus;
use App\Models\StockImportBatch;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Orders\ItemDeleter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delete Bulk Order Entry batches: all of the selected ones, or none.
 *
 * A batch that never created an item (a draft, a failed or cancelled upload) is deleted
 * permanently with its uploaded rows. A batch with items has its items deleted by
 * ItemDeleter (soft delete, same rules: reason when riders handled them, COD collections of
 * delivered parcels cancelled) and is then marked Cancelled; it stays because its items keep
 * their history. Batches still being processed or printed cannot be deleted.
 */
class BatchDeleter
{
    public function __construct(private readonly ItemDeleter $items, private readonly AuditLogger $audit) {}

    /** @param  array<int, int>  $ids  @return int batches deleted */
    public function deleteMany(array $ids, User $by, ?string $reason = null): int
    {
        $reason = trim((string) $reason) ?: null;

        return DB::transaction(function () use ($ids, $by, $reason) {
            $batches = StockImportBatch::whereKey($ids)->lockForUpdate()->get();
            if ($batches->count() !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['batches' => 'Some selected batches no longer exist. Nothing was deleted; reload and try again.']);
            }
            $busy = $batches->filter(fn ($b) => in_array($b->status, [ImportBatchStatus::Processing, ImportBatchStatus::Printing], true));
            if ($busy->isNotEmpty()) {
                throw ValidationException::withMessages(['batches' => 'Nothing was deleted: '.$busy->pluck('batch_code')->join(', ').' '.($busy->count() === 1 ? 'is' : 'are').' still being saved or printed.']);
            }

            foreach ($batches as $batch) {
                $live = $batch->units()->pluck('id')->all();
                $ever = $batch->units()->withTrashed()->count();
                $snapshot = $batch->only(['batch_code', 'status', 'total_rows', 'valid_rows', 'units_created']);

                if ($ever === 0) {
                    $this->audit->log('stock_import.deleted', $batch, old: [...$snapshot, 'status' => $batch->status->value], new: ['reason' => $reason, 'permanent' => true], user: $by);
                    $batch->delete(); // its uploaded rows go with it (cascade)

                    continue;
                }
                if ($live) {
                    $this->items->deleteMany($live, $by, $reason); // throws, rolling everything back, if any item can't go
                }
                $batch->update(['status' => ImportBatchStatus::Cancelled]);
                $this->audit->log('stock_import.deleted', $batch, old: [...$snapshot, 'status' => $snapshot['status']->value], new: ['reason' => $reason, 'items_deleted' => count($live)], user: $by);
            }

            return $batches->count();
        });
    }
}
