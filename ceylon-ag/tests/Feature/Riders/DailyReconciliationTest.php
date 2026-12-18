<?php

namespace Tests\Feature\Riders;

use App\Enums\StockUnitStatus;
use App\Models\CodCollection;
use App\Models\RiderAssignment;
use App\Models\RiderSettlement;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Finance\FinanceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/**
 * The connected daily workflow: Warehouse release to a rider → reconciliation scans
 * (Returned / Rescheduled) → remaining confirmed Delivered → Finance shows what is due
 * for that rider and day → partial and full handovers.
 */
class DailyReconciliationTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 03:00:00'); // 08:30 in Sri Lanka
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    private function scan(string $code, string $mode, string $day = '2026-12-17', ?User $rider = null)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.reconciliation.scan'), ['rider_id' => ($rider ?? $this->rider())->id, 'day' => $day, 'code' => $code, 'mode' => $mode]);
    }

    private function pay(string $amount, string $day = '2026-12-17', array $extra = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.finance.settlements.store'), array_merge([
            'rider_id' => $this->rider()->id, 'for_date' => $day, 'amount' => $amount, 'payment_method' => 'cash',
            'received_on' => '2026-12-17', 'remarks' => 'Counted with the rider', 'key' => (string) Str::uuid(),
        ], $extra));
    }

    private function payment(string $day = '2026-12-17'): array
    {
        return $this->actingAs($this->admin)->get(route('admin.finance.index', ['rider' => $this->rider()->id, 'day' => $day]))->assertOk()->viewData('payment');
    }

    public function test_the_complete_daily_workflow(): void
    {
        $this->rider();
        $other = User::factory()->create(['name' => 'Nimal Rider']);
        $batch = $this->enterOrders(array_map(fn ($cod) => $this->orderRow(['cod_amount' => $cod]), ['20000', '30000', '5000', '7000', '1000']), $this->admin);
        [$a, $b, $ret, $res, $hers] = StockUnit::where('stock_import_batch_id', $batch->id)->orderBy('id')->get()->all();

        // 1-2. Warehouse: the rider is selected and each scan releases a parcel to them.
        $this->actingAs($this->admin)->get(route('admin.warehouse.index'))->assertOk()->assertSee('Ravi Rider')->assertDontSee('<option value="'.$this->admin->id.'"', false);
        foreach ([$a, $b, $ret, $res] as $u) {
            $this->postJson(route('admin.warehouse.ship'), ['code' => $u->barcode, 'rider_id' => $this->rider()->id])->assertOk()->assertJson(['ok' => true]);
        }
        $this->postJson(route('admin.warehouse.ship'), ['code' => $a->barcode, 'rider_id' => $this->rider()->id])->assertJson(['ok' => false]); // duplicate scan
        $this->postJson(route('admin.warehouse.ship'), ['code' => $hers->barcode, 'rider_id' => $other->id])->assertJson(['ok' => true]);
        $this->postJson(route('admin.warehouse.ship'), ['code' => $hers->barcode, 'rider_id' => $this->admin->id])->assertJsonValidationErrors('rider_id');

        // 3. They are under the right rider, with who assigned them and when.
        $this->assertSame(4, StockUnit::where('rider_id', $this->rider()->id)->where('status', 'shipping')->count());
        $this->assertSame([$this->admin->id, '2026-12-17 03:00:00'], [$a->fresh()->assigned_by, $a->fresh()->assigned_at->utc()->toDateTimeString()]);
        $this->assertSame(4, RiderAssignment::where('rider_id', $this->rider()->id)->count(), 'One assignment per parcel, no duplicates');

        // 4. Reconciliation for the rider and date.
        $this->travel(9)->hours(); // evening, 17:30
        $page = $this->get(route('admin.reconciliation.index', ['rider' => $this->rider()->id, 'day' => '2026-12-17']))->assertOk()->assertSee('Returned')->assertSee('Rescheduled');
        $s = $page->viewData('summary');
        $this->assertSame([4, 4, 0, 0, 0, '62000.00', '0.00'], [$s['assigned'], $s['pending'], $s['returned'], $s['rescheduled'], $s['delivered'], $s['assigned_cod'], $s['delivered_cod']]);

        // 5-6. Scan the parcels that came back.
        $this->scan($ret->barcode, 'returned')->assertOk()->assertJsonPath('summary.returned', 1)->assertJsonPath('summary.pending', 3);
        $this->scan($ret->barcode, 'returned')->assertStatus(422)->assertJsonPath('result', 'duplicate');
        $this->scan($res->waybill_code, 'rescheduled')->assertOk()->assertJsonPath('summary.rescheduled', 1);
        $this->scan($hers->barcode, 'returned')->assertStatus(422)->assertJsonPath('result', 'wrong_rider');
        $this->scan($a->barcode, 'returned', '2026-12-16')->assertStatus(422)->assertJsonPath('result', 'wrong_day');
        $this->scan('NOPE-1', 'returned')->assertStatus(422)->assertJsonPath('result', 'not_found');
        $this->assertSame([StockUnitStatus::Returned, $this->admin->id], [$ret->fresh()->status, $ret->fresh()->returned_by]);
        $this->assertSame(StockUnitStatus::Rescheduled, $res->fresh()->status);

        // The rider delivered one themselves (LankaQR, paid to the company) — not owed by them.
        // Here: the rider records parcel A as cash; B is confirmed by the Admin.
        $this->actingAs($this->rider())->post(route('delivery.parcels.deliver', $a), ['amount' => '20000', 'payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.reconciliation.confirm'), ['rider_id' => $this->rider()->id, 'day' => '2026-12-17', 'expected' => 5, 'confirm' => '1'])->assertSessionHasErrors('confirm');
        $this->post(route('admin.reconciliation.confirm'), ['rider_id' => $this->rider()->id, 'day' => '2026-12-17', 'expected' => 1, 'confirm' => '1'])->assertSessionHas('status');
        $this->assertSame(StockUnitStatus::Delivered, $b->fresh()->status);
        $this->assertSame(2, CodCollection::whereNotNull('active_key')->where('rider_id', $this->rider()->id)->count(), 'No double collection for parcel A');

        // 7. Only Delivered parcels count: 20,000 + 30,000.
        $s = $this->get(route('admin.reconciliation.index', ['rider' => $this->rider()->id, 'day' => '2026-12-17']))->viewData('summary');
        $this->assertSame([4, 0, 1, 1, 2, '50000.00', '50000.00'], [$s['assigned'], $s['pending'], $s['returned'], $s['rescheduled'], $s['delivered'], $s['delivered_cod'], $s['due']]);

        // 8. Finance: select rider + date.
        $p = $this->payment();
        $this->assertSame(['50000.00', '0.00', '50000.00', 'Pending', 4, 2, 1, 1], [$p['delivered_cod'], $p['handed'], $p['due'], $p['status']['label'], $p['assigned'], $p['delivered'], $p['returned'], $p['rescheduled']]);
        $finance = $this->get(route('admin.finance.index'));
        $this->assertSame(['50000.00', '0.00'], [$finance->viewData('actualIncome'), $finance->viewData('collectedIncome')]);

        // 9-12. Partial handover with a note.
        $this->pay('60000')->assertSessionHasErrors('amount'); // more than due is refused
        $this->pay('30000')->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, 'Rs 20,000.00') && str_contains($m, 'Partially Paid'));
        $h = RiderSettlement::sole();
        $this->assertSame(['2026-12-17', '30000.00', 'Counted with the rider', $this->admin->id], [$h->for_date->toDateString(), $h->amount, $h->remarks, $h->received_by]);
        $p = $this->payment();
        $this->assertSame(['30000.00', '20000.00', 'Partially Paid'], [$p['handed'], $p['due'], $p['status']['label']]);
        $this->assertSame('30000.00', $this->get(route('admin.finance.index'))->viewData('collectedIncome'), 'Collected Income rises only by what Admin received');
        $this->assertSame('50000.00', $this->get(route('admin.finance.index'))->viewData('actualIncome'));

        // 13. The rest the next morning (still for the 17th): fully paid.
        $this->travel(15)->hours(); // 18 Dec, 08:30
        $this->pay('20000.01', extra: ['received_on' => '2026-12-18'])->assertSessionHasErrors('amount');
        $this->pay('20000', extra: ['received_on' => '2026-12-18'])->assertSessionHasNoErrors();
        $p = $this->payment();
        $this->assertSame(['50000.00', '0.00', 'Fully Paid'], [$p['handed'], $p['due'], $p['status']['label']]);
        $this->assertSame(0, app(FinanceCalculator::class)->riderBalance($this->rider()->id));

        // 14. Previous dates stay correct: Collected Income by handover date, the day's due by delivery day.
        $this->assertSame('30000.00', $this->get(route('admin.finance.index', ['period' => 'yesterday']))->viewData('collectedIncome'));
        $this->assertSame('20000.00', $this->get(route('admin.finance.index'))->viewData('collectedIncome'));
        $this->assertSame('50000.00', $this->get(route('admin.finance.index', ['period' => 'yesterday']))->viewData('actualIncome'));
        $this->assertCount(2, $this->get(route('admin.finance.index', ['period' => 'week', 'rider' => $this->rider()->id]))->viewData('transactions'));
        $empty = $this->payment('2026-12-18');
        $this->assertSame([0, '0.00', 'Nothing due'], [$empty['assigned'], $empty['due'], $empty['status']['label']]);

        // A rescheduled parcel re-released the next day moves to that day; it is never counted twice.
        $this->postJson(route('admin.rescheduled.scan'), ['code' => $res->barcode, 'mode' => 'shipping'])->assertJson(['ok' => true]);
        $this->assertSame([StockUnitStatus::Shipping, $this->rider()->id], [$res->fresh()->status, $res->fresh()->rider_id]);
        $this->assertSame([3, 0, 0], [$this->payment()['assigned'], $this->payment()['rescheduled'], $this->payment()['pending']]);
        $this->assertSame([1, 1], [$this->payment('2026-12-18')['assigned'], $this->payment('2026-12-18')['pending']]);
        $this->assertSame(2, RiderAssignment::where('stock_unit_id', $res->id)->count(), 'The first assignment stays in the history');
        $this->assertSame('50000.00', $this->payment()['delivered_cod'], 'The 17th is unchanged');
    }

    public function test_only_admins_can_reconcile_and_cancelling_restores_the_due(): void
    {
        [$u] = $this->shipOrders([$this->orderRow(['cod_amount' => '4000'])], $this->admin)->all();
        $this->travel(8)->hours();

        $this->actingAs($this->rider())->get(route('admin.reconciliation.index'))->assertForbidden();
        $this->actingAs($this->rider())->postJson(route('admin.reconciliation.scan'), ['rider_id' => $this->rider()->id, 'day' => '2026-12-17', 'code' => $u->barcode, 'mode' => 'returned'])->assertForbidden();
        $this->actingAs($this->rider())->post(route('admin.reconciliation.confirm'), ['rider_id' => $this->rider()->id, 'day' => '2026-12-17', 'expected' => 1, 'confirm' => '1'])->assertForbidden();
        $this->assertSame(StockUnitStatus::Shipping, $u->fresh()->status);

        // An Admin can never be the "rider" here either.
        $this->actingAs($this->admin)->postJson(route('admin.reconciliation.scan'), ['rider_id' => $this->admin->id, 'day' => '2026-12-17', 'code' => $u->barcode, 'mode' => 'returned'])->assertStatus(422)->assertJsonValidationErrors('rider_id');

        $this->post(route('admin.reconciliation.confirm'), ['rider_id' => $this->rider()->id, 'day' => '2026-12-17', 'expected' => 1, 'confirm' => '1']);
        $this->pay('4000')->assertSessionHasNoErrors();
        $this->assertSame('0.00', $this->payment()['due']);

        $this->post(route('admin.finance.settlements.void', RiderSettlement::sole()), ['reason' => 'Counted wrong'])->assertSessionHas('status');
        $p = $this->payment();
        $this->assertSame(['4000.00', '0.00', 'Pending'], [$p['due'], $p['handed'], $p['status']['label']]);
        $this->assertSame(1, RiderSettlement::count(), 'Cancelled, kept in history');
    }
}
