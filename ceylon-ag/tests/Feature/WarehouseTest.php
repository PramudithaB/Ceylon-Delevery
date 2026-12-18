<?php

namespace Tests\Feature;

use App\Enums\StockUnitStatus;
use App\Models\Parcel;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockScan;
use App\Models\User;
use App\Services\Stock\Import\StockImportService;
use App\Services\Stock\StockBatchSaver;
use App\Services\Stock\StockPrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Concerns\MakesItemRows;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    use MakesItemRows, MakesOrders, RefreshDatabase;

    private User $admin;

    private Product $pesto;

    private Product $beever;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 09:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->pesto = Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01', 'price' => '1890.00']);
        $this->beever = Product::factory()->create(['name' => 'BEEVER', 'sku' => null, 'price' => '950.00']);
    }

    /** Upload → save → (optionally) print and confirm, through the real services. */
    private function receive(int $qty, bool $print = true, string $product = 'PESTO'): StockImportBatch
    {
        $batch = app(StockImportService::class)->createFromRows(
            [...$this->itemRows($product, $qty, ['batch_number' => 'LOT-7', 'reference_number' => 'GRN-'.Str::random(5)])],
            (string) Str::uuid(), $this->admin
        );
        app(StockBatchSaver::class)->save($batch, $this->admin);

        if ($print) {
            $job = app(StockPrintService::class)->open($batch->fresh(), $this->admin, '4x6');
            app(StockPrintService::class)->confirm($job, $this->admin, $job->units_count);
        }

        return $batch->fresh();
    }

    // In Warehouse lists order records whose label printing an Admin confirmed

    public function test_warehouse_lists_only_orders_whose_printing_was_confirmed(): void
    {
        $this->enterOrders([$this->orderRow(['order_number' => 'A-1', 'customer_name' => 'Nimal Perera', 'city' => 'Kandy', 'cod_amount' => '2450.5', 'description' => 'Pesto x 2'])], $this->admin);
        $this->enterOrders(2, $this->admin);
        $pendingUnit = $this->enterOrders([$this->orderRow(['order_number' => 'P-1'])], $this->admin, confirm: false)->units()->first();
        $this->receive(1); // an item record (not an order): never listed here

        $page = $this->actingAs($this->admin)->get(route('admin.warehouse.index'))->assertOk();
        $page->assertSeeInOrder(['Item ID', 'Waybill ID', 'Customer', 'Address', 'City', 'Phone', 'Order Description', 'COD', 'Barcode', 'Status'])
            ->assertSee('ITEM-000001')->assertSee('WAY-20261214-000001')->assertSee('Nimal Perera')->assertSee('Kandy')->assertSee('2,450.50')
            ->assertSee('Pesto x 2')->assertSee('In Warehouse')->assertSee('Scan to Shipping')
            ->assertDontSee($pendingUnit->unit_code)->assertDontSee('ITEM-000005');
        $this->assertSame(3, $page->viewData('units')->total());

        // Searching an unprinted record says why it is not here, without listing it.
        $this->get(route('admin.warehouse.index', ['q' => $pendingUnit->barcode]))->assertOk()
            ->assertSee('Items appear here only after their label printing is confirmed')
            ->assertDontSee(route('admin.stock-units.show', $pendingUnit), false);
        $this->assertSame(0, $this->get(route('admin.warehouse.index', ['q' => $pendingUnit->barcode]))->viewData('units')->total());
    }

    public function test_scan_search_and_filters(): void
    {
        $this->enterOrders([$this->orderRow(['city' => 'Kandy', 'customer_name' => 'Kamal Silva', 'phone' => '0712223334']), $this->orderRow()], $this->admin);
        $this->enterOrders(3, $this->admin);
        $this->actingAs($this->admin);
        $list = fn (array $q) => $this->get(route('admin.warehouse.index', $q))->assertOk()->viewData('units')->total();

        $this->assertSame(1, $list(['q' => 'itm00000018']));
        $this->assertSame(1, $list(['q' => 'ITEM-000002']));
        $this->assertSame(1, $list(['q' => 'WAY-20261214-000003']));
        $this->assertSame(1, $list(['q' => 'kamal']));
        $this->assertSame(1, $list(['q' => '0712223334']));
        $this->assertSame(1, $list(['city' => 'Kandy']));
        $this->assertSame(['Kandy', 'Nugegoda'], $this->get(route('admin.warehouse.index'))->viewData('cities'));
        $this->assertSame(3, $list(['batch' => StockImportBatch::latest('id')->value('batch_code')]));
        $this->assertSame(0, $list(['from' => '2026-12-15']));
        $this->assertSame(5, $list(['from' => '2026-12-14', 'to' => '2026-12-14']));
        $this->get(route('admin.warehouse.index', ['q' => 'ITM00000019']))->assertSee("didn't scan correctly");
    }

    public function test_warehouse_page_has_no_stock_levels_values_or_suppliers(): void
    {
        $this->receive(2);

        $this->actingAs($this->admin)->get(route('admin.warehouse.index'))->assertOk()
            ->assertDontSee('Low stock')->assertDontSee('Out of stock')->assertDontSee('Available')
            ->assertDontSee('Value')->assertDontSee('Unit price')->assertDontSee('Supplier')->assertDontSee('Export CSV');
        $this->assertFalse(Route::has('admin.warehouse.export'));
        $this->assertFalse(Route::has('admin.stock-units.damage'));
    }

    // Scanning

    private function scan(string $code, string $type = 'verify')
    {
        return $this->actingAs($this->admin)->postJson(route('admin.warehouse.scan.store'), ['code' => $code, 'type' => $type]);
    }

    public function test_check_scan_confirms_warehouse_items_and_flags_problems(): void
    {
        $this->receive(1);
        $pending = $this->receive(1, print: false)->units()->first();
        $parcel = Parcel::factory()->create();

        $this->scan('itm00000018')->assertOk()->assertJson(['ok' => true, 'result' => 'ok', 'unit' => ['code' => 'ITEM-000001', 'status' => 'In Warehouse']]);
        $this->scan($pending->barcode)->assertJson(['ok' => false, 'result' => 'not_printed']);
        $this->scan('ITM00000019')->assertJson(['result' => 'not_found'])->assertJsonFragment(['message' => "ITM00000019 didn't read correctly (check digit). Scan it again."]);
        $this->scan($parcel->tracking_number)->assertJson(['result' => 'not_found'])->assertJsonPath('message', "{$parcel->tracking_number} is a parcel label, not a bottle.");

        $this->assertSame(4, StockScan::count(), 'Every scan is logged, including failures');
        $this->assertSame(1, StockScan::where('result', 'ok')->count());
        $this->assertSame(StockUnitStatus::SavedPendingPrint, StockScan::where('result', 'not_printed')->first()->status_at_scan);
        $this->assertSame(StockUnitStatus::SavedPendingPrint, $pending->fresh()->status, 'Checking changes nothing');
    }

    public function test_scans_cannot_be_edited(): void
    {
        $this->receive(1);
        $this->scan('ITM00000018');

        $this->expectException(\LogicException::class);
        StockScan::first()->update(['result' => 'not_found']);
    }

    public function test_scan_page_renders_and_validates_input(): void
    {
        $this->actingAs($this->admin)->get(route('admin.warehouse.scan'))->assertOk()->assertSee('Scan items')->assertDontSee('Receive');
        $this->postJson(route('admin.warehouse.scan.store'), ['code' => '', 'type' => 'verify'])->assertUnprocessable();
        $this->postJson(route('admin.warehouse.scan.store'), ['code' => 'ITM1', 'type' => 'dispatch'])->assertUnprocessable();
        $this->postJson(route('admin.warehouse.scan.store'), ['code' => 'ITM1', 'type' => 'receive'])->assertUnprocessable();
    }

    public function test_empty_warehouse_explains_what_to_do(): void
    {
        $this->actingAs($this->admin)->get(route('admin.warehouse.index'))->assertOk()->assertSee('Nothing is In Warehouse');
    }

    public function test_only_admins_can_use_the_warehouse(): void
    {
        $this->receive(1);
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.warehouse.index'))->assertForbidden();
        $this->get(route('admin.warehouse.scan'))->assertForbidden();
        $this->postJson(route('admin.warehouse.scan.store'), ['code' => 'ITM00000018', 'type' => 'verify'])->assertForbidden();
        $this->assertSame(0, StockScan::count());
    }
}
