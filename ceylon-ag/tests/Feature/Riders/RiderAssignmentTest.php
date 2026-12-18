<?php

namespace Tests\Feature\Riders;

use App\Enums\StockUnitStatus;
use App\Models\AuditLog;
use App\Models\RiderAssignment;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Orders\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Rider Management, assignment on the In Warehouse scan, Shipping rider columns, Assign Parcels. */
class RiderAssignmentTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 09:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    public function test_warehouse_scan_needs_an_active_approved_rider_and_records_the_assignment(): void
    {
        $this->enterOrders([$this->orderRow(['order_number' => 'A-1'])], $this->admin);
        $unit = StockUnit::where('order_number', 'A-1')->sole();
        $pending = User::factory()->pending()->create();
        $inactive = User::factory()->create(['is_active' => false]);

        $this->actingAs($this->admin)->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode])
            ->assertUnprocessable()->assertJsonValidationErrors(['rider_id' => 'Choose a rider before scanning.']);
        foreach ([$pending, $inactive, $this->admin] as $wrong) {
            $this->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $wrong->id])
                ->assertUnprocessable()->assertJsonValidationErrors('rider_id');
        }
        $this->assertSame(StockUnitStatus::InWarehouse, $unit->fresh()->status, 'Refused scans change nothing');
        $this->assertSame(0, RiderAssignment::count());

        $this->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $this->rider()->id])
            ->assertOk()->assertJsonPath('unit.rider', 'Ravi Rider');
        $unit->refresh();
        $this->assertSame(StockUnitStatus::Shipping, $unit->status);
        $this->assertSame($this->rider()->id, $unit->rider_id);
        $this->assertSame($this->admin->id, $unit->assigned_by);
        $this->assertEquals(now(), $unit->assigned_at);
        $a = RiderAssignment::sole();
        $this->assertSame([$unit->id, $this->rider()->id, $this->admin->id, 'warehouse_scan', null], [$a->stock_unit_id, $a->rider_id, $a->assigned_by, $a->source, $a->ended_at]);

        // Scanning it again (any rider) is a duplicate: no second assignment.
        $other = User::factory()->create();
        $this->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $other->id])
            ->assertJsonPath('result', 'duplicate');
        $this->assertSame(1, RiderAssignment::count());
        $this->assertSame($this->rider()->id, $unit->fresh()->rider_id);
    }

    public function test_warehouse_page_lists_only_active_approved_riders(): void
    {
        User::factory()->create(['name' => 'Active Ann']);
        User::factory()->pending()->create(['name' => 'Pending Pat']);
        User::factory()->create(['name' => 'Off Owen', 'is_active' => false]);

        $this->actingAs($this->admin)->get(route('admin.warehouse.index'))->assertOk()
            ->assertSee('Active Ann')->assertDontSee('Pending Pat')->assertDontSee('Off Owen')
            ->assertSee('id="rider-select"', false);
    }

    public function test_shipping_shows_the_rider_and_filters_by_rider(): void
    {
        $ravi = $this->shipOrders([$this->orderRow(['order_number' => 'R-1'])], $this->admin);
        $sunil = User::factory()->create(['name' => 'Sunil Silva']);
        $this->shipOrders([$this->orderRow(['order_number' => 'S-1'])], $this->admin, $sunil);

        $this->actingAs($this->admin)->get(route('admin.shipping.index'))->assertOk()
            ->assertSeeInOrder(['Rider', 'Assigned'])->assertSee('Ravi Rider')->assertSee('Sunil Silva');
        $listed = $this->get(route('admin.shipping.index', ['rider' => $sunil->id]))->viewData('units')->pluck('order_number')->all();
        $this->assertSame(['S-1'], $listed);
        $this->assertSame('R-1', $ravi->first()->order_number);
    }

    public function test_reassign_keeps_history_and_rescheduled_parcels_keep_their_rider(): void
    {
        [$a, $b] = $this->shipOrders(2, $this->admin)->all();
        $sunil = User::factory()->create(['name' => 'Sunil Silva']);
        app(ShippingService::class)->scan($b->barcode, StockUnitStatus::Rescheduled, $this->admin);

        $this->actingAs($this->admin)->post(route('admin.assignments.reassign'), ['units' => [$a->id], 'rider_id' => $sunil->id, 'note' => 'Leave'])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertSame($sunil->id, $a->fresh()->rider_id);
        $this->assertSame(StockUnitStatus::Shipping, $a->fresh()->status, 'Status unchanged');
        $history = RiderAssignment::where('stock_unit_id', $a->id)->orderBy('id')->get();
        $this->assertSame([$this->rider()->id, $sunil->id], $history->pluck('rider_id')->all());
        $this->assertNotNull($history[0]->ended_at);
        $this->assertSame('reassigned', $history[0]->end_reason);
        $this->assertNull($history[1]->ended_at);
        $this->assertTrue(AuditLog::where('action', 'parcel.reassigned')->exists());

        // Same rider again, or a parcel not out: refused.
        $this->post(route('admin.assignments.reassign'), ['units' => [$a->id], 'rider_id' => $sunil->id])->assertSessionHasErrors('units');

        // Rescheduled → back to Shipping keeps the rider, as a new assignment dated the day it goes out again.
        app(ShippingService::class)->scan($b->barcode, StockUnitStatus::Shipping, $this->admin, StockUnitStatus::Rescheduled);
        $this->assertSame($this->rider()->id, $b->fresh()->rider_id);
        $this->assertSame(['warehouse_scan', 'reship'], RiderAssignment::where('stock_unit_id', $b->id)->orderBy('id')->pluck('source')->all());
        $this->assertSame(1, RiderAssignment::where('stock_unit_id', $b->id)->whereNull('ended_at')->count());
    }

    public function test_assign_parcels_counts_and_lists_from_the_records(): void
    {
        [$a, $b, $c] = $this->shipOrders(3, $this->admin)->all();
        app(ShippingService::class)->scan($b->barcode, StockUnitStatus::Returned, $this->admin);
        app(ShippingService::class)->markDelivered([$c->id], $this->admin);

        $page = $this->actingAs($this->admin)->get(route('admin.assignments.index'))->assertOk();
        $this->assertSame(['assigned_today' => 3, 'out' => 1, 'delivered' => 1, 'returned' => 1, 'rescheduled' => 0], $page->viewData('totals'));
        $this->assertSame(['assigned' => 3, 'delivered' => 1, 'returned' => 1, 'rescheduled' => 0, 'pending' => 1], $page->viewData('today')[$this->rider()->id]);

        $this->assertSame([$a->unit_code], $this->get(route('admin.assignments.index', ['status' => 'shipping']))->viewData('units')->pluck('unit_code')->all());
        $this->assertSame([$c->unit_code], $this->get(route('admin.assignments.index', ['q' => $c->order_number]))->viewData('units')->pluck('unit_code')->all());

        // Tomorrow: nothing assigned today, the history still lists them.
        $this->travel(1)->days();
        $page = $this->get(route('admin.assignments.index'));
        $this->assertSame(0, $page->viewData('totals')['assigned_today']);
        $this->assertCount(3, $page->viewData('units'));
        $this->get(route('admin.assignments.history', $a))->assertOk()->assertSee('Ravi Rider')->assertSee('Warehouse scan');
    }

    public function test_rider_management_list_profile_edit_and_deactivate(): void
    {
        $this->shipOrders(1, $this->admin);
        $pending = User::factory()->pending()->create(['name' => 'Pending Pat']);

        $page = $this->actingAs($this->admin)->get(route('admin.riders.index'))->assertOk()->assertSee('Registration requests')->assertSee('Pending Pat')->assertSee('Ravi Rider');
        $this->assertSame(['total' => 2, 'pending' => 1, 'active' => 1, 'inactive' => 0, 'out' => 1], $page->viewData('summary'));
        $this->assertSame(['Pending Pat'], $this->get(route('admin.riders.index', ['status' => 'pending']))->viewData('riders')->pluck('name')->all());
        $this->get(route('admin.riders.show', $this->rider()))->assertOk()->assertSee('Out now');
        $this->get(route('admin.riders.show', $this->admin))->assertNotFound();

        $this->put(route('admin.riders.update', $this->rider()), ['name' => 'Ravi R', 'email' => 'ravi@example.test', 'phone' => '0771234567'])->assertSessionHasNoErrors();
        $this->assertSame('Ravi R', $this->rider()->fresh()->name);

        $this->post(route('admin.riders.deactivate', $this->rider()))->assertSessionHas('status', fn ($m) => str_contains($m, '1 parcel'));
        $this->assertFalse($this->rider()->fresh()->is_active);
        $this->assertSame(1, StockUnit::where('rider_id', $this->rider()->id)->count(), 'Parcels and history stay');
        $this->post(route('admin.riders.activate', $this->rider()))->assertSessionHas('status');
        $this->assertTrue($this->rider()->fresh()->is_active);

        $this->post(route('admin.delivery-men.approve', $pending))->assertRedirect();
        $this->assertTrue($pending->fresh()->isApproved());
    }

    public function test_riders_cannot_reach_admin_pages(): void
    {
        $this->shipOrders(1, $this->admin);
        $unit = StockUnit::firstOrFail();
        $rider = $this->rider();

        foreach ([
            route('admin.riders.index'), route('admin.riders.show', $rider), route('admin.assignments.index'), route('admin.assignments.history', $unit),
            route('admin.finance.index'), route('admin.finance.riders.show', $rider), route('admin.finance.collections.index'),
            route('admin.finance.settlements.index'), route('admin.finance.reports'), route('admin.finance.reports.export'),
            route('admin.shipping.index'), route('admin.warehouse.index'),
        ] as $url) {
            $this->actingAs($rider)->get($url)->assertForbidden();
        }
        $this->post(route('admin.assignments.reassign'), ['units' => [$unit->id], 'rider_id' => $rider->id])->assertForbidden();
        $this->post(route('admin.riders.deactivate', $rider))->assertForbidden();
        $this->post(route('admin.finance.settlements.store'), ['rider_id' => $rider->id, 'amount' => 1, 'payment_method' => 'cash', 'key' => fake()->uuid()])->assertForbidden();
    }
}
