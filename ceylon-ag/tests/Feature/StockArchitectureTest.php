<?php

namespace Tests\Feature;

use App\Enums\ApiSyncStatus;
use App\Enums\ImportBatchStatus;
use App\Enums\ImportSource;
use App\Enums\StockUnitStatus;
use App\Exceptions\InvalidStockTransition;
use App\Models\ApiClient;
use App\Models\ApiStockSync;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\SequenceGenerator;
use App\Services\Stock\StockCodeGenerator;
use App\Services\Stock\StockLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use LogicException;
use Tests\TestCase;

class StockArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $pesto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 09:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->pesto = Product::factory()->create(['name' => 'PESTO', 'sku' => 'CAM-01']);
    }

    // Identifiers (TEST 1 foundation)

    public function test_100_units_get_100_unique_ids_waybills_and_barcodes(): void
    {
        $codes = app(StockCodeGenerator::class)->unitIdentifiers(100);

        $this->assertCount(100, $codes);
        foreach (['unit_code', 'waybill_code', 'barcode'] as $key) {
            $this->assertCount(100, array_unique(array_column($codes, $key)), "{$key} values must be unique");
        }

        $this->assertSame('ITEM-000001', $codes[0]['unit_code']);
        $this->assertSame('ITEM-000100', $codes[99]['unit_code']);
        $this->assertSame('WAY-20261214-000001', $codes[0]['waybill_code']);
        $this->assertSame('WAY-20261214-000100', $codes[99]['waybill_code']);
        $this->assertMatchesRegularExpression('/^ITM\d{8}$/', $codes[0]['barcode']);
    }

    public function test_numbering_continues_and_waybills_restart_daily(): void
    {
        $gen = app(StockCodeGenerator::class);
        $gen->unitIdentifiers(3);
        $next = $gen->unitIdentifiers(2);
        $this->assertSame('ITEM-000004', $next[0]['unit_code']);

        $this->travelTo('2026-12-15 09:00:00');
        $tomorrow = $gen->unitIdentifiers(1);
        $this->assertSame('ITEM-000006', $tomorrow[0]['unit_code'], 'Unit numbers never reset');
        $this->assertSame('WAY-20261215-000001', $tomorrow[0]['waybill_code']);
    }

    public function test_batch_and_print_job_codes(): void
    {
        $gen = app(StockCodeGenerator::class);

        $this->assertSame('BATCH-20261214-0001', $gen->batchCode());
        $this->assertSame('BATCH-20261214-0002', $gen->batchCode());
        $this->assertSame('PRINT-20261214-0001', $gen->printJobCode());
    }

    public function test_reserved_ranges_never_overlap(): void
    {
        $seq = app(SequenceGenerator::class);

        $this->assertSame(1, $seq->reserve('test', 50));
        $this->assertSame(51, $seq->reserve('test', 50));
        $this->assertSame(101, $seq->next('test'));
    }

    public function test_barcode_check_digit_catches_misreads(): void
    {
        $barcode = StockCodeGenerator::barcodeFor(1);

        $this->assertTrue(StockCodeGenerator::isValidBarcode($barcode));
        $this->assertTrue(StockCodeGenerator::isValidBarcode(strtolower($barcode)));

        // Change one digit or swap two neighbours: both are rejected.
        $wrongDigit = substr($barcode, 0, -2).(((int) $barcode[-2] + 1) % 10).$barcode[-1];
        $this->assertFalse(StockCodeGenerator::isValidBarcode($wrongDigit));
        $this->assertSame('ITM00000018', $barcode);
        $this->assertFalse(StockCodeGenerator::isValidBarcode('ITM00000108'), 'Swapped neighbouring digits');
        $this->assertFalse(StockCodeGenerator::isValidBarcode('CAG2612140001'));
    }

    public function test_database_rejects_a_reused_barcode(): void
    {
        [$unit] = $this->makeUnits(1);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->makeUnits(1, ['barcode' => $unit->barcode]);
    }

    // Status lifecycle and history

    public function test_full_lifecycle_is_recorded_in_movements(): void
    {
        [$unit] = $this->makeUnits(1);
        $ledger = app(StockLedger::class);

        foreach ([StockUnitStatus::Printing, StockUnitStatus::PrintedConfirmed, StockUnitStatus::InWarehouse,
            StockUnitStatus::Allocated, StockUnitStatus::Dispatched, StockUnitStatus::ReturnedToWarehouse] as $status) {
            $ledger->transition([$unit->id], $status, $this->admin);
        }

        $this->assertSame(StockUnitStatus::ReturnedToWarehouse, $unit->fresh()->status);
        $this->assertSame(
            [null, 'saved_pending_print', 'printing', 'printed_confirmed', 'in_warehouse', 'allocated', 'dispatched'],
            $unit->movements->map(fn ($m) => $m->from_status?->value)->all()
        );
        $this->assertSame($this->admin->id, $unit->movements->last()->user_id);
    }

    public function test_printing_cannot_be_skipped(): void
    {
        [$unit] = $this->makeUnits(1);

        $this->expectException(InvalidStockTransition::class);
        app(StockLedger::class)->transition([$unit->id], StockUnitStatus::InWarehouse, $this->admin);
    }

    public function test_a_cancelled_print_returns_units_to_pending(): void
    {
        $units = $this->makeUnits(3);
        $ids = $units->pluck('id')->all();
        $ledger = app(StockLedger::class);

        $ledger->transition($ids, StockUnitStatus::Printing, $this->admin);
        $ledger->transition($ids, StockUnitStatus::SavedPendingPrint, $this->admin, ['notes' => 'Print cancelled']);

        $this->assertSame(0, StockUnit::warehouseVisible()->count());
        $this->assertSame(3, StockUnit::where('status', 'saved_pending_print')->count());
    }

    public function test_bulk_transition_is_all_or_nothing(): void
    {
        $units = $this->makeUnits(5);
        $ledger = app(StockLedger::class);
        $ledger->transition([$units[0]->id], StockUnitStatus::Printing, $this->admin);
        $movementsBefore = StockMovement::count();

        try {
            // Unit 0 is already Printing, so it can't move to Printing again.
            $ledger->transition($units->pluck('id')->all(), StockUnitStatus::Printing, $this->admin);
            $this->fail('Expected InvalidStockTransition');
        } catch (InvalidStockTransition $e) {
            $this->assertStringContainsString($units[0]->unit_code, $e->getMessage());
        }

        $this->assertSame(4, StockUnit::where('status', 'saved_pending_print')->count());
        $this->assertSame($movementsBefore, StockMovement::count());
    }

    public function test_large_bulk_transition_moves_every_unit(): void
    {
        $units = $this->makeUnits(1200);

        $moved = app(StockLedger::class)->transition($units->pluck('id'), StockUnitStatus::Printing, $this->admin);

        $this->assertSame(1200, $moved);
        $this->assertSame(1200, StockUnit::where('status', 'printing')->count());
        $this->assertSame(2400, StockMovement::count());
    }

    // Warehouse visibility (TEST 2 foundation)

    public function test_unprinted_units_are_never_warehouse_visible(): void
    {
        $units = $this->makeUnits(4);
        $ledger = app(StockLedger::class);
        $ledger->transition([$units[1]->id, $units[2]->id, $units[3]->id], StockUnitStatus::Printing, $this->admin);
        $ledger->transition([$units[2]->id, $units[3]->id], StockUnitStatus::PrintFailed, $this->admin);
        $ledger->transition([$units[3]->id], StockUnitStatus::Printing, $this->admin);
        $ledger->transition([$units[3]->id], StockUnitStatus::PrintedConfirmed, $this->admin);

        $this->assertSame(0, StockUnit::warehouseVisible()->count(), 'Pending, printing, failed and confirmed-but-not-received are hidden');

        $ledger->transition([$units[3]->id], StockUnitStatus::InWarehouse, $this->admin);
        $this->assertSame([$units[3]->id], StockUnit::warehouseVisible()->pluck('id')->all());
        $this->assertSame([$units[3]->id], StockUnit::available()->pluck('id')->all());
    }

    public function test_status_cannot_be_mass_assigned(): void
    {
        [$unit] = $this->makeUnits(1);
        $unit->update(['status' => 'in_warehouse']);

        $this->assertSame(StockUnitStatus::SavedPendingPrint, $unit->fresh()->status);
    }

    public function test_movements_cannot_be_edited_or_deleted(): void
    {
        [$unit] = $this->makeUnits(1);
        $movement = $unit->movements()->first();

        try {
            $movement->update(['notes' => 'x']);
            $this->fail('Expected LogicException');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $movement->delete();
    }

    public function test_units_can_be_found_by_barcode_unit_id_or_waybill(): void
    {
        [$unit] = $this->makeUnits(1);

        foreach ([$unit->barcode, strtolower($unit->unit_code), " {$unit->waybill_code} "] as $code) {
            $this->assertSame($unit->id, StockUnit::findByCode($code)?->id);
        }
        $this->assertNull(StockUnit::findByCode('ITM99999999'));
    }

    // API clients, access

    public function test_api_tokens_are_stored_hashed_and_checked(): void
    {
        [$client, $token] = ApiClient::issue('Shop system', $this->admin);

        $this->assertStringStartsWith('cag_', $token);
        $this->assertNotSame($token, $client->fresh()->token_hash);
        $this->assertSame(hash('sha256', $token), $client->fresh()->token_hash);
        $this->assertSame($client->id, ApiClient::findByToken($token)?->id);
        $this->assertNull(ApiClient::findByToken($token.'x'));
        $tampered = substr($token, 0, -1).($token[-1] === 'Z' ? 'Y' : 'Z');
        $this->assertNull(ApiClient::findByToken($tampered));
        $this->assertNull(ApiClient::findByToken(null));
        $this->assertTrue($client->allows('items:write'));

        $client->forceFill(['is_active' => false])->save();
        $this->assertFalse($client->fresh()->allows('items:write'));
        $this->assertArrayNotHasKey('token_hash', $client->toArray());
    }

    public function test_the_same_api_request_is_stored_once_per_client(): void
    {
        [$client] = ApiClient::issue('Shop system', $this->admin);
        $row = ['api_client_id' => $client->id, 'idempotency_key' => 'req-1', 'status' => ApiSyncStatus::Received];
        ApiStockSync::create($row);

        $this->expectException(UniqueConstraintViolationException::class);
        ApiStockSync::create($row);
    }

    public function test_stock_records_are_admin_only(): void
    {
        $dm = User::factory()->create();
        [$unit] = $this->makeUnits(1);

        foreach ([StockUnit::class, StockImportBatch::class, ApiClient::class, StockMovement::class] as $model) {
            $this->assertFalse($dm->can('viewAny', $model), $model);
            $this->assertTrue($this->admin->can('viewAny', $model), $model);
        }
        $this->assertFalse($dm->can('view', $unit));
        $this->assertFalse($this->admin->can('delete', $unit->movements()->first()));
    }

    // Helpers

    /** @return Collection<int, StockUnit> */
    private function makeUnits(int $count, array $overrides = [])
    {
        $batch = StockImportBatch::create([
            'batch_code' => app(StockCodeGenerator::class)->batchCode(),
            'source' => ImportSource::Manual,
            'status' => ImportBatchStatus::PendingPrint,
            'created_by' => $this->admin->id,
        ]);

        $rows = [];
        foreach (app(StockCodeGenerator::class)->unitIdentifiers($count) as $codes) {
            $rows[] = [...$codes, 'product_id' => $this->pesto->id, 'stock_import_batch_id' => $batch->id,
                'received_date' => '2026-12-14', 'status' => 'saved_pending_print',
                'created_at' => now(), 'updated_at' => now(), ...$overrides];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            StockUnit::insert($chunk);
        }

        $units = StockUnit::where('stock_import_batch_id', $batch->id)->orderBy('id')->get();
        app(StockLedger::class)->recordCreated($units->pluck('id')->all(), $this->admin);

        return $units;
    }
}
