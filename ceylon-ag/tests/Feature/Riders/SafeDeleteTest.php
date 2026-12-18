<?php

namespace Tests\Feature\Riders;

use App\Enums\CollectionStatus;
use App\Enums\ImportBatchStatus;
use App\Enums\StockUnitStatus;
use App\Models\AuditLog;
use App\Models\CodCollection;
use App\Models\RiderAssignment;
use App\Models\StockImportBatch;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Finance\FinanceCalculator;
use App\Services\Stock\StockPrintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/**
 * Deletes never erase history: parcels are soft-deleted with who, when and why; parcels with
 * delivery or money history cannot be deleted; riders with history can only be deactivated.
 */
class SafeDeleteTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 09:00:00');
        $this->admin = User::factory()->admin()->create();
    }

    public function test_parcels_with_rider_history_need_a_reason_and_keep_their_assignment(): void
    {
        [$out, $returned] = $this->shipOrders(2, $this->admin)->all();
        $this->actingAs($this->rider())->post(route('delivery.parcels.return', $returned))->assertSessionHasNoErrors();
        $this->actingAs($this->admin);

        $this->delete(route('admin.stock-units.destroy', $out), ['confirm' => $out->unit_code])->assertSessionHasErrors('unit');
        $this->assertNotSoftDeleted($out);

        $this->delete(route('admin.stock-units.destroy', $out), ['confirm' => $out->unit_code, 'reason' => 'Customer cancelled'])->assertSessionHas('status');
        $this->assertSoftDeleted($out);
        $a = RiderAssignment::where('stock_unit_id', $out->id)->sole();
        $this->assertSame(['deleted', $this->admin->id], [$a->end_reason, $a->ended_by], 'The assignment is closed, not removed');
        $this->assertSame('Customer cancelled', AuditLog::where('action', 'item.deleted')->sole()->new_values['reason']);

        // Returned parcels can be deleted now too; the rider's list no longer shows deleted ones.
        $this->delete(route('admin.stock-units.destroy', $returned), ['confirm' => $returned->unit_code, 'reason' => 'Written off'])->assertSessionHas('status');
        $this->assertSoftDeleted($returned);
        $listed = $this->actingAs($this->rider())->get(route('delivery.parcels.index', ['status' => 'all']))->assertOk()->viewData('parcels');
        $this->assertSame([], collect($listed->items())->pluck('unit_code')->all(), 'Deleted parcels leave the rider list');
    }

    public function test_deleting_a_delivered_parcel_reverses_its_cod_collection(): void
    {
        [$delivered, $shipping] = $this->shipOrders([$this->orderRow(['cod_amount' => '1500']), $this->orderRow()], $this->admin)->all();
        $this->actingAs($this->rider())->post(route('delivery.parcels.deliver', $delivered), ['amount' => '1500', 'payment_method' => 'cash']);
        $calc = app(FinanceCalculator::class);
        $this->assertSame(150000, $calc->riderBalance($this->rider()->id));
        $this->actingAs($this->admin);
        $this->get(route('admin.delivered.index'))->assertOk()->assertSee('Delete '.$delivered->unit_code)->assertSee('Select all');

        // A reason is required; without one nothing changes.
        $this->delete(route('admin.stock-units.destroy', $delivered), ['confirm' => $delivered->unit_code])->assertSessionHasErrors('unit');
        $this->assertNotSoftDeleted($delivered);

        $this->delete(route('admin.stock-units.destroy', $delivered), ['confirm' => $delivered->unit_code, 'reason' => 'Customer refunded'])->assertSessionHas('status');
        $this->assertSoftDeleted($delivered);
        $c = CodCollection::sole();
        $this->assertSame(CollectionStatus::Voided, $c->status, 'The collection is kept, voided');
        $this->assertSame(0, $calc->riderBalance($this->rider()->id), 'The rider no longer owes it');
        $this->assertSame('0.00', $this->get(route('admin.finance.index', ['period' => 'all']))->viewData('actualIncome'));

        // Bulk: one record that cannot go means none go.
        $printing = $this->enterOrders(1, $this->admin, confirm: false)->units()->sole();
        $this->post(route('admin.stock-units.bulk-destroy'), ['units' => [$shipping->id, $printing->id], 'expected' => 2, 'reason' => 'Clean-up', 'confirm' => '1'])
            ->assertSessionHasErrors('unit');
        $this->assertNotSoftDeleted($shipping);
    }

    public function test_saved_batches_and_assign_parcels_can_be_deleted(): void
    {
        [$out] = $this->shipOrders(1, $this->admin)->all();
        $draftless = StockImportBatch::create(['batch_code' => 'BATCH-TEST-EMPTY', 'source' => 'manual', 'status' => ImportBatchStatus::Cancelled, 'created_by' => $this->admin->id]);
        $this->actingAs($this->admin);

        $this->get(route('admin.assignments.index'))->assertOk()->assertSee('Select all')->assertSee('data-bulk-item', false);
        $this->get(route('admin.stock-imports.index', ['from' => '2026-12-17', 'to' => '2026-12-17']))->assertOk()->assertSee('Deselect all');

        // A batch whose items riders handled needs a reason; then its items go and it is Cancelled.
        $batch = $out->batch;
        $this->post(route('admin.stock-imports.bulk-destroy'), ['batches' => [$batch->id], 'expected' => 1, 'confirm' => '1'])->assertSessionHasErrors('unit');
        $this->post(route('admin.stock-imports.bulk-destroy'), ['batches' => [$batch->id, $draftless->id], 'expected' => 2, 'reason' => 'Test orders', 'confirm' => '1'])->assertSessionHas('status');
        $this->assertSoftDeleted($out);
        $this->assertSame(ImportBatchStatus::Cancelled, $batch->fresh()->status);
        $this->assertNull(StockImportBatch::find($draftless->id), 'A batch that never made items is removed permanently');
        $this->assertSame(2, AuditLog::where('action', 'stock_import.deleted')->count());

        $this->actingAs($this->rider())->post(route('admin.stock-imports.bulk-destroy'), ['batches' => [$batch->id], 'expected' => 1, 'confirm' => '1'])->assertForbidden();
    }

    public function test_bulk_delete_is_all_or_nothing_and_checks_the_count(): void
    {
        $batch = $this->enterOrders(3, $this->admin);
        $ids = $batch->units()->pluck('id')->all();
        $this->actingAs($this->admin);

        $this->post(route('admin.stock-units.bulk-destroy'), ['units' => $ids, 'expected' => 2, 'confirm' => '1'])->assertSessionHasErrors('unit');
        $this->post(route('admin.stock-units.bulk-destroy'), ['units' => $ids, 'expected' => 3])->assertSessionHasErrors('confirm');
        $this->assertSame(3, StockUnit::count());

        $this->post(route('admin.stock-units.bulk-destroy'), ['units' => $ids, 'expected' => 3, 'confirm' => '1'])->assertSessionHas('status');
        $this->assertSame(0, StockUnit::count());
        $this->assertSame(3, StockUnit::onlyTrashed()->count());
        $this->assertSame(3, AuditLog::where('action', 'item.deleted')->count());

        $this->actingAs($this->rider())->post(route('admin.stock-units.bulk-destroy'), ['units' => $ids, 'expected' => 3, 'confirm' => '1'])->assertForbidden();
    }

    public function test_unprinted_bulk_order_entries_can_be_discarded(): void
    {
        $batch = $this->enterOrders(2, $this->admin, confirm: false);
        $job = $batch->printJobs()->sole();
        app(StockPrintService::class)->cancel($job, $this->admin); // back to Saved, pending print
        [$a, $b] = $batch->units()->get()->all();
        $this->assertSame(StockUnitStatus::SavedPendingPrint, $a->status);
        $this->actingAs($this->admin)->get(route('admin.stock-imports.show', $batch))->assertOk()->assertSee('Delete all unprinted');

        $this->delete(route('admin.stock-units.destroy', $a), ['confirm' => $a->unit_code])->assertSessionHas('status');
        $this->assertSame(ImportBatchStatus::PendingPrint, $batch->fresh()->status);
        $this->post(route('admin.stock-units.bulk-destroy'), ['units' => [$b->id], 'expected' => 1, 'confirm' => '1'])->assertSessionHas('status');
        $this->assertSame(ImportBatchStatus::Cancelled, $batch->fresh()->status, 'Nothing left to print');
    }

    public function test_riders_with_history_can_only_be_deactivated(): void
    {
        $this->shipOrders(1, $this->admin);
        $worked = $this->rider();
        $mistake = User::factory()->pending()->create(['name' => 'Typo Account']);
        $this->actingAs($this->admin);

        $this->get(route('admin.riders.show', $worked))->assertOk()->assertSee('deactivate instead of deleting');
        $this->delete(route('admin.riders.destroy', $worked), ['confirm' => $worked->email])->assertSessionHasErrors('riders');
        $this->assertNotNull($worked->fresh());

        $this->post(route('admin.riders.bulk-destroy'), ['riders' => [$mistake->id, $worked->id], 'confirm' => '1'])->assertSessionHasErrors('riders');
        $this->assertNotNull($mistake->fresh(), 'All or nothing');

        $this->delete(route('admin.riders.destroy', $mistake), ['confirm' => 'wrong'])->assertSessionHasErrors('confirm');
        $this->delete(route('admin.riders.destroy', $mistake), ['confirm' => $mistake->email])->assertRedirect(route('admin.riders.index'));
        $this->assertNull($mistake->fresh());
        $this->assertSame('Typo Account', AuditLog::where('action', 'rider.deleted')->sole()->old_values['name']);

        // Admin accounts are never deleted here, and riders cannot delete anyone.
        $this->delete(route('admin.riders.destroy', $this->admin), ['confirm' => $this->admin->email])->assertNotFound();
        $this->actingAs($worked)->delete(route('admin.riders.destroy', $worked), ['confirm' => $worked->email])->assertForbidden();
    }
}
