<?php

namespace Tests\Feature;

use App\Enums\ImportRowStatus;
use App\Enums\StockUnitStatus;
use App\Models\Parcel;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\BarcodeService;
use App\Services\Stock\Import\StockImportService;
use App\Services\Stock\StockCodeGenerator;
use App\Services\Stock\StockUnitIssuer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\MakesItemRows;
use Tests\TestCase;

class StockUnitIssueTest extends TestCase
{
    use MakesItemRows, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 09:00:00');
        $this->admin = User::factory()->admin()->create();
        Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01', 'size' => '200 ml']);
        Product::factory()->create(['name' => 'BEEVER', 'sku' => null, 'size' => '100 ml']);
    }

    /** A validated manual batch. */
    private function batch(array $rows): StockImportBatch
    {
        return app(StockImportService::class)->createFromRows($rows, (string) Str::uuid(), $this->admin);
    }

    private function issueAll(StockImportBatch $batch): int
    {
        return app(StockUnitIssuer::class)->issue($batch, $batch->rows()->pluck('id'), $this->admin);
    }

    public function test_each_record_gets_its_own_item_id_waybill_id_and_barcode(): void
    {
        $batch = $this->batch([
            ...$this->itemRows('PESTO', 3, ['batch_number' => 'LOT-1', 'reference_number' => 'GRN-1', 'received_date' => '2026-12-10']),
            ...$this->itemRows('BEEVER', 2),
        ]);

        $this->assertSame(5, $this->issueAll($batch));

        $units = StockUnit::orderBy('id')->get();
        $this->assertSame(['ITEM-000001', 'ITEM-000002', 'ITEM-000003', 'ITEM-000004', 'ITEM-000005'], $units->pluck('unit_code')->all());
        $this->assertSame('ITM00000018', $units[0]->barcode);
        $this->assertSame('WAY-20261214-000005', $units[4]->waybill_code);
        $this->assertTrue($units->every(fn ($u) => StockCodeGenerator::isValidBarcode($u->barcode)));
        $this->assertCount(5, $units->pluck('barcode')->unique());
        $this->assertCount(5, $units->pluck('waybill_code')->unique());
        $this->assertSame($batch->rows()->orderBy('row_number')->pluck('id')->all(), $units->pluck('stock_import_row_id')->all(), 'One item per uploaded record');

        $pesto = $units[0];
        $this->assertSame(StockUnitStatus::SavedPendingPrint, $pesto->status);
        $this->assertSame(['PESTO', 'LOT-1', 'GRN-1', '2026-12-10'], [$pesto->product->name, $pesto->batch_number, $pesto->reference_number, $pesto->received_date->toDateString()]);
        $this->assertSame('BEEVER', $units[4]->product->name);

        $this->assertSame(5, StockMovement::whereNull('from_status')->where('to_status', 'saved_pending_print')->count());
        $this->assertSame($batch->id, StockMovement::first()->reference_id);
        $this->assertSame(5, $batch->fresh()->units_created);
        $this->assertTrue($batch->rows()->get()->every(fn ($r) => $r->status === ImportRowStatus::Imported));
    }

    public function test_unprinted_units_are_not_warehouse_visible(): void
    {
        $this->issueAll($this->batch([...$this->itemRows('PESTO', 4)]));

        $this->assertSame(4, StockUnit::count());
        $this->assertSame(0, StockUnit::warehouseVisible()->count());
    }

    public function test_a_row_is_never_issued_twice(): void
    {
        $batch = $this->batch([...$this->itemRows('PESTO', 3)]);

        $this->assertSame(3, $this->issueAll($batch));
        $this->assertSame(0, $this->issueAll($batch), 'Second call finds no valid rows');
        $this->assertSame(3, StockUnit::count());
    }

    public function test_only_valid_rows_of_this_batch_are_issued(): void
    {
        $a = $this->batch([
            ...$this->itemRows('PESTO', 2),
            ...$this->itemRows('Nope', 9),
        ]);
        $b = $this->batch([...$this->itemRows('BEEVER', 7)]);
        $a->rows()->where('row_number', '<=', 2)->update(['status' => ImportRowStatus::Excluded->value]);

        // Rows of batch B passed with batch A are ignored too.
        $created = app(StockUnitIssuer::class)->issue($a, [...$a->rows()->pluck('id'), ...$b->rows()->pluck('id')], $this->admin);

        $this->assertSame(0, $created);
        $this->assertSame(0, StockUnit::count());
    }

    public function test_failure_leaves_nothing_behind(): void
    {
        $batch = $this->batch([...$this->itemRows('PESTO', 3)]);
        // A unit already holds the barcode the 2nd new unit would get, under a different
        // ID scheme, so moving the counters forward can't help: the whole call must fail.
        StockUnit::insert(['unit_code' => 'LEGACY-1', 'waybill_code' => 'LEGACY-1', 'barcode' => StockCodeGenerator::barcodeFor(2),
            'product_id' => Product::first()->id, 'stock_import_batch_id' => $batch->id, 'received_date' => '2026-12-14',
            'status' => 'in_warehouse', 'created_at' => now(), 'updated_at' => now()]);

        try {
            $this->issueAll($batch);
            $this->fail('Expected a unique constraint violation');
        } catch (UniqueConstraintViolationException) {
        }

        StockUnit::where('unit_code', 'LEGACY-1')->delete();
        $this->assertSame(0, StockUnit::count());
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(ImportRowStatus::Valid, $batch->rows()->first()->status);
        $this->assertSame(0, $batch->fresh()->units_created);
    }

    public function test_counters_behind_the_data_are_moved_forward_instead_of_reusing_ids(): void
    {
        $this->issueAll($this->batch([...$this->itemRows('PESTO', 3)]));

        // Simulate restoring an old backup of the sequences table.
        DB::table('sequences')->where('name', 'stock_unit')->update(['value' => 1]);
        DB::table('sequences')->where('name', 'stock_waybill:20261214')->update(['value' => 0]);

        $this->assertSame(2, $this->issueAll($this->batch([...$this->itemRows('PESTO', 2)])));

        $this->assertSame(['ITEM-000004', 'ITEM-000005'], StockUnit::orderByDesc('id')->limit(2)->pluck('unit_code')->sort()->values()->all());
        $this->assertSame(5, StockUnit::distinct()->count('barcode'));
        $this->assertSame(5, StockUnit::distinct()->count('waybill_code'));
    }

    public function test_large_upload_is_issued_in_chunks(): void
    {
        $batch = $this->batch([...$this->itemRows('PESTO', 1201)]);

        $this->assertSame(1201, $this->issueAll($batch));
        $this->assertSame(1201, StockUnit::distinct()->count('barcode'));
        $this->assertSame(1201, StockMovement::count());
        $this->assertSame('ITEM-001201', StockUnit::max('unit_code'));
    }

    public function test_barcodes_render_as_code_128_svg(): void
    {
        $svg = app(BarcodeService::class)->svg(StockCodeGenerator::barcodeFor(1));

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertGreaterThan(20, substr_count($svg, '<rect'));
    }

    public function test_misread_barcodes_are_not_looked_up(): void
    {
        $this->issueAll($this->batch([...$this->itemRows('PESTO', 1)]));
        $unit = StockUnit::first();
        $bad = substr($unit->barcode, 0, -1).(((int) $unit->barcode[-1] + 1) % 10);

        $this->assertNull(StockUnit::findByCode($bad));
        $this->assertSame($unit->id, StockUnit::findByCode(strtolower($unit->barcode))?->id);
    }

    public function test_lookup_page_finds_units_parcels_and_explains_misreads(): void
    {
        $this->issueAll($this->batch([...$this->itemRows('PESTO', 1)]));
        $unit = StockUnit::first();
        $parcel = Parcel::factory()->create();
        $this->actingAs($this->admin);

        $this->get(route('admin.stock-units.lookup'))->assertOk()->assertSee('Scan or type');
        $this->get(route('admin.stock-units.lookup', ['code' => $unit->barcode]))->assertRedirect(route('admin.stock-units.show', $unit));
        $this->get(route('admin.stock-units.lookup', ['code' => " {$unit->waybill_code} "]))->assertRedirect(route('admin.stock-units.show', $unit));
        $this->get(route('admin.stock-units.lookup', ['code' => $parcel->tracking_number]))->assertRedirect(route('admin.parcels.show', $parcel));
        $this->get(route('admin.stock-units.lookup', ['code' => 'ITM00000019']))->assertOk()->assertSee("didn't read correctly");
        $this->get(route('admin.stock-units.lookup', ['code' => 'XYZ']))->assertOk()->assertSee('Nothing found for XYZ');

        $this->get(route('admin.stock-units.show', $unit))->assertOk()
            ->assertSee($unit->unit_code)->assertSee($unit->waybill_code)->assertSee($unit->barcode)
            ->assertSee('Pending Print')->assertSee('<svg', false)->assertDontSee('Supplier')->assertDontSee('Unit price')->assertDontSee('Mark damaged');
    }

    public function test_delivery_men_cannot_look_up_stock(): void
    {
        $this->issueAll($this->batch([...$this->itemRows('PESTO', 1)]));
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.stock-units.lookup', ['code' => 'ITM00000018']))->assertForbidden();
        $this->get(route('admin.stock-units.show', StockUnit::first()))->assertForbidden();
    }
}
