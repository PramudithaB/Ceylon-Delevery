<?php

namespace Tests\Feature;

use App\Models\StockMovement;
use App\Models\StockScan;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Scanner on Rescheduled: To Shipping (RESCHEDULED → SHIPPING) and Return (RESCHEDULED → RETURNED). */
class RescheduledScanTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 09:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    /** @return list<StockUnit> orders scanned into Shipping and then marked Rescheduled */
    private function rescheduled(int $count, int $alsoShipping = 0): array
    {
        $this->enterOrders($count + $alsoShipping, $this->admin);
        $units = StockUnit::orderBy('id')->get();
        foreach ($units as $i => $unit) {
            $this->actingAs($this->admin)->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $this->rider()->id])->assertJsonPath('ok', true);
            if ($i < $count) {
                $this->postJson(route('admin.shipping.scan'), ['code' => $unit->barcode, 'mode' => 'rescheduled'])->assertJsonPath('ok', true);
            }
        }

        return $units->map->fresh()->all();
    }

    private function scan(string $code, ?string $mode)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.rescheduled.scan'), array_filter(['code' => $code, 'mode' => $mode]));
    }

    private function listed(string $route): array
    {
        return $this->actingAs($this->admin)->get(route($route))->assertOk()->viewData('units')->pluck('unit_code')->all();
    }

    public function test_to_shipping_and_return_move_rescheduled_parcels_to_their_pages(): void
    {
        [$a, $b, $c] = $this->rescheduled(3);
        $this->assertSame(3, count($this->listed('admin.rescheduled.index')));
        $this->assertSame([], $this->listed('admin.shipping.index'));

        $this->travel(2)->hours();

        // To Shipping, scanning several in a row
        $this->scan($a->barcode, 'shipping')->assertOk()
            ->assertJson(['ok' => true, 'result' => 'ok', 'message' => "{$a->unit_code} moved back to Shipping, out again with Ravi Rider.",
                'unit' => ['item_id' => $a->unit_code, 'waybill_id' => $a->waybill_code, 'barcode' => $a->barcode, 'status' => 'Shipping', 'customer_name' => $a->customer_name]]);
        $this->scan($b->waybill_code, 'shipping')->assertJsonPath('ok', true);

        // Return
        $this->scan($c->unit_code, 'returned')->assertJson(['ok' => true, 'message' => "{$c->unit_code} marked Returned.", 'unit' => ['status' => 'Returned']]);

        $this->assertSame([], $this->listed('admin.rescheduled.index'));
        $this->assertEqualsCanonicalizing([$a->unit_code, $b->unit_code], $this->listed('admin.shipping.index'));
        $this->assertSame([$c->unit_code], $this->listed('admin.returned.index'));

        // Admin and time stamped; IDs, barcode and record kept; history written
        $a->refresh();
        $this->assertSame('shipping', $a->status->value);
        $this->assertSame($this->admin->id, $a->shipped_by);
        $this->assertSame('2026-12-17 11:00', $a->shipped_at->format('Y-m-d H:i'));
        $c->refresh();
        $this->assertSame($this->admin->id, $c->returned_by);
        $this->assertSame('2026-12-17 11:00', $c->returned_at->format('Y-m-d H:i'));
        $this->assertSame(3, StockUnit::count());
        $this->assertTrue(StockMovement::where('stock_unit_id', $a->id)->where('from_status', 'rescheduled')->where('to_status', 'shipping')->where('user_id', $this->admin->id)->exists());
        $this->assertTrue(StockMovement::where('stock_unit_id', $c->id)->where('from_status', 'rescheduled')->where('to_status', 'returned')->exists());

        // Back in Shipping it can be delivered (or rescheduled again) as usual
        $this->post(route('admin.shipping.deliver'), ['units' => [$a->id], 'expected' => 1])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $a->fresh()->status->value);
    }

    public function test_a_mode_is_required(): void
    {
        [$a] = $this->rescheduled(1);

        $this->scan($a->barcode, null)->assertUnprocessable()->assertJsonValidationErrors(['mode' => 'Choose To Shipping or Return before scanning.']);
        $this->scan($a->barcode, 'rescheduled')->assertUnprocessable();
        $this->scan($a->barcode, 'delivered')->assertUnprocessable();
        $this->assertSame('rescheduled', $a->fresh()->status->value);
    }

    public function test_duplicate_invalid_and_wrong_status_scans_change_nothing(): void
    {
        [$a, $b, $shipping] = $this->rescheduled(2, alsoShipping: 1);
        $scansBefore = StockScan::count();

        $this->scan($a->barcode, 'shipping')->assertJsonPath('ok', true);
        $this->scan($a->barcode, 'shipping')->assertOk()->assertJson(['ok' => false, 'result' => 'duplicate'])
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'already in Shipping'));
        // Back in Shipping now, so Return here refuses it
        $this->scan($a->barcode, 'returned')->assertJson(['ok' => false, 'result' => 'invalid_status'])
            ->assertJsonPath('message', "{$a->unit_code} is Shipping. Only Rescheduled parcels can be marked Returned.");

        $this->scan($b->barcode, 'returned')->assertJsonPath('ok', true);
        $this->scan($b->barcode, 'returned')->assertJson(['ok' => false, 'result' => 'duplicate']);
        $this->scan($b->barcode, 'shipping')->assertJson(['ok' => false, 'result' => 'invalid_status']);

        // A parcel that was never rescheduled
        $this->scan($shipping->barcode, 'returned')->assertJson(['ok' => false, 'result' => 'invalid_status']);
        $this->assertSame('shipping', $shipping->fresh()->status->value);

        // Unknown code and a misread check digit
        $this->scan('ITM99999999', 'shipping')->assertJson(['ok' => false, 'result' => 'not_found']);
        $this->scan('NOPE-123', 'shipping')->assertJson(['ok' => false, 'result' => 'not_found', 'message' => 'No record has the barcode or ID NOPE-123.']);

        $this->assertSame('shipping', $a->fresh()->status->value);
        $this->assertSame('returned', $b->fresh()->status->value);
        $this->assertSame(3, StockUnit::count());
        $this->assertSame(1, StockMovement::where('stock_unit_id', $a->id)->where('from_status', 'rescheduled')->count(), 'Moved once');
        $this->assertSame(9, StockScan::count() - $scansBefore, 'Every scan here is logged, refused ones too');
    }

    public function test_the_shipping_page_still_only_takes_shipping_parcels(): void
    {
        [$a] = $this->rescheduled(1);

        // Shipping's Returned mode does not take a Rescheduled parcel: that's done on Rescheduled.
        $this->actingAs($this->admin)->postJson(route('admin.shipping.scan'), ['code' => $a->barcode, 'mode' => 'returned'])
            ->assertJson(['ok' => false, 'result' => 'invalid_status']);
        // In Warehouse's scanner does not take it either.
        $this->postJson(route('admin.warehouse.ship'), ['code' => $a->barcode, 'rider_id' => $this->rider()->id])->assertJson(['ok' => false]);
        $this->assertSame('rescheduled', $a->fresh()->status->value);
    }

    public function test_the_page_shows_the_scanner_and_the_columns(): void
    {
        [$a] = $this->rescheduled(1);

        $this->actingAs($this->admin)->get(route('admin.rescheduled.index'))->assertOk()
            ->assertSee('id="ship-scan"', false)
            ->assertSee(route('admin.rescheduled.scan'), false)
            ->assertSee('data-mode="shipping"', false)->assertSee('To Shipping')
            ->assertSee('data-mode="returned"', false)->assertSee('Return mode is on')
            ->assertSeeInOrder(['Item ID', 'Waybill ID', 'Customer', 'Address', 'City', 'Phone', 'COD', 'Barcode', 'Rescheduled Date', 'Rescheduled Time'])
            ->assertSee($a->unit_code)->assertSee($a->waybill_code)->assertSee($a->barcode);

        // The other outcome pages have no scanner
        $this->get(route('admin.returned.index'))->assertOk()->assertDontSee('id="ship-scan"', false);
        $this->get(route('admin.delivered.index'))->assertOk()->assertDontSee('id="ship-scan"', false);
    }

    public function test_only_admins_can_scan(): void
    {
        [$a] = $this->rescheduled(1);

        $this->actingAs(User::factory()->create())->postJson(route('admin.rescheduled.scan'), ['code' => $a->barcode, 'mode' => 'shipping'])->assertForbidden();
        auth()->logout();
        $this->postJson(route('admin.rescheduled.scan'), ['code' => $a->barcode, 'mode' => 'shipping'])->assertUnauthorized();
        $this->assertSame('rescheduled', $a->fresh()->status->value);
    }
}
