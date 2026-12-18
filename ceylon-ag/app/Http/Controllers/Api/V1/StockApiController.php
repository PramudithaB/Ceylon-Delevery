<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StockUnitStatus;
use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockUnit;
use App\Services\Stock\StockApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Item API, v1. Everything an API client can read is limited to items whose labels
 * were printed and confirmed (StockUnit::labelConfirmed: In Warehouse, Shipping, …), plus its own batches.
 */
class StockApiController extends Controller
{
    public function products(): JsonResponse
    {
        return response()->json(['data' => Product::active()->orderBy('name')->get()->map(fn (Product $p) => [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'size' => $p->size,
        ])]);
    }

    public function units(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['nullable', 'integer'],
            // IN_WAREHOUSE or in_warehouse
            'status' => ['nullable', 'in:'.implode(',', array_merge(...array_map(fn ($s) => [$s->value, strtoupper($s->value)], StockUnitStatus::labelConfirmed())))],
            'received_from' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $units = StockUnit::labelConfirmed()
            ->with('product:id,name,sku')
            ->when($data['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', strtolower($s)))
            ->when($data['received_from'] ?? null, fn ($q, $d) => $q->whereDate('received_date', '>=', $d))
            ->orderBy('id')
            ->paginate($data['per_page'] ?? 100)
            ->withQueryString();

        return response()->json([
            'data' => $units->getCollection()->map(fn (StockUnit $u) => $this->present($u)),
            'meta' => ['current_page' => $units->currentPage(), 'last_page' => $units->lastPage(), 'per_page' => $units->perPage(), 'total' => $units->total()],
            'links' => ['next' => $units->nextPageUrl(), 'prev' => $units->previousPageUrl()],
        ]);
    }

    public function showUnit(string $code): JsonResponse
    {
        $unit = StockUnit::findByCode($code);

        // Unprinted (or unknown) units look the same from outside: not found.
        abort_if(! $unit || ! in_array($unit->status, StockUnitStatus::labelConfirmed(), true), 404, 'No item with a confirmed label has this code.');

        return response()->json(['data' => $this->present($unit->load('product:id,name,sku'))]);
    }

    public function storeBatch(Request $request, StockApiService $api): JsonResponse
    {
        return $this->store($request, $api, StockImportBatch::KIND_ITEMS);
    }

    /** POST /orders: the same order rules, IDs and mandatory label printing as Bulk Order Entry. */
    public function storeOrders(Request $request, StockApiService $api): JsonResponse
    {
        return $this->store($request, $api, StockImportBatch::KIND_ORDERS);
    }

    private function store(Request $request, StockApiService $api, string $kind): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');

        if (! preg_match('/^[A-Za-z0-9_\-:.]{8,100}$/', $key)) {
            return response()->json(['message' => 'Send an Idempotency-Key header (8–100 letters, digits, - _ : .), unique for each new batch, e.g. a UUID.'], 400);
        }

        if (strlen($request->getContent()) > config('stock.api_max_body_kb') * 1024) {
            return response()->json(['message' => 'The request is too large. Send at most '.config('stock.api_max_items').' items per request.'], 413);
        }

        if (! $request->isJson() || ! is_array(json_decode($request->getContent(), true))) {
            return response()->json(['message' => 'Send the body as JSON with Content-Type: application/json.'], 415);
        }

        $payload = $request->json()->all();
        [$status, $body, $replayed] = $api->submit($this->client($request), $key, is_array($payload) ? $payload : [], $request->ip(), $kind);

        return response()->json($body, $status, $replayed ? ['Idempotent-Replayed' => 'true'] : []);
    }

    public function showBatch(Request $request, string $batchCode, StockApiService $api): JsonResponse
    {
        $batch = StockImportBatch::where('batch_code', strtoupper($batchCode))
            ->whereHas('apiSync', fn ($q) => $q->where('api_client_id', $this->client($request)->id))
            ->with('apiSync')
            ->first();

        // Batches of other clients, or made in the admin panel, are not visible.
        abort_unless($batch, 404, 'No batch with this code was sent by this API client.');

        return response()->json(['data' => $api->batchPayload($batch)]);
    }

    private function present(StockUnit $u): array
    {
        return [
            'item_id' => $u->unit_code, 'waybill_id' => $u->waybill_code, 'barcode' => $u->barcode,
            'product' => $u->product_id ? ['id' => $u->product_id, 'name' => $u->product->name, 'sku' => $u->product->sku] : null,
            'order' => $u->isOrder() ? [
                'order_number' => $u->order_number, 'customer_name' => $u->customer_name, 'address' => $u->customer_address,
                'description' => $u->order_description, 'phone' => $u->customer_phone, 'phone_2' => $u->customer_phone_2,
                'cod_amount' => $u->cod_amount, 'city' => $u->city, 'remarks' => $u->remarks,
            ] : null,
            'variant' => $u->variant, 'status' => strtoupper($u->status->value), 'received_date' => $u->received_date->toDateString(),
            'shipped_at' => $u->shipped_at?->toIso8601String(),
            'batch_number' => $u->batch_number, 'reference_number' => $u->reference_number, 'external_reference' => $u->external_reference,
        ];
    }

    private function client(Request $request): ApiClient
    {
        return $request->attributes->get('api_client');
    }
}
