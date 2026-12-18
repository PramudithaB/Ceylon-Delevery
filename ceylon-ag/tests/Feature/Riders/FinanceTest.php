<?php

namespace Tests\Feature\Riders;

use App\Enums\CollectionStatus;
use App\Models\AuditLog;
use App\Models\CodCollection;
use App\Models\RiderAdjustment;
use App\Models\RiderSettlement;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\Finance\FinanceCalculator;
use App\Services\Finance\FinanceReports;
use App\Services\Orders\ShippingService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Finance rules: expected vs collected vs settled, verification, differences, settlements, reports. */
class FinanceTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 09:00:00');
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    private function deliver(StockUnit $unit, string $amount, string $method = 'cash', ?string $ref = null): void
    {
        $this->actingAs($this->rider())->post(route('delivery.parcels.deliver', $unit), array_filter(['amount' => $amount, 'payment_method' => $method, 'payment_reference' => $ref]))
            ->assertSessionHasNoErrors();
    }

    private function balance(): string
    {
        return Money::fromCents(app(FinanceCalculator::class)->riderBalance($this->rider()->id));
    }

    /** 1000 cash, 2000 LankaQR, 3000 returned, 4000 rescheduled, 500 delivered by an Admin with nothing recorded. */
    private function scenario(): array
    {
        [$cash, $qr, $ret, $res, $office] = $this->shipOrders(array_map(fn ($cod) => $this->orderRow(['cod_amount' => $cod]), ['1000', '2000', '3000', '4000', '500']), $this->admin)->all();
        $this->deliver($cash, '1000');
        $this->deliver($qr, '2000', 'lankaqr', 'QR-1');
        $this->actingAs($this->rider())->post(route('delivery.parcels.return', $ret));
        $this->post(route('delivery.parcels.reschedule', $res));
        app(ShippingService::class)->markDelivered([$office->id], $this->admin);

        return compact('cash', 'qr', 'ret', 'res', 'office');
    }

    public function test_overview_keeps_expected_collected_and_settled_apart(): void
    {
        $p = $this->scenario();
        $o = app(FinanceCalculator::class)->overview();

        $this->assertSame(3, $o['delivered_count']);
        $this->assertSame('3500.00', $o['expected'], 'Returned and rescheduled COD is never expected');
        $this->assertSame('1000.00', $o['collected'], 'LankaQR is not collected until verified');
        $this->assertSame('2500.00', $o['outstanding'], 'QR waiting + the office-delivered parcel');
        $this->assertSame('2000.00', $o['pending_verification']);
        $this->assertSame('1000.00', $o['due_from_riders']);
        $this->assertSame('1000.00', $this->balance());

        $this->actingAs($this->admin)->post(route('admin.finance.collections.verify', CodCollection::where('stock_unit_id', $p['qr']->id)->sole()))->assertSessionHas('status');
        $o = app(FinanceCalculator::class)->overview();
        $this->assertSame(['3000.00', '1000.00', '2000.00', '1000.00'], [$o['collected'], $o['cash'], $o['lankaqr'], $o['due_from_riders']], 'Verified QR is collected but the rider never owes it');

        // The Admin records the office-delivered parcel's payment.
        $this->post(route('admin.finance.collections.store'), ['stock_unit_id' => $p['office']->id, 'amount' => '500', 'payment_method' => 'bank_transfer', 'payment_reference' => 'BT-9'])->assertSessionHas('status');
        $this->post(route('admin.finance.collections.store'), ['stock_unit_id' => $p['office']->id, 'amount' => '500', 'payment_method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('admin.finance.collections.store'), ['stock_unit_id' => $p['ret']->id, 'amount' => '3000', 'payment_method' => 'cash'])->assertSessionHasErrors('amount');
        $this->assertSame(3, CodCollection::count(), 'One collection per parcel; none for a returned parcel');

        // The Finance page: Actual Income (customers paid; the bank transfer waits for verification) and Collected Income apart.
        $page = $this->get(route('admin.finance.index', ['period' => 'all']))->assertOk()->assertSee('Actual Income')->assertSee('Collected Income');
        $this->assertSame(['3000.00', '0.00', '1000.00'], [$page->viewData('actualIncome'), $page->viewData('collectedIncome'), $page->viewData('outstanding')]);
        $row = $page->viewData('handoverRiders')->firstWhere('id', $this->rider()->id);
        $this->assertSame(['1000.00', '0.00', '1000.00', 'Pending'], [$row['collected'], $row['settled'], $row['balance'], $row['status']['label']], 'Only cash is the rider\'s to hand over');
    }

    public function test_rejecting_a_payment_and_voiding_keep_history(): void
    {
        $p = $this->scenario();
        $qr = CodCollection::where('stock_unit_id', $p['qr']->id)->sole();

        $this->actingAs($this->admin)->post(route('admin.finance.collections.reject', $qr))->assertSessionHasErrors('note');
        $this->post(route('admin.finance.collections.reject', $qr), ['note' => 'Not in statement'])->assertSessionHas('status');
        $this->assertSame([CollectionStatus::Rejected, null], [$qr->fresh()->status, $qr->fresh()->active_key]);
        $this->post(route('admin.finance.collections.verify', $qr))->assertSessionHasErrors('status');

        $cash = CodCollection::where('stock_unit_id', $p['cash']->id)->sole();
        $this->post(route('admin.finance.collections.void', $cash), ['reason' => 'Wrong parcel'])->assertSessionHas('status');
        $this->assertSame('0.00', $this->balance());
        $this->assertSame(2, CodCollection::count(), 'Nothing deleted');
        $this->assertTrue(AuditLog::where('action', 'cod.voided')->exists());
    }

    public function test_a_charged_shortfall_adds_to_what_the_rider_owes_and_can_be_reversed(): void
    {
        $unit = $this->shipOrders([$this->orderRow(['cod_amount' => '1500'])], $this->admin)->first();
        $this->deliver($unit, '1200');
        $c = CodCollection::sole();
        $this->assertSame('1200.00', $this->balance());

        $this->actingAs($this->admin)->post(route('admin.finance.collections.review', $c), ['decision' => 'charge'])->assertSessionHasErrors('note');
        $this->post(route('admin.finance.collections.review', $c), ['decision' => 'charge', 'note' => 'No reason given'])->assertSessionHas('status');
        $this->assertSame('1500.00', $this->balance());
        $this->post(route('admin.finance.collections.review', $c), ['decision' => 'approve'])->assertSessionHasErrors('decision');

        $adj = RiderAdjustment::sole();
        $this->post(route('admin.finance.adjustments.reverse', $adj), ['reason' => 'Customer paid office'])->assertSessionHas('status');
        $this->assertSame('1200.00', $this->balance());
        $this->post(route('admin.finance.adjustments.reverse', $adj), ['reason' => 'Again'])->assertSessionHasErrors('reason');
        $this->assertSame(2, RiderAdjustment::count());

        $this->post(route('admin.finance.adjustments.store'), ['rider_id' => $this->rider()->id, 'direction' => 'credit', 'amount' => '200', 'reason' => 'Fuel'])->assertSessionHas('status');
        $this->assertSame('1000.00', $this->balance());
    }

    public function test_settlements_are_partial_confirmed_once_only_and_voidable(): void
    {
        $this->scenario(); // the rider owes 1000
        $key = (string) Str::uuid();
        $settle = fn (string $amount, ?string $k = null, bool $confirm = true) => $this->actingAs($this->admin)->post(route('admin.finance.settlements.store'),
            ['rider_id' => $this->rider()->id, 'amount' => $amount, 'payment_method' => 'cash', 'received_at' => '2026-12-17T14:30', 'confirm_difference' => $confirm ? '1' : '0', 'key' => $k ?? (string) Str::uuid()]);

        $settle('1000.01', null, false)->assertSessionHasErrors('amount');
        $this->assertSame(0, RiderSettlement::count(), 'More than owed is refused');
        $settle('600', $key, false)->assertSessionHasNoErrors()->assertRedirect(); // a partial payment is normal
        $s = RiderSettlement::sole();
        $this->assertSame(['SET-20261217-0001', '600.00', '1000.00', '400.00', $this->admin->id], [$s->reference, $s->amount, $s->balance_before, $s->balance_after, $s->received_by]);
        $settle('600', $key);
        $this->assertSame(1, RiderSettlement::count(), 'The same form sent twice is recorded once');
        $this->assertSame('400.00', $this->balance());
        $settle('400.01', null, false)->assertSessionHasErrors('amount');

        $this->get(route('admin.finance.settlements.show', $s))->assertOk()->assertSee('SET-20261217-0001')->assertSee('Rs 400.00');
        $pdf = $this->get(route('admin.finance.settlements.pdf', $s))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $pdf->streamedContent());

        $this->post(route('admin.finance.settlements.void', $s), ['reason' => 'Counted wrong'])->assertSessionHas('status');
        $this->assertSame('1000.00', $this->balance());
        $this->assertSame(1, RiderSettlement::count(), 'Voided, not deleted');
        $this->assertSame('0.00', app(FinanceCalculator::class)->overview()['settled']);

        $this->actingAs($this->rider())->get(route('delivery.money'))->assertOk()->assertSee('SET-20261217-0001')->assertSee('Cancelled');
    }

    public function test_reports_and_csv_export(): void
    {
        $this->scenario();
        $this->actingAs($this->admin);

        foreach (array_keys(FinanceReports::TYPES) as $type) {
            $this->get(route('admin.finance.reports', ['type' => $type, 'period' => 'all']))->assertOk();
        }
        $riders = $this->get(route('admin.finance.reports', ['type' => 'riders', 'period' => 'all']))->viewData('rows');
        $this->assertSame(['Ravi Rider', 3, 350000, 100000, 0, 1, 1, 100000], [$riders[0][0], $riders[0][2], $riders[0][3], $riders[0][4], $riders[0][5], $riders[0][6], $riders[0][7], $riders[0][8]]);

        $csv = $this->get(route('admin.finance.reports.export', ['type' => 'uncollected', 'period' => 'all']))->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertStringStartsWith('"Item ID","Order Number"', $lines[0]);
        $this->assertCount(3, $lines, 'Header + QR waiting + office-delivered parcel');
        $this->assertStringContainsString('500.00', $csv);

        $summary = $this->get(route('admin.finance.reports.export', ['type' => 'summary', 'group' => 'month', 'period' => 'all']))->streamedContent();
        $this->assertStringContainsString('2026-12,3,3500.00,1,1000.00,2000.00,0.00', $summary);
    }
}
