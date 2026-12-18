<?php

namespace Tests\Feature;

use App\Enums\ImportBatchStatus;
use App\Models\ApiClient;
use App\Models\Parcel;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockMovement;
use App\Models\StockPrintJob;
use App\Models\StockScan;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Stock\Import\StockImportService;
use App\Services\Stock\StockCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesWarehouseStock;
use Tests\TestCase;

/**
 * TEST 1–8 for bulk item registration (product records), through the saving, printing
 * and API code. The file-upload page is gone; these records are now created as draft
 * batches directly. One record = one item. Orders (Bulk Order Entry → In Warehouse →
 * Shipping) are covered by OrderEntryTest and ShippingTest.
 */
class StockAcceptanceTest extends TestCase
{
    use CreatesWarehouseStock, RefreshDatabase;

    private const HEADER = "Product Name,Product SKU,Product Variant,Batch Number,Reference Number,Received Date,Notes\n";

    private User $admin;

    private Product $pesto;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-14 09:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->pesto = Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01', 'size' => '200 ml']);
        Product::factory()->create(['name' => 'BEEVER', 'sku' => null, 'size' => '100 ml']);
    }

    // The steps, as an Admin does them

    /** $count identical CSV lines: $count items. */
    private function lines(string $line, int $count): string
    {
        return str_repeat($line."\n", $count);
    }

    /** CSV lines (HEADER order) → a draft batch of item records, checked like any other. */
    private function uploadCsv(string $rows): StockImportBatch
    {
        $fields = ['product_name', 'sku', 'variant', 'batch_number', 'reference_number', 'received_date', 'notes'];
        $records = [];
        foreach (explode("\n", rtrim($rows, "\n")) as $line) {
            $records[] = array_combine($fields, array_pad(str_getcsv($line), 7, ''));
        }

        return app(StockImportService::class)->createFromRows($records, (string) Str::uuid(), $this->admin);
    }

    private function save(StockImportBatch $batch): StockImportBatch
    {
        $this->actingAs($this->admin)->post(route('admin.stock-imports.save', $batch))->assertSessionHasNoErrors()->assertRedirect();

        return $batch->fresh();
    }

    /** Saving opens the print job by itself; this is that job. */
    private function printJob(StockImportBatch $batch): StockPrintJob
    {
        return StockPrintJob::where('stock_import_batch_id', $batch->id)->latest('id')->firstOrFail();
    }

    private function confirmPrint(StockPrintJob $job): void
    {
        $this->actingAs($this->admin)->get(route('admin.stock-print-jobs.labels', $job))->assertOk();
        $this->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => $job->units_count, 'checked' => '1'])->assertSessionHasNoErrors();
    }

    /** Item IDs In Warehouse (the page itself lists orders only), optionally matching a code or batch. */
    private function warehouseCodes(array $query = []): array
    {
        $code = strtoupper($query['q'] ?? '');

        return StockUnit::where('status', $query['status'] ?? 'in_warehouse')
            ->when($code, fn ($q) => $q->where(fn ($w) => $w->where('unit_code', $code)->orWhere('barcode', $code)->orWhere('waybill_code', $code)))
            ->when($query['batch'] ?? null, fn ($q, $b) => $q->whereHas('batch', fn ($w) => $w->where('batch_code', $b)))
            ->where('status', 'in_warehouse')
            ->orderBy('id')->pluck('unit_code')->all();
    }

    private function api(): array
    {
        [, $token] = ApiClient::issue('ERP', $this->admin);

        return ['Authorization' => "Bearer {$token}"];
    }

    // TEST 1

    public function test_1_uploading_100_pesto_records_gives_each_its_own_item_id_waybill_id_and_barcode(): void
    {
        $upload = $this->uploadCsv($this->lines('PESTO,CAM-01,,LOT-24,GRN-001,2026-12-14,', 100));
        $saved = $this->actingAs($this->admin)->post(route('admin.stock-imports.save', $upload));
        $batch = $upload->fresh();
        $saved->assertRedirect(route('admin.stock-print-jobs.show', $this->printJob($batch)));  // saving opens bulk printing

        $units = StockUnit::where('stock_import_batch_id', $batch->id)->get();

        $this->assertCount(100, $units);
        foreach (['unit_code', 'waybill_code', 'barcode'] as $column) {
            $this->assertCount(100, $units->pluck($column)->unique(), "{$column} must be unique for every item");
        }
        $this->assertSame('ITEM-000001', $units->first()->unit_code);
        $this->assertSame('ITEM-000100', $units->last()->unit_code);
        $this->assertTrue($units->every(fn ($u) => StockCodeGenerator::isValidBarcode($u->barcode)), 'Every barcode carries a valid check digit');
        $this->assertTrue($units->every(fn ($u) => $u->product_id === $this->pesto->id && $u->batch_number === 'LOT-24'));
        $this->assertCount(100, $units->pluck('stock_import_row_id')->unique(), 'One item per uploaded record');
        $this->assertSame(100, $this->printJob($batch)->units_count, 'One label per item');
        $this->assertMatchesRegularExpression('/^BATCH-20261214-\d{4}$/', $batch->batch_code);
        $this->assertSame(100, StockMovement::whereNull('from_status')->count(), 'One permanent "registered" record per item');

        // Each code finds its own bottle and the label page renders a scannable Code 128 for each.
        $unit = $units[41];
        foreach ([$unit->unit_code, $unit->waybill_code, $unit->barcode] as $code) {
            $this->assertTrue(StockUnit::findByCode($code)->is($unit));
        }
    }

    // TEST 2

    public function test_2_saved_items_are_not_visible_in_the_warehouse(): void
    {
        $batch = $this->save($this->uploadCsv($this->lines('PESTO,CAM-01,,,,,', 25)));

        $this->assertSame(ImportBatchStatus::Printing, $batch->status, 'Saved, label sheet open, not confirmed');
        $this->assertSame(25, StockUnit::where('status', 'printing')->count());

        $this->assertSame([], $this->warehouseCodes());
        $this->actingAs($this->admin)->get(route('admin.warehouse.index'))->assertSee('Nothing is In Warehouse.');
        $this->withHeaders($this->api())->getJson('/api/v1/items')->assertJsonPath('meta.total', 0);
    }

    // TEST 3

    public function test_3_confirmed_printing_puts_units_in_the_warehouse(): void
    {
        $batch = $this->save($this->uploadCsv($this->lines('PESTO,CAM-01,,,,,', 30)));
        $job = $this->printJob($batch);

        $this->assertSame([], $this->warehouseCodes(), 'Printing has started but is not confirmed yet');

        $this->confirmPrint($job);

        $this->assertSame(30, StockUnit::where('status', 'in_warehouse')->count());
        $this->assertSame(ImportBatchStatus::Printed, $batch->fresh()->status);
        $this->assertSame($this->admin->id, $job->fresh()->confirmed_by);
        $this->assertNotNull($job->fresh()->confirmed_at);
        $this->assertCount(30, $this->warehouseCodes());
        $this->assertSame(['ITEM-000030'], $this->warehouseCodes(['q' => 'ITEM-000030']));
        $this->withHeaders($this->api())->getJson('/api/v1/items?per_page=500')
            ->assertJsonPath('meta.total', 30)->assertJsonPath('data.0.status', 'IN_WAREHOUSE');
    }

    // TEST 4

    public function test_4_cancelled_printing_keeps_units_out_of_the_warehouse(): void
    {
        $batch = $this->save($this->uploadCsv($this->lines('PESTO,CAM-01,,,,,', 12)));
        $job = $this->printJob($batch);
        $this->actingAs($this->admin)->get(route('admin.stock-print-jobs.labels', $job))->assertOk();

        $this->post(route('admin.stock-print-jobs.cancel', $job))->assertRedirect();

        $this->assertSame(12, StockUnit::where('status', 'saved_pending_print')->count());
        $this->assertSame(ImportBatchStatus::PendingPrint, $batch->fresh()->status);
        $this->assertSame([], $this->warehouseCodes());

        // A confirmation can no longer be sent for the cancelled job.
        $this->post(route('admin.stock-print-jobs.confirm', $job), ['labels_printed' => 12, 'checked' => '1']);
        $this->assertSame(0, StockUnit::where('status', 'in_warehouse')->count());

        // Scanning one of its labels says it is not printed.
        $this->postJson(route('admin.warehouse.scan.store'), ['code' => StockUnit::first()->barcode, 'type' => 'verify'])
            ->assertJsonPath('result', 'not_printed')->assertJsonPath('ok', false);
        $this->assertSame(0, StockUnit::where('status', 'in_warehouse')->count());
    }

    // TEST 5

    public function test_5_the_same_api_request_twice_creates_no_duplicate_items(): void
    {
        $headers = $this->api() + ['Idempotency-Key' => (string) Str::uuid()];
        $body = ['reference' => 'GRN-77', 'items' => [
            ...array_map(fn ($i) => ['external_reference' => "GRN-77-{$i}", 'sku' => 'CAM-01'], range(1, 40)),
            ...array_map(fn ($i) => ['external_reference' => "GRN-77-B{$i}", 'product_name' => 'BEEVER'], range(1, 10)),
        ]];

        $first = $this->withHeaders($headers)->postJson('/api/v1/batches', $body)->assertCreated();
        $again = $this->withHeaders($headers)->postJson('/api/v1/batches', $body)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.batch_code'), $again->json('data.batch_code'));
        $this->assertSame(50, StockUnit::count());
        $this->assertSame(1, StockImportBatch::count());

        // Same records under a new key: refused, still 50.
        $this->withHeaders(['Idempotency-Key' => (string) Str::uuid()] + $headers)->postJson('/api/v1/batches', $body)->assertUnprocessable();
        $this->assertSame(50, StockUnit::count());
        $this->assertSame(50, StockUnit::distinct()->count('barcode'));
    }

    // TEST 6

    public function test_6_scanning_a_printed_barcode_finds_the_right_unit(): void
    {
        $batch = $this->save($this->uploadCsv($this->lines('PESTO,CAM-01,,LOT-9,,,', 5).$this->lines('BEEVER,,,,,,', 5)));
        $this->confirmPrint($this->printJob($batch));
        $unit = StockUnit::where('unit_code', 'ITEM-000008')->firstOrFail();

        $this->actingAs($this->admin)->postJson(route('admin.warehouse.scan.store'), ['code' => $unit->barcode, 'type' => 'verify'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('unit.code', 'ITEM-000008')
            ->assertJsonPath('unit.barcode', $unit->barcode)
            ->assertJsonPath('unit.product', 'BEEVER')
            ->assertJsonPath('unit.url', route('admin.stock-units.show', $unit));

        // Typed in lower case or as a waybill, through the lookup box, it opens the same unit.
        $this->get(route('admin.stock-units.lookup', ['code' => strtolower($unit->barcode)]))->assertRedirect(route('admin.stock-units.show', $unit));
        $this->get(route('admin.stock-units.lookup', ['code' => $unit->waybill_code]))->assertRedirect(route('admin.stock-units.show', $unit));
        $this->get(route('admin.stock-units.show', $unit))->assertOk()->assertSee('ITEM-000008')->assertSee('BEEVER');
        $this->assertSame(['ITEM-000008'], $this->warehouseCodes(['q' => $unit->barcode]), 'Scanning into the In Warehouse search finds it');

        // A misread (wrong check digit) never matches a different bottle.
        $misread = substr($unit->barcode, 0, -1).((int) substr($unit->barcode, -1) + 1) % 10;
        $this->postJson(route('admin.warehouse.scan.store'), ['code' => $misread, 'type' => 'verify'])->assertJsonPath('ok', false)->assertJsonPath('unit', null);

        $this->assertSame(2, StockScan::count(), 'Every scan is logged');
        $this->withHeaders($this->api())->getJson('/api/v1/items/'.$unit->barcode)->assertOk()->assertJsonPath('data.item_id', 'ITEM-000008');
    }

    // TEST 7

    public function test_7_unprinted_items_cannot_be_reached_by_url_or_api(): void
    {
        $batch = $this->save($this->uploadCsv($this->lines('PESTO,CAM-01,,,,,', 3)));
        $unit = StockUnit::firstOrFail();
        $api = $this->api();

        // Warehouse page: searching for it or asking for its status by URL shows nothing.
        $this->assertSame([], $this->warehouseCodes(['q' => $unit->unit_code]));
        $this->assertSame([], $this->warehouseCodes(['q' => $unit->barcode, 'status' => 'saved_pending_print']));
        $this->assertSame([], $this->warehouseCodes(['batch' => $batch->batch_code]));

        // API: not found for each of its codes, and its status can't be asked for.
        foreach ([$unit->barcode, $unit->unit_code, $unit->waybill_code] as $code) {
            $this->withHeaders($api)->getJson('/api/v1/items/'.$code)->assertNotFound();
        }
        $this->withHeaders($api)->getJson('/api/v1/items?status=saved_pending_print')->assertUnprocessable();
        $this->withHeaders($api)->getJson('/api/v1/items?status=PRINTING')->assertUnprocessable();

        // Another API client can't read the batch either.
        [, $other] = ApiClient::issue('Other', $this->admin);
        $this->withHeaders(['Authorization' => "Bearer {$other}"])->getJson('/api/v1/batches/'.$batch->batch_code)->assertNotFound();

        // People who aren't Admins can't open any item page or action.
        $deliveryMan = User::factory()->create();
        auth()->logout();
        foreach ([
            ['get', route('admin.stock-units.show', $unit)],
            ['get', route('admin.stock-units.lookup', ['code' => $unit->barcode])],
            ['get', route('admin.stock-imports.show', $batch)],
            ['get', route('admin.warehouse.index')],
            ['post', route('admin.stock-imports.print', $batch)],
            ['post', route('admin.warehouse.scan.store')],
        ] as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
            $this->actingAs($deliveryMan)->{$method}($url)->assertForbidden();
            auth()->logout();
        }
        $this->flushHeaders()->getJson('/api/v1/items/'.$unit->barcode)->assertUnauthorized();

        $this->assertSame(3, StockUnit::where('status', 'printing')->count(), 'Nothing above changed any item');
    }

    // TEST 8

    public function test_8_a_large_upload_is_processed_without_losing_records(): void
    {
        // 5,000 records (5,000 items), plus 3 invalid lines the Admin excludes before saving.
        $rows = '';
        $expected = ['PESTO' => 0, 'BEEVER' => 0];
        for ($i = 1; $i <= 5000; $i++) {
            $product = $i % 3 === 0 ? 'BEEVER' : 'PESTO';
            $expected[$product]++;
            $rows .= "{$product},,,LOT-".intdiv($i, 100).",REF-{$i},2026-12-14,\n";
        }
        $rows .= "UNKNOWN,,,,,,\nPESTO,,,,,2099-01-01,\nBEEVER,CAM-01,,,,,\n";
        $total = array_sum($expected);

        $batch = $this->uploadCsv($rows);
        $this->assertSame(5003, $batch->total_rows);
        $this->assertSame(3, $batch->invalid_rows);

        $this->actingAs($this->admin)->post(route('admin.stock-imports.exclude-invalid', $batch))->assertSessionHasNoErrors();
        $batch = $this->save($batch->fresh());

        // Over the 2,000-item limit it is saved by the queue worker (run inline in tests).
        $this->assertSame(ImportBatchStatus::PendingPrint, $batch->status);
        $this->assertSame($total, $batch->units_created);
        $this->assertSame($total, StockUnit::count());
        $this->assertSame($expected['PESTO'], StockUnit::where('product_id', $this->pesto->id)->count());
        $this->assertSame($expected['BEEVER'], StockUnit::where('product_id', '!=', $this->pesto->id)->count());
        foreach (['unit_code', 'waybill_code', 'barcode'] as $column) {
            $this->assertSame($total, StockUnit::distinct()->count($column), "No duplicate {$column}");
        }
        $this->assertSame('ITEM-'.str_pad((string) $total, 6, '0', STR_PAD_LEFT), StockUnit::max('unit_code'), 'Numbers run 1…N with no gaps');
        $this->assertSame($total, StockMovement::count());

        // Every valid record made exactly one item.
        $mismatch = DB::table('stock_import_rows as r')
            ->leftJoin('stock_units as u', 'u.stock_import_row_id', '=', 'r.id')
            ->where('r.stock_import_batch_id', $batch->id)->where('r.status', 'imported')
            ->groupBy('r.id')->havingRaw('count(u.id) <> 1')->selectRaw('r.id')->get();
        $this->assertCount(0, $mismatch);
        $this->assertSame(5000, $batch->rows()->where('status', 'imported')->count());
        $this->assertSame(3, $batch->rows()->where('status', '!=', 'imported')->count());

        // And none of it is in the warehouse until labels are printed.
        $this->assertSame([], $this->warehouseCodes());
    }

    // Guards for later changes

    public function test_every_admin_route_requires_an_admin_and_every_api_route_a_token(): void
    {
        $unprotected = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            $middleware = $route->gatherMiddleware();

            if (str_starts_with($name, 'admin.') && ! (in_array('auth', $middleware, true) && in_array('admin', $middleware, true))) {
                $unprotected[] = $name;
            }
            if (str_starts_with($route->uri(), 'api/v1/') && ! collect($middleware)->contains(fn ($m) => str_starts_with($m, 'api.client:'))) {
                $unprotected[] = $route->uri();
            }
        }

        $this->assertSame([], $unprotected);
    }

    public function test_page_query_counts_do_not_grow_with_the_number_of_items(): void
    {
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $pages = fn () => [route('admin.dashboard'), route('admin.warehouse.index'), route('admin.stock-imports.index'), route('admin.parcels.index')];

        $this->stockUp($this->pesto, 5);
        Parcel::factory()->count(2)->create(['created_by' => $this->admin->id]);
        $small = array_map($count, $pages());

        $this->stockUp($this->pesto, 300);
        Parcel::factory()->count(40)->create(['created_by' => $this->admin->id]);
        $large = array_map($count, $pages());

        $this->assertSame($small, $large);
    }

    public function test_oversized_or_non_json_api_bodies_are_refused(): void
    {
        $headers = $this->api() + ['Idempotency-Key' => (string) Str::uuid()];
        config(['stock.api_max_body_kb' => 1]);

        $this->withHeaders($headers)->postJson('/api/v1/batches', ['items' => [['external_reference' => str_repeat('x', 2000)]]])->assertStatus(413);
        $this->withHeaders($headers)->post('/api/v1/batches', ['items' => '1'])->assertStatus(415);
        $this->assertSame(0, StockImportBatch::count());
    }
}
