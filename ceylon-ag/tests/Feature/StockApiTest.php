<?php

namespace Tests\Feature;

use App\Enums\ApiSyncStatus;
use App\Enums\ImportBatchStatus;
use App\Models\ApiClient;
use App\Models\ApiStockSync;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Stock\StockPrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ApiClient $client;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 09:00:00');
        $this->admin = User::factory()->admin()->create();
        Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01', 'size' => '200 ml']);
        Product::factory()->create(['name' => 'BEEVER', 'sku' => null, 'size' => '100 ml']);
        [$this->client, $this->token] = ApiClient::issue('Factory system', $this->admin);
    }

    private function item(array $overrides = []): array
    {
        // One item = one physical item = one label.
        return ['external_reference' => 'L-'.Str::random(6), 'sku' => 'CAM-01', 'batch_number' => 'LOT-1', ...$overrides];
    }

    private function send(array $payload, ?string $key = null, ?string $token = null)
    {
        return $this->withHeaders([
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'Idempotency-Key' => $key ?? (string) Str::uuid(),
        ])->postJson('/api/v1/batches', $payload);
    }

    private function apiGet(string $uri, ?string $token = null)
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.($token ?? $this->token)])->getJson('/api/v1'.$uri);
    }

    // Authentication

    public function test_requests_need_a_valid_active_token_with_the_right_permission(): void
    {
        $this->postJson('/api/v1/batches', ['items' => [$this->item()]])->assertUnauthorized();
        $this->send(['items' => [$this->item()]], token: $this->token.'x')->assertUnauthorized();
        $this->send(['items' => [$this->item()]], token: 'cag_aaaaaaaa_'.Str::random(40))->assertUnauthorized();

        [, $readOnly] = ApiClient::issue('Reporting', $this->admin, ['items:read']);
        $this->send(['items' => [$this->item()]], token: $readOnly)->assertForbidden();
        $this->apiGet('/items', $readOnly)->assertOk();

        $this->client->forceFill(['is_active' => false])->save();
        $this->send(['items' => [$this->item()]])->assertUnauthorized();
        $this->assertSame(0, StockImportBatch::count());
    }

    public function test_html_requests_still_get_json_errors(): void
    {
        $this->call('GET', '/api/v1/items')->assertUnauthorized()->assertJson(['message' => 'Missing, invalid or revoked API token.']);
    }

    public function test_rotating_a_token_stops_the_old_one_at_once(): void
    {
        $old = $this->token;
        $new = $this->client->rotateToken();

        $this->apiGet('/products', $old)->assertUnauthorized();
        $this->apiGet('/products', $new)->assertOk();
    }

    // Sending items

    public function test_valid_batch_gets_unique_ids_but_waits_for_label_printing(): void
    {
        $res = $this->send(['reference' => 'GRN-42', 'items' => [
            $this->item(['external_reference' => 'GRN-42-1']),
            $this->item(['external_reference' => 'GRN-42-2']),
            $this->item(['external_reference' => 'GRN-42-3', 'sku' => null, 'product_name' => 'beever', 'variant' => 'Mint', 'received_date' => '2026-12-12']),
        ]]);

        $res->assertCreated()->assertJsonPath('data.status', 'saved_pending_print')
            ->assertJsonPath('data.items_created', 3)->assertJsonPath('data.items_in_warehouse', 0)
            ->assertJsonPath('data.items_awaiting_labels', 3)->assertJsonPath('data.reference', 'GRN-42')
            ->assertJsonMissingPath('data.units_total');

        $batch = StockImportBatch::sole();
        $this->assertSame('api', $batch->source->value);
        $this->assertSame($this->admin->id, $batch->created_by, 'Owned by the Admin who created the client');
        $this->assertSame(3, StockUnit::where('status', 'saved_pending_print')->count());
        $this->assertSame(['GRN-42-1', 'GRN-42-2', 'GRN-42-3'], StockUnit::orderBy('id')->pluck('external_reference')->all(), 'One item per record');
        $this->assertSame(3, StockUnit::distinct()->count('waybill_code'));

        // TEST 2: not visible through the API until printed and confirmed.
        $this->apiGet('/items')->assertOk()->assertJsonPath('meta.total', 0);
        $this->apiGet('/items/ITM00000018')->assertNotFound();
        $this->apiGet('/stock')->assertNotFound();

        $sync = ApiStockSync::sole();
        $this->assertSame([ApiSyncStatus::Succeeded, 201, 3], [$sync->status, $sync->http_status, $sync->units_created]);
        $this->assertSame(['created', 'created', 'created'], $sync->items()->pluck('status')->all());
        $this->assertTrue(AuditLog::where('action', 'stock_api.batch_received')->exists());

        // Same mandatory printing as an upload.
        $job = app(StockPrintService::class)->open($batch, $this->admin, '4x6');
        app(StockPrintService::class)->confirm($job, $this->admin, 3);

        $this->apiGet('/items?product_id=1')->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.item_id', 'ITEM-000001')->assertJsonPath('data.0.waybill_id', 'WAY-20261214-000001')
            ->assertJsonPath('data.0.barcode', 'ITM00000018')->assertJsonPath('data.0.external_reference', 'GRN-42-1')
            ->assertJsonPath('data.0.status', 'IN_WAREHOUSE');
        $this->apiGet('/items?status=IN_WAREHOUSE')->assertJsonPath('meta.total', 3);
        $this->apiGet('/items/itm00000018')->assertOk()->assertJsonPath('data.status', 'IN_WAREHOUSE');
        $this->apiGet('/items/ITEM-000003')->assertOk()->assertJsonPath('data.variant', 'Mint');
        $this->apiGet('/batches/'.$batch->batch_code)->assertOk()->assertJsonPath('data.items_in_warehouse', 3)->assertJsonPath('data.status', 'printed_confirmed');
    }

    public function test_same_request_with_same_key_is_processed_once(): void
    {
        $payload = ['items' => [$this->item(['external_reference' => 'A-1'])]];

        $first = $this->send($payload, 'key-000000001')->assertCreated();
        $second = $this->send($payload, 'key-000000001')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json(), $second->json());
        $this->assertSame(1, StockImportBatch::count());
        $this->assertSame(1, StockUnit::count());
        $this->assertSame(1, ApiStockSync::count());
    }

    public function test_reusing_a_key_for_different_items_is_refused(): void
    {
        $this->send(['items' => [$this->item(['batch_number' => 'LOT-1'])]], 'key-000000002')->assertCreated();
        $this->send(['items' => [$this->item(['batch_number' => 'LOT-2'])]], 'key-000000002')->assertStatus(409);

        $this->assertSame(1, StockUnit::count());
    }

    public function test_the_same_line_is_never_imported_twice_even_with_a_new_key(): void
    {
        $this->send(['items' => [$this->item(['external_reference' => 'LINE-7'])]])->assertCreated();

        $res = $this->send(['items' => [$this->item(['external_reference' => 'LINE-8']), $this->item(['external_reference' => 'LINE-7'])]]);

        $res->assertUnprocessable()->assertJsonPath('errors', ['items.1.external_reference' => ['Already imported in BATCH-20261214-0001.']]);
        $this->assertSame(1, StockUnit::count(), 'LINE-8 was not registered either: all or nothing');
        $this->assertSame(['not_imported', 'duplicate'], ApiStockSync::latest('id')->first()->items()->orderBy('id')->pluck('status')->all());
    }

    public function test_invalid_items_reject_the_whole_request_and_list_every_problem(): void
    {
        $res = $this->send(['items' => [
            $this->item(),
            $this->item(['sku' => 'NOPE']),
            $this->item(['batch_number' => str_repeat('L', 101)]),
            $this->item(['sku' => null]),
            $this->item(['received_date' => '14/12/2026']),
        ]]);

        $res->assertUnprocessable()->assertJsonPath('message', 'The request was rejected. No items were registered.')
            ->assertJsonValidationErrors(['items.2.batch_number', 'items.3.sku', 'items.4.received_date']);
        $this->assertSame(0, StockImportBatch::count(), 'Shape errors are caught before a batch is made');

        $res = $this->send(['items' => [$this->item(), $this->item(['sku' => 'NOPE']), $this->item(['received_date' => '2027-01-01'])]]);
        $res->assertUnprocessable()->assertJsonPath('message', 'Some items are invalid. No items were registered.')
            ->assertJsonPath('errors', [
                'items.1.sku' => ['No product has SKU "NOPE".'],
                'items.2.received_date' => ['Received date is in the future.'],
            ]);

        $this->assertSame(0, StockUnit::count());
        $this->assertSame(ImportBatchStatus::Cancelled, StockImportBatch::sole()->status, 'The refused batch is closed, not left waiting');
        $this->assertSame(ApiSyncStatus::Rejected, ApiStockSync::latest('id')->first()->status);
    }

    public function test_rejected_requests_can_be_replayed_and_fixed_with_a_new_key(): void
    {
        $bad = ['items' => [$this->item(['sku' => 'NOPE', 'external_reference' => 'X-1'])]];
        $this->send($bad, 'key-000000003')->assertUnprocessable();
        $this->send($bad, 'key-000000003')->assertUnprocessable()->assertHeader('Idempotent-Replayed', 'true');

        $this->send(['items' => [$this->item(['external_reference' => 'X-1'])]], 'key-000000004')->assertCreated();
    }

    public function test_idempotency_key_and_body_are_required(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->postJson('/api/v1/batches', ['items' => [$this->item()]])
            ->assertStatus(400);
        $this->send(['items' => [$this->item()]], 'short')->assertStatus(400);
        $this->send([])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->send(['items' => array_fill(0, 3, $this->item(['external_reference' => 'SAME']))])->assertJsonValidationErrors('items.1.external_reference');
    }

    public function test_big_api_batches_are_saved_in_the_background(): void
    {
        config(['stock.sync_unit_limit' => 5]);
        Queue::fake();

        $items = array_map(fn ($i) => $this->item(['external_reference' => "BIG-{$i}"]), range(1, 50));
        $this->send(['items' => $items])->assertAccepted()->assertJsonPath('data.status', 'processing');
        $this->assertSame(0, StockUnit::count());
    }

    // Reading

    public function test_clients_only_see_their_own_batches(): void
    {
        $this->send(['items' => [$this->item()]])->assertCreated();
        $code = StockImportBatch::sole()->batch_code;
        [, $other] = ApiClient::issue('Other system', $this->admin);

        $this->apiGet("/batches/{$code}")->assertOk();
        $this->apiGet("/batches/{$code}", $other)->assertNotFound();
        $this->apiGet('/batches/BATCH-20991231-0001')->assertNotFound();
    }

    public function test_products_list_shows_active_products(): void
    {
        Product::factory()->create(['name' => 'OLD', 'is_active' => false]);

        $this->apiGet('/products')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1', ['id' => 1, 'name' => 'PESTO', 'sku' => 'CAM-01', 'size' => '200 ml']);
    }

    public function test_requests_are_rate_limited_per_token(): void
    {
        config(['stock.api_rate_per_minute' => 3]);

        foreach (range(1, 3) as $i) {
            $this->apiGet('/products')->assertOk();
        }
        $this->apiGet('/products')->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_tokens_are_never_stored_or_returned(): void
    {
        $this->send(['items' => [$this->item()]]);

        $this->assertNotSame($this->token, $this->client->fresh()->token_hash);
        $this->assertStringNotContainsString($this->token, json_encode(ApiStockSync::sole()->toArray()));
        $this->assertStringNotContainsString($this->token, json_encode(AuditLog::all()->toArray()));
        $this->assertNotNull($this->client->fresh()->last_used_at);
    }

    // Admin pages

    public function test_admin_creates_client_and_sees_token_once(): void
    {
        $this->actingAs($this->admin)->post(route('admin.api-clients.store'), ['name' => 'ERP', 'abilities' => ['items:read']])
            ->assertRedirect(route('admin.api-clients.index'));
        $token = session('api_token')['token'];

        $this->get(route('admin.api-clients.index'))->assertOk()->assertSee($token);
        $this->get(route('admin.api-clients.index'))->assertOk()->assertDontSee($token);

        $erp = ApiClient::where('name', 'ERP')->first();
        $this->assertSame(['items:read'], $erp->abilities);
        $this->get('/api/v1/products', ['Authorization' => "Bearer {$token}"])->assertOk();

        $this->post(route('admin.api-clients.toggle', $erp));
        $this->assertFalse($erp->fresh()->is_active);
        $this->assertTrue(AuditLog::where('action', 'api_client.revoked')->exists());

        $this->post(route('admin.api-clients.store'), ['name' => 'X', 'abilities' => ['admin:all']])->assertSessionHasErrors('abilities.0');
    }

    public function test_sync_history_docs_and_admin_only_access(): void
    {
        $this->send(['items' => [$this->item(['sku' => 'NOPE'])]]);
        $sync = ApiStockSync::sole();
        $this->actingAs($this->admin);

        $this->get(route('admin.api-syncs.index'))->assertOk()->assertSee('Factory system')->assertSee('Rejected');
        $this->get(route('admin.api-syncs.show', $sync))->assertOk()->assertSee('No product has SKU')->assertSee('NOPE');
        $this->get(route('admin.api-docs'))->assertOk()->assertSee('Idempotency-Key')->assertSee(url('/api/v1/batches'))->assertDontSee('unit_price')->assertDontSee('quantity');

        $this->actingAs(User::factory()->create());
        $this->get(route('admin.api-clients.index'))->assertForbidden();
        $this->get(route('admin.api-syncs.show', $sync))->assertForbidden();
        $this->post(route('admin.api-clients.store'), ['name' => 'Sneaky', 'abilities' => ['items:write']])->assertForbidden();
        $this->assertNull(ApiClient::where('name', 'Sneaky')->first());
    }
}
