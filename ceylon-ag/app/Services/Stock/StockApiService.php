<?php

namespace App\Services\Stock;

use App\Enums\ApiSyncStatus;
use App\Enums\ImportBatchStatus;
use App\Enums\ImportRowStatus;
use App\Enums\StockUnitStatus;
use App\Models\ApiClient;
use App\Models\ApiStockSync;
use App\Models\ApiStockSyncItem;
use App\Models\StockImportBatch;
use App\Services\AuditLogger;
use App\Services\Orders\OrderFields;
use App\Services\Stock\Import\StockImportService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * POST /api/v1/batches: bulk item registration (product rows).
 * POST /api/v1/orders: bulk order registration, with the same checks as Bulk Order Entry.
 *
 * Idempotent: the first request with an Idempotency-Key is processed and its response
 * stored; repeats of the same request get that stored response back. Reusing a key
 * for a different request is refused.
 *
 * All-or-nothing: if any item is invalid, or was already sent before (same
 * external_reference), nothing is imported and every problem is listed.
 *
 * Each accepted record becomes one item with its own Item ID, Waybill ID and barcode,
 * at Pending Print. It only reaches In Warehouse, and the read endpoints, after an
 * Admin prints and confirms its label: the same mandatory printing as an upload.
 */
class StockApiService
{
    public function __construct(
        private readonly StockImportService $imports,
        private readonly StockBatchSaver $saver,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{0:int, 1:array, 2:bool} http status, body, replayed */
    public function submit(ApiClient $client, string $key, array $payload, ?string $ip, string $kind = StockImportBatch::KIND_ITEMS): array
    {
        $orders = $kind === StockImportBatch::KIND_ORDERS;
        if ($orders && is_array($payload['items'] ?? null)) {
            // An order's own number is its external reference: it can never be registered twice.
            $payload['items'] = array_map(fn ($i) => is_array($i) && isset($i['order_number']) && is_scalar($i['order_number'])
                ? ['external_reference' => trim((string) $i['order_number']), ...$i] : $i, $payload['items']);
        }

        $hash = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));

        if ($existing = $this->find($client, $key)) {
            return $this->replay($existing, $hash);
        }

        try {
            $sync = ApiStockSync::create([
                'api_client_id' => $client->id,
                'idempotency_key' => $key,
                'request_hash' => $hash,
                'external_batch_reference' => is_string($payload['reference'] ?? null) ? mb_substr($payload['reference'], 0, 100) : null,
                'status' => ApiSyncStatus::Received,
                'request_payload' => $payload,
                'items_count' => is_array($payload['items'] ?? null) ? count($payload['items']) : 0,
                'ip_address' => $ip,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->replay($this->find($client, $key), $hash); // same request arrived twice at once
        }

        try {
            return [...$this->process($client, $sync, $payload, $kind), false];
        } catch (Throwable $e) {
            // Unexpected failure: record it and free the key so the client can safely retry.
            $sync->update([
                'status' => ApiSyncStatus::Failed, 'http_status' => 500, 'idempotency_key' => null,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            throw $e;
        }
    }

    public function batchPayload(StockImportBatch $batch): array
    {
        $byStatus = $batch->units()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $visible = collect(StockUnitStatus::warehouseVisible())->sum(fn ($s) => (int) ($byStatus[$s->value] ?? 0));

        return [
            'batch_code' => $batch->batch_code,
            'status' => $batch->status->value,
            'status_label' => $batch->status->label(),
            'reference' => $batch->apiSync?->external_batch_reference,
            'records' => $batch->total_rows,
            'items_created' => $batch->units_created,
            'items_awaiting_labels' => $batch->status->needsPrinting() || $batch->status === ImportBatchStatus::Processing
                ? $batch->total_units - $visible - (int) ($byStatus[StockUnitStatus::PrintedConfirmed->value] ?? 0) - (int) ($byStatus[StockUnitStatus::Shipping->value] ?? 0) : 0,
            'items_in_warehouse' => $visible,
            'items_shipping' => (int) ($byStatus[StockUnitStatus::Shipping->value] ?? 0),
            'labels_printed_at' => $batch->printed_at?->toIso8601String(),
            'created_at' => $batch->created_at->toIso8601String(),
        ];
    }

    // Internals

    private function process(ApiClient $client, ApiStockSync $sync, array $payload, string $kind): array
    {
        $orders = $kind === StockImportBatch::KIND_ORDERS;
        $noun = $orders ? 'orders' : 'items';
        $validator = Validator::make($payload, $orders ? $this->orderRules() : $this->rules(), [
            'items.*.sku.required_without' => 'Give sku or product_name.',
            'items.*.external_reference.distinct' => 'external_reference appears more than once in this request.',
            'items.*.order_number.distinct' => 'order_number appears more than once in this request.',
        ]);

        if ($validator->fails()) {
            return $this->finish($sync, 422, ['message' => "The request was rejected. No {$noun} were registered.", 'errors' => $validator->errors()->toArray()], ApiSyncStatus::Rejected);
        }

        $items = array_values($validator->validated()['items']);
        $owner = $client->creator;

        // Items already registered by an earlier request of this client.
        $earlier = ApiStockSyncItem::where('api_client_id', $client->id)->where('status', 'created')
            ->whereIn('external_reference', array_column($items, 'external_reference'))
            ->with('sync.batch:id,api_stock_sync_id,batch_code')->get()->keyBy('external_reference');

        $errors = [];
        foreach ($items as $i => $item) {
            if ($dup = $earlier[$item['external_reference']] ?? null) {
                $errors["items.{$i}.external_reference"] = ["Already imported in {$dup->sync?->batch?->batch_code}."];
            }
        }
        if ($errors) {
            $this->storeItems($sync, $client, $items, 'duplicate', $errors);

            return $this->finish($sync, 422, ['message' => "Some {$noun} were already sent. No {$noun} were registered.", 'errors' => $errors], ApiSyncStatus::Rejected);
        }

        $batch = $this->imports->createFromApi($items, $sync, $owner, $kind);

        if ($batch->status !== ImportBatchStatus::Validated) {
            foreach ($batch->rows()->where('status', ImportRowStatus::Invalid->value)->get() as $row) {
                foreach ($row->errors ?? [] as $field => $message) {
                    $errors['items.'.($row->row_number - 1).'.'.$field][] = $message;
                }
            }
            if ($batch->error_message) {
                $errors['items'][] = $batch->error_message;
            }
            $this->imports->reject($batch, 'Rejected through the API: invalid items.');
            $this->storeItems($sync, $client, $items, 'failed', $errors);

            return $this->finish($sync, 422, ['message' => "Some {$noun} are invalid. No {$noun} were registered.", 'errors' => $errors], ApiSyncStatus::Rejected);
        }

        try {
            $savedNow = $this->saver->save($batch, $owner);
        } catch (ValidationException $e) {
            $this->imports->reject($batch, 'Rejected through the API: '.implode(' ', Arr::flatten($e->errors())));

            return $this->finish($sync, 422, ['message' => "The batch could not be saved. No {$noun} were registered.", 'errors' => $e->errors()], ApiSyncStatus::Rejected);
        }

        $rowIds = $batch->rows()->pluck('id', 'row_number');
        $this->storeItems($sync, $client, $items, 'created', [], $rowIds->all());
        $batch->refresh();

        $this->audit->log('stock_api.batch_received', $batch, new: [
            'api_client' => $client->name, 'batch_code' => $batch->batch_code, 'kind' => $kind, 'items' => $batch->total_units, 'idempotency_key' => $sync->idempotency_key,
        ], user: $owner);

        return $this->finish($sync, $savedNow ? 201 : 202, [
            'message' => $savedNow
                ? ucfirst($noun).' registered. Their labels must be printed and confirmed by an Admin before they are In Warehouse.'
                : ucfirst($noun).' accepted and being saved. Check the batch for progress.',
            'data' => $this->batchPayload($batch),
        ], ApiSyncStatus::Succeeded, $batch->units_created);
    }

    private function rules(): array
    {
        return [
            'reference' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('stock.api_max_items')],
            'items.*' => ['array'],
            'items.*.external_reference' => ['required', 'string', 'max:100', 'distinct'],
            'items.*.sku' => ['nullable', 'string', 'max:50', 'required_without:items.*.product_name'],
            'items.*.product_name' => ['nullable', 'string', 'max:255'],
            'items.*.variant' => ['nullable', 'string', 'max:100'],
            'items.*.batch_number' => ['nullable', 'string', 'max:100'],
            'items.*.reference_number' => ['nullable', 'string', 'max:100'],
            'items.*.received_date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** Shape only; the order rules themselves are OrderRowChecker's, as on Bulk Order Entry. */
    private function orderRules(): array
    {
        $rules = [
            'reference' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:'.config('stock.api_max_items')],
            'items.*' => ['array'],
        ];
        foreach (OrderFields::keys() as $field) {
            $rules["items.*.{$field}"] = ['nullable', 'max:2000', function ($attribute, $value, $fail) {
                if (! is_scalar($value)) {
                    $fail("{$attribute} must be text or a number.");
                }
            }];
        }
        $rules['items.*.order_number'] = ['required', 'string', 'max:50', 'distinct'];
        $rules['items.*.external_reference'] = ['required', 'string', 'max:100']; // = order_number

        return $rules;
    }

    private function storeItems(ApiStockSync $sync, ApiClient $client, array $items, string $status, array $errors, array $rowIds = []): void
    {
        $now = now();
        foreach (array_chunk($items, 500, true) as $chunk) {
            ApiStockSyncItem::insert(array_map(function ($i) use ($chunk, $sync, $client, $status, $errors, $rowIds, $now) {
                $item = $chunk[$i];
                $itemErrors = collect($errors)->filter(fn ($m, $k) => str_starts_with($k, "items.{$i}."))->flatten()->implode(' ');

                return [
                    'api_stock_sync_id' => $sync->id,
                    'api_client_id' => $client->id,
                    'external_reference' => $item['external_reference'],
                    'product_sku' => isset($item['sku']) ? mb_substr((string) $item['sku'], 0, 50) : null,
                    'status' => $status === 'created' ? 'created' : ($itemErrors !== '' ? $status : 'not_imported'),
                    'error' => $itemErrors ?: null,
                    'stock_import_row_id' => $rowIds[$i + 1] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }, array_keys($chunk)));
        }
    }

    private function finish(ApiStockSync $sync, int $status, array $body, ApiSyncStatus $syncStatus, int $units = 0): array
    {
        $sync->update([
            'status' => $syncStatus,
            'http_status' => $status,
            'response_payload' => $body,
            'units_created' => $units,
            'error_message' => $status >= 400 ? $body['message'] : null,
        ]);

        return [$status, $body];
    }

    private function find(ApiClient $client, string $key): ?ApiStockSync
    {
        return ApiStockSync::where('api_client_id', $client->id)->where('idempotency_key', $key)->first();
    }

    private function replay(ApiStockSync $sync, string $hash): array
    {
        if (! hash_equals((string) $sync->request_hash, $hash)) {
            return [409, ['message' => 'This Idempotency-Key was already used for a different request. Use a new key for new items.'], false];
        }

        if ($sync->http_status === null) {
            return [409, ['message' => 'This request is still being processed. Retry in a few seconds.'], false];
        }

        return [$sync->http_status, $sync->response_payload, true];
    }
}
