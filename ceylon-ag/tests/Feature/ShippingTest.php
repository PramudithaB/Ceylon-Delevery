<?php

namespace Tests\Feature;

use App\Enums\StockUnitStatus;
use App\Models\ApiClient;
use App\Models\AuditLog;
use App\Models\StockMovement;
use App\Models\StockScan;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** In Warehouse → (scan) → Shipping, and Admin delete from both lists. */
class ShippingTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 09:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    private function ship(string $code)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.warehouse.ship'), ['code' => $code, 'rider_id' => $this->rider()->id]);
    }

    private function listed(string $route, array $query = []): array
    {
        return $this->actingAs($this->admin)->get(route($route, $query))->assertOk()->viewData('units')->pluck('unit_code')->all();
    }

    public function test_scanning_a_label_moves_the_record_from_in_warehouse_to_shipping(): void
    {
        $this->enterOrders([$this->orderRow(['order_number' => 'S-1', 'customer_name' => 'Nimal Perera', 'city' => 'Kandy', 'cod_amount' => '2450']), $this->orderRow()], $this->admin);
        $unit = StockUnit::where('order_number', 'S-1')->sole();
        $ids = $unit->only(['id', 'unit_code', 'waybill_code', 'barcode']);
        $this->assertSame($this->admin->id, $unit->print_confirmed_by, 'Who confirmed the print is stored');
        $this->assertNotNull($unit->printed_at);

        $this->ship(strtolower($unit->barcode))->assertOk()
            ->assertJson(['ok' => true, 'result' => 'ok', 'unit' => [
                'item_id' => $unit->unit_code, 'waybill_id' => $unit->waybill_code, 'customer_name' => 'Nimal Perera',
                'city' => 'Kandy', 'cod_amount' => '2,450.00', 'status' => 'Shipping', 'order_number' => 'S-1',
            ]])->assertJsonPath('message', "{$unit->unit_code} moved to Shipping and assigned to Ravi Rider.");

        $unit->refresh();
        $this->assertSame(StockUnitStatus::Shipping, $unit->status);
        $this->assertSame($this->admin->id, $unit->shipped_by);
        $this->assertEquals(now(), $unit->shipped_at);
        $this->assertSame($ids, $unit->only(['id', 'unit_code', 'waybill_code', 'barcode']), 'Same record, same IDs');
        $this->assertSame(2, StockUnit::count(), 'Nothing created or deleted');
        $this->assertSame(1, StockMovement::where('stock_unit_id', $unit->id)->where('to_status', 'shipping')->where('from_status', 'in_warehouse')->count());

        // A fresh page load (refresh) shows the same thing: gone from In Warehouse, in Shipping.
        $this->assertNotContains($unit->unit_code, $this->listed('admin.warehouse.index'));
        $this->assertSame([$unit->unit_code], $this->listed('admin.shipping.index'));
        $this->get(route('admin.shipping.index'))->assertSee('Nimal Perera')->assertSee('16 Dec 2026, 14:30') // 09:00 UTC in Sri Lanka time->assertSee('Asha Admin')
            ->assertSeeInOrder(['Item ID', 'Waybill ID', 'Customer', 'Address', 'City', 'Phone', 'Order Description', 'COD', 'Barcode', 'Status', 'Moved to Shipping']);
    }

    public function test_item_id_waybill_and_order_number_scan_too(): void
    {
        $this->enterOrders(3, $this->admin);
        [$a, $b, $c] = StockUnit::orderBy('id')->get()->all();

        $this->ship($a->unit_code)->assertJsonPath('ok', true);
        $this->ship($b->waybill_code)->assertJsonPath('ok', true);
        $this->ship($c->order_number)->assertJsonPath('ok', true);
        $this->assertSame(3, StockUnit::where('status', 'shipping')->count());
    }

    public function test_a_second_scan_of_the_same_label_changes_nothing(): void
    {
        $this->enterOrders(1, $this->admin);
        $unit = StockUnit::sole();

        $this->ship($unit->barcode)->assertJsonPath('ok', true);
        $this->travel(5)->minutes();
        $this->ship($unit->barcode)->assertOk()->assertJson(['ok' => false, 'result' => 'duplicate'])
            ->assertJsonPath('message', "{$unit->unit_code} is already in Shipping with Ravi Rider (scanned 16 Dec 2026, 14:30). Nothing changed.");

        $this->assertEquals('2026-12-16 09:00:00', $unit->fresh()->shipped_at->toDateTimeString(), 'First scan time is kept');
        $this->assertSame(1, StockMovement::where('to_status', 'shipping')->count());
        $this->assertSame(2, StockScan::where('scan_type', 'ship')->count(), 'Both scans are logged');
    }

    public function test_unknown_misread_and_not_in_warehouse_codes_are_refused(): void
    {
        $pending = $this->enterOrders(1, $this->admin, confirm: false)->units()->first();

        $this->ship('NOPE-404')->assertJson(['ok' => false, 'result' => 'not_found', 'unit' => null])
            ->assertJsonPath('message', 'No record has the barcode or ID NOPE-404.');
        $this->ship('ITM00000019')->assertJson(['ok' => false, 'result' => 'not_found'])->assertJsonFragment(['message' => "ITM00000019 didn't scan correctly (its check digit doesn't match). Scan it again."]);
        $this->ship('')->assertJson(['ok' => false, 'result' => 'not_found', 'message' => 'Nothing was scanned.']);
        $this->ship($pending->barcode)->assertJson(['ok' => false, 'result' => 'not_printed']);

        $this->assertSame(StockUnitStatus::Printing, $pending->fresh()->status);
        $this->assertNull($pending->fresh()->shipped_at);
        $this->assertSame(4, StockScan::where('scan_type', 'ship')->where('result', '!=', 'ok')->count());
    }

    public function test_the_shipping_page_searches_and_filters(): void
    {
        $this->enterOrders([
            $this->orderRow(['customer_name' => 'Kamal Silva', 'city' => 'Kandy']),
            $this->orderRow(['customer_name' => 'Sunil Fernando', 'city' => 'Galle']),
            $this->orderRow(['customer_name' => 'Ruwan Jayasuriya', 'city' => 'Galle']),
        ], $this->admin);
        [$a, $b, $c] = StockUnit::orderBy('id')->get()->all();
        $this->ship($a->barcode);
        $this->travel(1)->day();
        $this->ship($b->barcode);
        $this->ship($c->barcode);

        $this->assertSame([$c->unit_code, $b->unit_code, $a->unit_code], $this->listed('admin.shipping.index'), 'Newest first');
        $this->assertSame([$a->unit_code], $this->listed('admin.shipping.index', ['q' => $a->barcode]));
        $this->assertSame([$b->unit_code], $this->listed('admin.shipping.index', ['q' => $b->waybill_code]));
        $this->assertSame([$c->unit_code], $this->listed('admin.shipping.index', ['q' => 'ruwan']));
        $this->assertSame([$c->unit_code, $b->unit_code], $this->listed('admin.shipping.index', ['city' => 'Galle']));
        $this->assertSame([$a->unit_code], $this->listed('admin.shipping.index', ['from' => '2026-12-16', 'to' => '2026-12-16']));
        $this->assertSame(['Galle', 'Kandy'], $this->get(route('admin.shipping.index'))->viewData('cities'));
        $this->assertSame([], $this->listed('admin.shipping.index', ['q' => 'nobody']));
        $this->get(route('admin.shipping.index', ['q' => 'nobody']))->assertSee('No Shipping records match.');
    }

    public function test_an_admin_can_delete_a_record_after_confirming(): void
    {
        $this->enterOrders([$this->orderRow(['order_number' => 'D-1']), $this->orderRow(['order_number' => 'D-2'])], $this->admin);
        [$warehouse, $shipping] = StockUnit::orderBy('id')->get()->all();
        $this->ship($shipping->barcode);

        // Without the confirmation nothing happens.
        $this->actingAs($this->admin)->delete(route('admin.stock-units.destroy', $warehouse))->assertSessionHasErrors('confirm');
        $this->assertNotSoftDeleted($warehouse);

        $this->delete(route('admin.stock-units.destroy', $warehouse), ['confirm' => $warehouse->unit_code, 'reason' => 'Entered twice'])
            ->assertRedirect()->assertSessionHas('status');
        // A Shipping record is with a rider, so it needs a reason.
        $this->delete(route('admin.stock-units.destroy', $shipping), ['confirm' => $shipping->unit_code])->assertSessionHasErrors('unit');
        $this->delete(route('admin.stock-units.destroy', $shipping), ['confirm' => $shipping->unit_code, 'reason' => 'Order cancelled'])->assertRedirect();

        $this->assertSoftDeleted($warehouse);
        $this->assertSame([], $this->listed('admin.warehouse.index'));
        $this->assertSame([], $this->listed('admin.shipping.index'));

        $gone = StockUnit::withTrashed()->find($shipping->id);
        $this->assertSame(StockUnitStatus::Shipping, $gone->status, 'A deleted Shipping record never goes back to In Warehouse');
        $this->assertSame($this->admin->id, $gone->deleted_by);
        $this->assertSame('D-2', $gone->deleted_order_number);
        $this->assertSame(2, StockMovement::whereIn('stock_unit_id', [$warehouse->id, $shipping->id])->where('to_status', 'in_warehouse')->count(), 'History is kept');

        $log = AuditLog::where('action', 'item.deleted')->where('auditable_id', $warehouse->id)->sole();
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame('D-1', $log->old_values['order_number']);
        $this->assertSame('in_warehouse', $log->old_values['status']);
        $this->assertSame('Entered twice', $log->new_values['reason']);
        $this->assertNotNull($log->created_at);

        // A deleted record can't be scanned into Shipping, and its order number can be entered again.
        $this->ship($warehouse->barcode)->assertJson(['ok' => false, 'result' => 'invalid_status']);
        $this->enterOrders([$this->orderRow(['order_number' => 'D-1'])], $this->admin);
        $this->assertSame(1, StockUnit::where('order_number', 'D-1')->count());
    }

    public function test_records_being_printed_cannot_be_deleted(): void
    {
        $pending = $this->enterOrders(1, $this->admin, confirm: false)->units()->first();

        $this->actingAs($this->admin)->delete(route('admin.stock-units.destroy', $pending), ['confirm' => $pending->unit_code])->assertSessionHasErrors('unit');
        $this->assertNotSoftDeleted($pending);
    }

    public function test_only_admins_can_scan_view_shipping_or_delete(): void
    {
        $this->enterOrders(1, $this->admin);
        $unit = StockUnit::sole();
        $dm = User::factory()->create();

        $this->actingAs($dm);
        $this->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode])->assertForbidden();
        $this->get(route('admin.shipping.index'))->assertForbidden();
        $this->get(route('admin.warehouse.index'))->assertForbidden();
        $this->delete(route('admin.stock-units.destroy', $unit), ['confirm' => $unit->unit_code])->assertForbidden();

        $this->assertSame(StockUnitStatus::InWarehouse, $unit->fresh()->status);
        $this->assertNotSoftDeleted($unit);
        $this->assertSame(0, StockScan::count());
        $this->assertSame(0, AuditLog::where('action', 'item.deleted')->count());

        auth()->logout();
        $this->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode])->assertUnauthorized();
        $this->delete(route('admin.stock-units.destroy', $unit))->assertRedirect(route('login'));
    }

    public function test_the_api_shows_shipping_records_with_their_time(): void
    {
        $this->enterOrders(1, $this->admin);
        $unit = StockUnit::sole();
        $this->ship($unit->barcode);
        [, $token] = ApiClient::issue('ERP', $this->admin);

        $this->withHeaders(['Authorization' => "Bearer {$token}"])->getJson('/api/v1/items/'.$unit->barcode)->assertOk()
            ->assertJsonPath('data.status', 'SHIPPING')->assertJsonPath('data.shipped_at', now()->toIso8601String());
    }
}
