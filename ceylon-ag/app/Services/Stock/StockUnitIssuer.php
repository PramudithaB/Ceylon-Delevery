<?php

namespace App\Services\Stock;

use App\Enums\ImportRowStatus;
use App\Enums\StockUnitStatus;
use App\Models\StockImportBatch;
use App\Models\StockImportRow;
use App\Models\StockUnit;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turns validated import rows into items: one row = one item, each with its own
 * Item ID, Waybill ID and Code 128 barcode, plus a "created" history entry.
 *
 * All-or-nothing per call. Rows are locked and re-checked, so a row can only ever
 * be issued once, even if two requests or queue workers reach it together.
 * Batch-level saving (button, chunking, queue, progress) is S4.
 */
class StockUnitIssuer
{
    private const INSERT_CHUNK = 500;

    public function __construct(
        private readonly StockCodeGenerator $codes,
        private readonly StockLedger $ledger,
    ) {}

    /**
     * @param  iterable<int>  $rowIds  rows of $batch to issue
     * @return int units created
     */
    public function issue(StockImportBatch $batch, iterable $rowIds, ?User $by, string $source = 'web'): int
    {
        $rowIds = collect($rowIds)->map(fn ($id) => (int) $id)->unique()->values();

        if ($rowIds->isEmpty()) {
            return 0;
        }

        try {
            return $this->attempt($batch, $rowIds->all(), $by, $source);
        } catch (UniqueConstraintViolationException $e) {
            // Only an identifier clash is recoverable: a counter is behind the data
            // (e.g. after restoring an old backup). Move it forward and retry once.
            if (! $this->codes->resyncSequences()) {
                throw $e;
            }
            Log::warning('Stock identifier counters were behind existing units and have been moved forward.', ['batch' => $batch->batch_code]);

            return $this->attempt($batch, $rowIds->all(), $by, $source);
        }
    }

    /** The order details of an order row, as item columns (all null for product rows). */
    private function orderColumns(?array $d): array
    {
        return [
            'order_number' => $d['order_number'] ?? null,
            'customer_name' => $d['customer_name'] ?? null,
            'customer_address' => $d['address'] ?? null,
            'city' => $d['city'] ?? null,
            'customer_phone' => $d['phone'] ?? null,
            'customer_phone_2' => $d['phone_2'] ?? null,
            'cod_amount' => $d === null ? null : ($d['cod_amount'] ?? '0.00'),
            'order_description' => $d['description'] ?? null,
            'remarks' => $d['remarks'] ?? null,
        ];
    }

    private function attempt(StockImportBatch $batch, array $rowIds, ?User $by, string $source): int
    {
        return DB::transaction(function () use ($batch, $rowIds, $by, $source): int {
            $rows = StockImportRow::query()
                ->where('stock_import_batch_id', $batch->id)
                ->whereIn('id', $rowIds)
                ->where('status', ImportRowStatus::Valid->value)
                ->orderBy('row_number')
                ->lockForUpdate()
                ->get();

            if ($rows->isEmpty()) {
                return 0;
            }

            $identifiers = $this->codes->unitIdentifiers($rows->count());
            $now = now();
            $units = [];

            foreach ($rows->values() as $i => $row) {
                $units[] = [
                    ...$identifiers[$i],
                    'product_id' => $row->product_id,
                    'variant' => $row->variant,
                    'stock_import_batch_id' => $batch->id,
                    'stock_import_row_id' => $row->id,
                    'batch_number' => $row->batch_number,
                    'reference_number' => $row->reference_number,
                    'external_reference' => $row->external_reference,
                    'received_date' => $row->received_date?->toDateString() ?? LocalTime::date(),
                    ...$this->orderColumns($batch->isOrders() ? ($row->details ?? []) : null),
                    'status' => StockUnitStatus::SavedPendingPrint->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            StockImportRow::whereIn('id', $rows->pluck('id'))->update(['status' => ImportRowStatus::Imported->value, 'updated_at' => $now]);

            $ids = [];
            foreach (array_chunk($units, self::INSERT_CHUNK) as $chunk) {
                StockUnit::insert($chunk);
                $ids = [...$ids, ...StockUnit::whereIn('unit_code', array_column($chunk, 'unit_code'))->pluck('id')->all()];
            }

            $this->ledger->recordCreated($ids, $by, $source, $batch);
            $batch->increment('units_created', count($ids));

            return count($ids);
        });
    }
}
