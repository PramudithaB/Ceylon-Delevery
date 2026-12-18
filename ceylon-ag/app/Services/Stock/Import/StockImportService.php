<?php

namespace App\Services\Stock\Import;

use App\Enums\ImportBatchStatus;
use App\Enums\ImportRowStatus;
use App\Enums\ImportSource;
use App\Models\ApiStockSync;
use App\Models\StockImportBatch;
use App\Models\StockImportRow;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Orders\OrderFields;
use App\Services\Stock\StockCodeGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates draft batches (Bulk Order Entry, the API) and lets older drafts be corrected,
 * excluded or cancelled. Nothing is registered here: items are only created by saving.
 */
class StockImportService
{
    public function __construct(
        private readonly StockRowValidator $validator,
        private readonly StockCodeGenerator $codes,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Rows sent by an external system through the API (already shape-checked by the
     * controller). Rows go through the same validator as uploads.
     *
     * @param  list<array<string, mixed>>  $items  field => value, plus external_reference
     */
    public function createFromApi(array $items, ApiStockSync $sync, User $owner, string $kind = StockImportBatch::KIND_ITEMS): StockImportBatch
    {
        $fields = $kind === StockImportBatch::KIND_ORDERS ? OrderFields::keys() : ImportFields::keys();

        $batch = DB::transaction(function () use ($items, $sync, $owner, $kind, $fields) {
            $batch = StockImportBatch::create([
                'batch_code' => $this->codes->batchCode(),
                'source' => ImportSource::Api,
                'kind' => $kind,
                'status' => ImportBatchStatus::Draft,
                'api_stock_sync_id' => $sync->id,
                'column_mapping' => ['headers' => $fields, 'map' => array_combine($fields, $fields)],
                'created_by' => $owner->id,
                'notes' => 'Sent by API client '.$sync->client?->name,
            ]);

            $now = now();
            foreach (array_chunk($items, 500, true) as $chunk) {
                $rows = [];
                foreach ($chunk as $i => $item) {
                    $input = [];
                    foreach ($fields as $field) {
                        $value = $item[$field] ?? null;
                        $input[$field] = $value === null || $value === '' ? null : trim((string) $value);
                    }
                    $rows[] = [
                        'stock_import_batch_id' => $batch->id,
                        'row_number' => $i + 1,
                        'raw' => json_encode($item, JSON_UNESCAPED_UNICODE),
                        'input' => json_encode($input, JSON_UNESCAPED_UNICODE),
                        'external_reference' => $item['external_reference'] ?? $item['order_number'],
                        'status' => ImportRowStatus::Draft->value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                StockImportRow::insert($rows);
            }

            return $batch;
        });

        return $this->validator->validate($batch)->fresh();
    }

    /**
     * Orders pasted on Bulk Order Entry, as a draft batch checked by the shared order rules.
     * Blank rows are left out by the caller; every other row is kept in its pasted order.
     *
     * @param  list<array<string, mixed>>  $orders  OrderFields key => value
     */
    public function createFromOrders(array $orders, string $idempotencyKey, User $by): StockImportBatch
    {
        return $this->createFromRows($orders, $idempotencyKey, $by, StockImportBatch::KIND_ORDERS);
    }

    /**
     * A draft batch from rows already in field => value form: orders (OrderFields) or,
     * for kind "items", plain item records (ImportFields).
     */
    public function createFromRows(array $rows, string $idempotencyKey, User $by, string $kind = StockImportBatch::KIND_ITEMS): StockImportBatch
    {
        $isOrders = $kind === StockImportBatch::KIND_ORDERS;
        $fields = $isOrders ? OrderFields::keys() : ImportFields::keys();
        $orders = $rows;

        $batch = StockImportBatch::create([
            'batch_code' => $this->codes->batchCode(),
            'source' => $isOrders ? ImportSource::Paste : ImportSource::Manual,
            'kind' => $kind,
            'status' => ImportBatchStatus::Draft,
            'idempotency_key' => $idempotencyKey,
            'column_mapping' => ['headers' => $isOrders ? array_map([OrderFields::class, 'label'], $fields) : $fields, 'map' => array_combine($fields, $fields)],
            'created_by' => $by->id,
        ]);

        $now = now();
        foreach (array_chunk(array_values($orders), 500, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $i => $order) {
                $input = [];
                foreach ($fields as $field) {
                    $value = $order[$field] ?? null;
                    $input[$field] = is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
                }
                $rows[] = [
                    'stock_import_batch_id' => $batch->id,
                    'row_number' => $i + 1,
                    'raw' => json_encode($input, JSON_UNESCAPED_UNICODE),
                    'input' => json_encode($input, JSON_UNESCAPED_UNICODE),
                    'status' => ImportRowStatus::Draft->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            StockImportRow::insert($rows);
        }

        return $this->validator->validate($batch)->fresh();
    }

    /** Close an API batch that was refused, so it never shows as waiting. */
    public function reject(StockImportBatch $batch, string $reason): void
    {
        $batch->update(['status' => ImportBatchStatus::Cancelled, 'error_message' => mb_substr($reason, 0, 500)]);
    }

    /** Correct one row by hand. */
    public function updateRow(StockImportRow $row, array $values): StockImportBatch
    {
        $batch = $row->batch;
        $this->guardEditable($batch);

        $input = $row->input ?? [];
        foreach (ImportFields::keys() as $field) {
            if (array_key_exists($field, $values)) {
                $input[$field] = $values[$field] === null ? null : trim((string) $values[$field]);
            }
        }

        $row->update(['input' => $input, 'edited' => true]);

        return $this->validator->validate($batch);
    }

    public function setExcluded(StockImportRow $row, bool $excluded): StockImportBatch
    {
        $batch = $row->batch;
        $this->guardEditable($batch);

        // Re-included rows are re-checked, so they come back as valid or invalid.
        $row->update(['status' => $excluded ? ImportRowStatus::Excluded : ImportRowStatus::Draft]);

        return $this->validator->validate($batch);
    }

    public function excludeInvalid(StockImportBatch $batch): StockImportBatch
    {
        $this->guardEditable($batch);
        $batch->rows()->where('status', ImportRowStatus::Invalid->value)->update(['status' => ImportRowStatus::Excluded->value]);

        return $this->validator->validate($batch);
    }

    public function cancel(StockImportBatch $batch, User $by): void
    {
        $this->guardEditable($batch);

        // Freeing the file hash lets the corrected file be uploaded again.
        $batch->update(['status' => ImportBatchStatus::Cancelled, 'file_hash' => null]);
        $this->audit->log('stock_import.cancelled', $batch, new: ['batch_code' => $batch->batch_code], user: $by);
    }

    // Internals

    private function guardEditable(StockImportBatch $batch): void
    {
        if (! $batch->status->isEditable()) {
            throw ValidationException::withMessages(['batch' => "{$batch->batch_code} is {$batch->status->label()} and can no longer be changed."]);
        }
    }
}
