<?php

namespace Tests\Feature\Riders;

use App\Enums\CollectionStatus;
use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** The rider's own dashboard and parcels: ownership, outcomes, COD collection, double taps. */
class RiderParcelTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 09:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->other = User::factory()->create(['name' => 'Other Rider']);
    }

    public function test_a_rider_sees_only_their_own_parcels(): void
    {
        $mine = $this->shipOrders([$this->orderRow(['order_number' => 'MINE-1', 'customer_name' => 'Mine Customer'])], $this->admin)->first();
        $theirs = $this->shipOrders([$this->orderRow(['order_number' => 'THEIRS-1', 'customer_name' => 'Their Customer'])], $this->admin, $this->other)->first();

        $this->actingAs($this->rider())->get(route('delivery.parcels.index'))->assertOk()->assertSee('Mine Customer')->assertDontSee('Their Customer');
        $this->get(route('delivery.parcels.index', ['q' => 'THEIRS-1', 'status' => 'all']))->assertDontSee('Their Customer');
        $this->get(route('delivery.parcels.show', $mine))->assertOk()->assertSee('Confirm Delivered');
        $this->get(route('delivery.parcels.show', $theirs))->assertForbidden();
        $this->post(route('delivery.parcels.deliver', $theirs), ['amount' => '1500', 'payment_method' => 'cash'])->assertForbidden();
        $this->post(route('delivery.parcels.return', $theirs))->assertForbidden();
        $this->post(route('delivery.parcels.reschedule', $theirs))->assertForbidden();
        $this->assertSame(StockUnitStatus::Shipping, $theirs->fresh()->status);

        $dash = $this->get(route('delivery.dashboard'))->assertOk();
        $this->assertSame(1, $dash->viewData('today')['pending']);
        $this->assertSame(number_format((float) $mine->cod_amount, 2, '.', ''), $dash->viewData('toCollect'));

        // Admins and pending riders can't open rider pages.
        $this->actingAs($this->admin)->get(route('delivery.parcels.index'))->assertForbidden();
    }

    public function test_delivered_with_cash_records_the_collection_once(): void
    {
        $unit = $this->shipOrders([$this->orderRow(['cod_amount' => '2450'])], $this->admin)->first();
        $key = (string) Str::uuid();
        $send = fn () => $this->actingAs($this->rider())->post(route('delivery.parcels.deliver', $unit), ['amount' => '2450', 'payment_method' => 'cash', 'key' => $key]);

        $send()->assertRedirect(route('delivery.parcels.show', $unit))->assertSessionHas('status', fn ($m) => str_contains($m, 'COD recorded'));
        $unit->refresh();
        $this->assertSame(StockUnitStatus::Delivered, $unit->status);
        $this->assertSame($this->rider()->id, $unit->delivered_by);
        $this->assertEquals(now(), $unit->delivered_at);
        $c = CodCollection::sole();
        $this->assertSame(['2450.00', '2450.00', '0.00', CollectionStatus::Collected, null, $this->rider()->id], [$c->expected_amount, $c->collected_amount, $c->difference, $c->status, $c->review_status, $c->rider_id]);

        // Double tap / resent form: nothing new.
        $send()->assertSessionHas('error', fn ($m) => str_contains($m, 'already marked Delivered'));
        $this->assertSame(1, CodCollection::count());
        $this->assertSame(1, StockMovement::where('stock_unit_id', $unit->id)->where('to_status', 'delivered')->count());
        $this->assertSame('rider', StockMovement::where('stock_unit_id', $unit->id)->where('to_status', 'delivered')->value('source'));

        $this->get(route('delivery.money'))->assertOk()->assertSee('Rs 2,450.00');
    }

    public function test_lankaqr_needs_a_reference_and_waits_for_verification(): void
    {
        $unit = $this->shipOrders([$this->orderRow(['cod_amount' => '1000'])], $this->admin)->first();

        $this->actingAs($this->rider())->post(route('delivery.parcels.deliver', $unit), ['amount' => '1000', 'payment_method' => 'lankaqr'])
            ->assertSessionHasErrors('payment_reference');
        $this->assertSame(StockUnitStatus::Shipping, $unit->fresh()->status, 'Nothing saved on error');

        $this->post(route('delivery.parcels.deliver', $unit), ['amount' => '1000', 'payment_method' => 'lankaqr', 'payment_reference' => 'QR-778'])->assertSessionHas('status');
        $c = CodCollection::sole();
        $this->assertSame(CollectionStatus::PendingVerification, $c->status, 'Choosing LankaQR is not proof of payment');
        $this->assertSame('0.00', $this->get(route('delivery.dashboard'))->viewData('collectedToday'));
    }

    public function test_amount_is_required_when_there_is_cod_and_a_short_payment_is_flagged(): void
    {
        $unit = $this->shipOrders([$this->orderRow(['cod_amount' => '1500'])], $this->admin)->first();
        $this->actingAs($this->rider())->post(route('delivery.parcels.deliver', $unit), ['payment_method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('delivery.parcels.deliver', $unit), ['amount' => '1200', 'payment_method' => 'cash', 'remark' => 'Customer short'])
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'office will review'));
        $c = CodCollection::sole();
        $this->assertSame(['-300.00', 'pending'], [$c->difference, $c->review_status]);
    }

    public function test_returned_and_rescheduled_with_remark_and_no_collection(): void
    {
        [$a, $b] = $this->shipOrders(2, $this->admin)->all();

        $this->actingAs($this->rider())->post(route('delivery.parcels.return', $a), ['remark' => 'Refused'])->assertSessionHas('status');
        $this->post(route('delivery.parcels.reschedule', $b), ['remark' => 'Call on Monday'])->assertSessionHas('status');
        $this->assertSame([StockUnitStatus::Returned, 'Refused', $this->rider()->id], [$a->fresh()->status, $a->fresh()->outcome_remark, $a->fresh()->returned_by]);
        $this->assertSame([StockUnitStatus::Rescheduled, 'Call on Monday', $this->rider()->id], [$b->fresh()->status, $b->fresh()->outcome_remark, $b->fresh()->rescheduled_by]);
        $this->assertSame(0, CodCollection::count(), 'Returned and rescheduled parcels collect nothing');
        $this->assertStringContainsString('Refused', StockMovement::where('stock_unit_id', $a->id)->latest('id')->value('notes'));

        // No longer out: can't be marked again.
        $this->post(route('delivery.parcels.deliver', $a), ['amount' => '100', 'payment_method' => 'cash'])->assertSessionHasErrors('status');
        $this->assertSame(StockUnitStatus::Returned, $a->fresh()->status);

        $today = $this->get(route('delivery.dashboard'))->viewData('today');
        $this->assertSame([1, 1, 0], [$today['returned'], $today['rescheduled'], $today['pending']]);
    }

    public function test_a_reassigned_parcel_leaves_the_first_riders_list(): void
    {
        $unit = $this->shipOrders(1, $this->admin)->first();
        $this->actingAs($this->admin)->post(route('admin.assignments.reassign'), ['units' => [$unit->id], 'rider_id' => $this->other->id]);

        $this->actingAs($this->rider())->get(route('delivery.parcels.show', $unit))->assertForbidden();
        $this->actingAs($this->other)->get(route('delivery.parcels.show', $unit))->assertOk();
    }

    public function test_a_deactivated_rider_is_logged_out(): void
    {
        $this->rider()->forceFill(['is_active' => false])->save();
        $this->actingAs($this->rider())->get(route('delivery.dashboard'))->assertRedirect();
        $this->assertGuest();
    }
}
