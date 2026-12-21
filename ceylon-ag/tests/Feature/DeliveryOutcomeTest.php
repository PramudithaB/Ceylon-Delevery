<?php

namespace Tests\Feature;

use App\Enums\StockUnitStatus;
use App\Models\AuditLog;
use App\Models\StockMovement;
use App\Models\StockScan;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Shipping → Returned / Rescheduled (scan) / Delivered (select and confirm), and the dashboard totals. */
class DeliveryOutcomeTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 10:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    /** Orders with these COD amounts, printed, confirmed and scanned into Shipping. */
    private function shipping(array $cods): array
    {
        $this->enterOrders(array_map(fn ($cod) => $this->orderRow(['cod_amount' => $cod]), $cods), $this->admin);
        $units = StockUnit::where('status', 'in_warehouse')->orderBy('id')->get();
        foreach ($units as $unit) {
            $this->actingAs($this->admin)->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $this->rider()->id])->assertJsonPath('ok', true);
        }

        return $units->map->fresh()->all();
    }

    private function scan(string $code, ?string $mode)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.shipping.scan'), array_filter(['code' => $code, 'mode' => $mode]));
    }

    private function deliver(array $units, ?int $expected = null)
    {
        $ids = array_map(fn ($u) => $u->id, $units);

        return $this->actingAs($this->admin)->post(route('admin.shipping.deliver'), ['units' => $ids, 'expected' => $expected ?? count($ids)]);
    }

    private function listed(string $route, array $query = []): array
    {
        return $this->actingAs($this->admin)->get(route($route, $query))->assertOk()->viewData('units')->pluck('unit_code')->all();
    }

    public function test_the_complete_workflow_from_shipping_to_each_outcome(): void
    {
        [$ret, $res, $d1, $d2, $stay] = $this->shipping(['1000', '2000', '1250.50', '749.50', '5000']);
        $this->assertCount(5, $this->listed('admin.shipping.index'));

        // Returned mode
        $this->scan($ret->barcode, 'returned')->assertOk()->assertJson(['ok' => true, 'unit' => ['item_id' => $ret->unit_code, 'status' => 'Returned']])
            ->assertJsonPath('message', "{$ret->unit_code} marked Returned.");
        // Rescheduled mode (by Waybill ID this time)
        $this->scan($res->waybill_code, 'rescheduled')->assertJson(['ok' => true, 'unit' => ['status' => 'Rescheduled']]);

        $this->assertNotContains($ret->unit_code, $this->listed('admin.shipping.index'));
        $this->assertNotContains($res->unit_code, $this->listed('admin.shipping.index'));
        $this->assertSame([$ret->unit_code], $this->listed('admin.returned.index'));
        $this->assertSame([$res->unit_code], $this->listed('admin.rescheduled.index'));

        // Delivered: only the two selected
        $this->deliver([$d1, $d2])->assertRedirect()->assertSessionHas('status', '2 parcels marked Delivered. They are now on Successfully Delivered.');
        $this->assertSame([$stay->unit_code], $this->listed('admin.shipping.index'), 'Unselected parcels stay in Shipping');
        $this->assertEqualsCanonicalizing([$d1->unit_code, $d2->unit_code], $this->listed('admin.delivered.index'));

        // Stored: who and when, same IDs, one status each, history.
        foreach ([[$ret, 'returned'], [$res, 'rescheduled'], [$d1, 'delivered']] as [$unit, $status]) {
            $fresh = $unit->fresh();
            $this->assertSame($status, $fresh->status->value);
            $this->assertEquals(now(), $fresh->{$status.'_at'});
            $this->assertSame($this->admin->id, $fresh->{$status.'_by'});
            $this->assertSame([$unit->unit_code, $unit->waybill_code, $unit->barcode], [$fresh->unit_code, $fresh->waybill_code, $fresh->barcode]);
            $this->assertSame(1, StockMovement::where('stock_unit_id', $unit->id)->where('from_status', 'shipping')->where('to_status', $status)->count());
        }
        $this->assertSame(5, StockUnit::count(), 'No records created or removed');
        $this->assertSame(1, AuditLog::where('action', 'delivery.confirmed')->count());

        // Pages after a refresh: the same.
        $this->get(route('admin.returned.index'))->assertSee($ret->customer_name)->assertSee('17 Dec 2026')->assertSee('03:30 PM') // 10:00 UTC shown in Sri Lanka time->assertSee('Asha Admin')
            ->assertSeeInOrder(['Item ID', 'Waybill ID', 'Customer', 'Address', 'City', 'Phone', 'Order Description', 'COD', 'Barcode', 'Status', 'Returned Date', 'Returned Time', 'Processed by']);
        $this->get(route('admin.rescheduled.index'))->assertSeeInOrder(['Rescheduled Date', 'Rescheduled Time', 'Processed by']);
        $this->get(route('admin.delivered.index'))->assertSeeInOrder(['Delivered Date', 'Delivered Time', 'Confirmed by'])
            ->assertSee('Rs 2,000.00')->assertViewHas('total', 2);

        // Dashboard: delivered only (1,250.50 + 749.50), returned and rescheduled counted separately.
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('orders', ['delivered' => 2, 'delivered_cod' => '2000.00', 'today' => 2, 'today_cod' => '2000.00', 'returned' => 1, 'rescheduled' => 1, 'shipping' => 1, 'shipping_now' => 1])
            ->assertSee('Total Successfully Delivered Parcels')->assertSee('Rs 2,000.00')
            ->assertSee(route('admin.delivered.index'), false)->assertSee(route('admin.returned.index'), false);
    }

    public function test_a_mode_must_be_chosen_and_stays_on_for_every_scan(): void
    {
        [$a, $b, $c] = $this->shipping(['100', '200', '300']);

        $this->scan($a->barcode, null)->assertUnprocessable()->assertJsonValidationErrors(['mode' => 'Choose Returned or Rescheduled before scanning.']);
        $this->scan($a->barcode, 'delivered')->assertUnprocessable();
        $this->scan($a->barcode, 'shipping')->assertUnprocessable();
        $this->assertSame(StockUnitStatus::Shipping, $a->fresh()->status);

        foreach ([$a, $b, $c] as $unit) {
            $this->scan($unit->barcode, 'returned')->assertJsonPath('ok', true);
        }
        $this->assertSame(3, StockUnit::where('status', 'returned')->count());
    }

    public function test_duplicate_and_wrong_status_scans_change_nothing(): void
    {
        [$a, $b] = $this->shipping(['100', '200']);
        $warehouse = $this->enterOrders(1, $this->admin)->units()->first();

        $this->scan($a->barcode, 'returned')->assertJsonPath('ok', true);
        $this->travel(5)->minutes();
        $this->scan($a->barcode, 'returned')->assertJson(['ok' => false, 'result' => 'duplicate'])
            ->assertJsonPath('message', "{$a->unit_code} is already Returned (scanned 17 Dec 2026, 15:30). Nothing changed.");
        $this->scan($a->barcode, 'rescheduled')->assertJson(['ok' => false, 'result' => 'invalid_status'])
            ->assertJsonPath('message', "{$a->unit_code} is Returned. Only Shipping parcels can be marked Rescheduled.");
        $this->scan($warehouse->barcode, 'returned')->assertJson(['ok' => false, 'result' => 'invalid_status']);
        $this->scan('NOPE-1', 'rescheduled')->assertJson(['ok' => false, 'result' => 'not_found', 'unit' => null]);
        $this->scan('ITM00000019', 'returned')->assertJson(['ok' => false, 'result' => 'not_found']);

        $this->assertEquals('2026-12-17 10:00:00', $a->fresh()->returned_at->toDateTimeString());
        $this->assertSame(StockUnitStatus::InWarehouse, $warehouse->fresh()->status);
        $this->assertSame(StockUnitStatus::Shipping, $b->fresh()->status);
        $this->assertSame(1, StockMovement::where('to_status', 'returned')->count());
        $this->assertSame(6, StockScan::whereIn('scan_type', ['return', 'reschedule'])->count(), 'Every scan is logged');
    }

    public function test_delivery_can_be_confirmed_only_once_and_only_for_shipping_parcels(): void
    {
        [$a, $b, $c] = $this->shipping(['1000', '2000', '3000']);
        $this->scan($c->barcode, 'returned');

        $this->deliver([$a])->assertSessionHas('status');
        $this->travel(1)->minutes();

        // Confirming again (double click, back button) changes nothing and counts nothing twice.
        $this->deliver([$a])->assertSessionHasErrors('units');
        // A Returned parcel can't be delivered, and then nothing in the selection is.
        $this->deliver([$b, $c])->assertSessionHasErrors('units');
        $this->assertSame(StockUnitStatus::Shipping, $b->fresh()->status);
        $this->assertSame(StockUnitStatus::Returned, $c->fresh()->status);
        // In Warehouse parcels can't be delivered either.
        $warehouse = $this->enterOrders(1, $this->admin)->units()->first();
        $this->deliver([$warehouse])->assertSessionHasErrors('units');

        $this->assertEquals('2026-12-17 10:00:00', $a->fresh()->delivered_at->toDateTimeString());
        $this->assertSame(1, StockMovement::where('to_status', 'delivered')->count());
        $this->get(route('admin.dashboard'))->assertViewHas('orders', fn ($o) => $o['delivered'] === 1 && $o['delivered_cod'] === '1000.00' && $o['returned'] === 1);
    }

    public function test_the_selection_count_must_match_and_nothing_is_marked_without_a_selection(): void
    {
        [$a, $b] = $this->shipping(['100', '200']);

        $this->deliver([$a, $b], expected: 3)->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('admin.shipping.deliver'), ['expected' => 0])->assertSessionHasErrors('units');
        $this->assertSame(0, StockUnit::where('status', 'delivered')->count());
    }

    public function test_outcome_pages_search_and_filter(): void
    {
        $units = $this->shipping(['100', '200', '300']);
        StockUnit::whereKey($units[0]->id)->update(['customer_name' => 'Kamal Silva', 'city' => 'Kandy']);
        $this->deliver([$units[0]]);
        $this->travel(1)->day();
        $this->deliver([$units[1], $units[2]]);
        [$a, $b] = [$units[0]->fresh(), $units[1]->fresh()];

        $this->assertSame([$a->unit_code], $this->listed('admin.delivered.index', ['q' => $a->barcode]));
        $this->assertSame([$b->unit_code], $this->listed('admin.delivered.index', ['q' => $b->waybill_code]));
        $this->assertSame([$a->unit_code], $this->listed('admin.delivered.index', ['q' => 'kamal']));
        $this->assertSame([$a->unit_code], $this->listed('admin.delivered.index', ['city' => 'Kandy']));
        $this->assertSame([$a->unit_code], $this->listed('admin.delivered.index', ['from' => '2026-12-17', 'to' => '2026-12-17']));
        $this->assertCount(2, $this->listed('admin.delivered.index', ['from' => '2026-12-18']));
        $this->get(route('admin.delivered.index'))->assertViewHas('total', 3)->assertViewHas('today', 2);
        $this->get(route('admin.returned.index'))->assertOk()->assertSee('No returned parcels.');
    }

    public function test_deleted_and_unprinted_parcels_are_not_in_the_delivered_total(): void
    {
        [$a, $b] = $this->shipping(['1000', '2000']);
        $this->deliver([$a, $b]);
        // A delivered parcel deleted afterwards (by a direct change: the UI only deletes In Warehouse and Shipping).
        $b->fresh()->delete();
        $this->enterOrders([$this->orderRow(['cod_amount' => '9999'])], $this->admin, confirm: false);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertViewHas('orders', fn ($o) => $o['delivered'] === 1 && $o['delivered_cod'] === '1000.00');
    }

    public function test_only_admins_can_scan_deliver_or_see_the_pages(): void
    {
        [$a] = $this->shipping(['100']);
        $dm = User::factory()->create();

        $this->actingAs($dm);
        $this->postJson(route('admin.shipping.scan'), ['code' => $a->barcode, 'mode' => 'returned'])->assertForbidden();
        $this->post(route('admin.shipping.deliver'), ['units' => [$a->id], 'expected' => 1])->assertForbidden();
        foreach (['admin.returned.index', 'admin.rescheduled.index', 'admin.delivered.index', 'admin.shipping.index'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
        $this->assertSame(StockUnitStatus::Shipping, $a->fresh()->status);

        auth()->logout();
        $this->postJson(route('admin.shipping.scan'), ['code' => $a->barcode, 'mode' => 'returned'])->assertUnauthorized();
        $this->post(route('admin.shipping.deliver'), ['units' => [$a->id], 'expected' => 1])->assertRedirect(route('login'));
        $this->get(route('admin.delivered.index'))->assertRedirect(route('login'));
    }
}
