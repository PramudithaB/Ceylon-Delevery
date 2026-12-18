<?php

namespace Tests\Feature\Riders;

use App\Models\AuditLog;
use App\Models\RiderSettlement;
use App\Models\User;
use App\Services\Finance\FinanceCalculator;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/**
 * Rider Payment on the Finance page: Admin picks a rider, sees what is due, enters what was
 * physically received and saves. Actual Income (from customers) and Collected Income (received
 * by the company, the main income) stay separate; cancelling a payment reverses it.
 */
class RiderHandoverTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 09:00:00'); // 14:30 in Sri Lanka
        $this->admin = User::factory()->admin()->create(['name' => 'Asha Admin']);
    }

    /** The rider delivers two parcels and collects Rs 50,000 cash from the customers. */
    private function riderCollects50000(): void
    {
        foreach ($this->shipOrders([$this->orderRow(['cod_amount' => '30000']), $this->orderRow(['cod_amount' => '20000'])], $this->admin) as $unit) {
            $this->actingAs($this->rider())->post(route('delivery.parcels.deliver', $unit), ['amount' => $unit->cod_amount, 'payment_method' => 'cash'])
                ->assertSessionHasNoErrors();
        }
    }

    private function owes(): string
    {
        return Money::fromCents(app(FinanceCalculator::class)->riderBalance($this->rider()->id));
    }

    private function pay(string $amount, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post(route('admin.finance.settlements.store'), array_merge([
            'rider_id' => $this->rider()->id, 'amount' => $amount, 'payment_method' => 'cash',
            'received_on' => '2026-12-17', 'key' => (string) Str::uuid(),
        ], $extra));
    }

    private function finance(array $query = [])
    {
        return $this->actingAs($this->admin)->get(route('admin.finance.index', $query))->assertOk();
    }

    private function riderRow($page): array
    {
        return $page->viewData('handoverRiders')->firstWhere('id', $this->rider()->id);
    }

    public function test_partial_then_full_payment(): void
    {
        $this->riderCollects50000();

        // 1. Select the rider: their outstanding balance and status. The amount is never filled in.
        $page = $this->finance();
        $row = $this->riderRow($page);
        $this->assertSame(['50000.00', '0.00', '50000.00', 'Pending'], [$row['collected'], $row['settled'], $row['balance'], $row['status']['label']]);
        $picked = $this->finance(['rider' => $this->rider()->id])->assertSee('Rider Payment')->assertSee('Confirm Handover')->assertSee('data-due="50000.00"', false);
        $this->assertSame(['50000.00', '0.00', '50000.00', 2], [$picked->viewData('payment')['delivered_cod'], $picked->viewData('payment')['handed'], $picked->viewData('payment')['due'], $picked->viewData('payment')['delivered']]);
        $this->assertDoesNotMatchRegularExpression('/name="amount"[^>]*value="\d/', $picked->getContent());
        $this->assertSame('50000.00', $page->viewData('actualIncome'));
        $this->assertSame('0.00', $page->viewData('collectedIncome'));

        // 2. A partial payment of 30,000 needs no extra confirmation.
        $this->pay('30000', ['remarks' => 'First part'])->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.finance.index', ['rider' => $this->rider()->id]).'#rider-payment')
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Total still owed: Rs 20,000.00'));
        $first = RiderSettlement::sole();
        $this->assertSame(['30000.00', '50000.00', '20000.00', $this->admin->id], [$first->amount, $first->balance_before, $first->balance_after, $first->received_by]);

        // 3-4. Collected Income rises by exactly what Admin received; the rider still owes 20,000.
        $page = $this->finance();
        $this->assertSame('30000.00', $page->viewData('collectedIncome'));
        $this->assertSame('50000.00', $page->viewData('actualIncome'), '6. Actual Income does not change with handovers');
        $this->assertSame(['20000.00', 'Partially Paid'], [$this->riderRow($page)['balance'], $this->riderRow($page)['status']['label']]);
        $this->assertSame('20000.00', $this->owes());

        // 5. The remaining 20,000 the next day: Fully Paid.
        $this->travel(1)->days();
        $this->pay('20000', ['received_on' => '2026-12-18', 'payment_method' => 'bank_transfer', 'payment_reference' => 'BOC-77'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $this->owes());
        $this->assertSame('Fully Paid', $this->riderRow($this->finance())['status']['label']);
        $this->assertSame(['Partially Paid', 'Fully Paid'], RiderSettlement::orderBy('id')->get()->map(fn ($s) => $s->paymentStatus()['label'])->all());
        $this->assertSame('30000.00', $first->fresh()->amount, 'Earlier payments are never overwritten');

        // The same reference twice is refused; more than owed is refused.
        $this->pay('1', ['payment_method' => 'bank_transfer', 'payment_reference' => 'BOC-77', 'confirm_difference' => '1', 'received_on' => '2026-12-18'])->assertSessionHasErrors('payment_reference');
        $this->pay('100', ['received_on' => '2026-12-18'])->assertSessionHasErrors('amount');
        $this->pay('100', ['received_on' => '2026-12-19'])->assertSessionHasErrors('received_on');
        $this->assertSame(2, RiderSettlement::count());

        // History rows: COD collected up to then, amount, remaining, method, status, recorded by.
        $history = $this->finance(['period' => 'all']);
        $history->assertSee('Asha Admin')->assertSee('BOC-77')->assertSee('Partially Paid')->assertSee('Fully Paid');
        $this->assertSame([5000000, 5000000], array_values($history->viewData('collectedUpTo')));
    }

    public function test_daily_income_and_date_filters_use_the_handover_date(): void
    {
        $this->riderCollects50000(); // collected today, 17 Dec
        $this->pay('10000', ['received_on' => '2026-12-16']); // recorded today, dated yesterday
        $this->pay('15000'); // today

        // 7. The main daily income is the confirmed handovers on that date.
        $today = $this->finance(); // Today is the default
        $this->assertSame(['15000.00', '50000.00'], [$today->viewData('collectedIncome'), $today->viewData('actualIncome')]);
        $this->assertSame(['15000.00'], $today->viewData('transactions')->pluck('amount')->all());

        // 8. Every preset and a custom range.
        $yesterday = $this->finance(['period' => 'yesterday']);
        $this->assertSame(['10000.00', '0.00'], [$yesterday->viewData('collectedIncome'), $yesterday->viewData('actualIncome')]);
        $this->assertCount(2, $this->finance(['period' => 'week'])->viewData('transactions'));
        $this->assertCount(2, $this->finance(['period' => 'month'])->viewData('transactions'));
        $this->assertCount(0, $this->finance(['period' => 'last_month'])->viewData('transactions'));
        $custom = $this->finance(['period' => 'custom', 'from' => '2026-12-16', 'to' => '2026-12-16']);
        $this->assertSame('10000.00', $custom->viewData('collectedIncome'));
        $this->assertSame('25000.00', $this->finance(['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-17'])->viewData('collectedIncome'));

        // Combined with rider, status and search filters; the old list address leads here.
        $this->assertCount(2, $this->finance(['period' => 'all', 'rider' => $this->rider()->id, 'status' => 'received'])->viewData('transactions'));
        $this->assertCount(2, $this->finance(['period' => 'all', 'q' => 'Ravi'])->viewData('transactions'));
        $this->assertCount(0, $this->finance(['period' => 'all', 'status' => 'voided'])->viewData('transactions'));
        $this->get(route('admin.finance.settlements.index', ['period' => 'all']))->assertRedirect(route('admin.finance.index', ['period' => 'all']).'#history');

        // The rider's own money page follows the dates too.
        $mine = $this->actingAs($this->rider())->get(route('delivery.money', ['period' => 'yesterday']))->assertOk();
        $this->assertSame(['0.00', '10000.00'], [$mine->viewData('periodCollected'), $mine->viewData('periodHanded')]);
    }

    public function test_cancelling_a_payment_reverses_it_and_keeps_the_history(): void
    {
        $this->riderCollects50000();
        $this->pay('30000');
        $this->pay('5000');
        [$a, $b] = RiderSettlement::orderBy('id')->get()->all();
        $this->assertSame('15000.00', $this->owes());

        $this->post(route('admin.finance.settlements.void', $a), [])->assertSessionHasErrors('reason');
        $this->post(route('admin.finance.settlements.void', $a), ['reason' => 'Wrong rider'])->assertSessionHas('status');

        // 10. The balance and Collected Income are recalculated; the record stays, marked Cancelled.
        $this->assertSame('45000.00', $this->owes());
        $page = $this->finance(['period' => 'all']);
        $this->assertSame('5000.00', $page->viewData('collectedIncome'));
        $this->assertSame('Partially Paid', $this->riderRow($page)['status']['label']);
        $page->assertSee('Cancelled');
        $a->refresh();
        $this->assertSame([RiderSettlement::VOIDED, '30000.00', $this->admin->id, 'Wrong rider'], [$a->status, $a->amount, $a->voided_by, $a->void_reason]);
        $this->assertTrue(AuditLog::where('action', 'rider.handover_cancelled')->exists());

        // Bulk cancel: count checked, reason required, already-cancelled refused.
        $this->post(route('admin.finance.settlements.bulk-void'), ['settlements' => [$a->id, $b->id], 'expected' => 2, 'reason' => 'Again', 'confirm' => '1'])->assertSessionHasErrors('settlements');
        $this->post(route('admin.finance.settlements.bulk-void'), ['settlements' => [$b->id], 'expected' => 1, 'confirm' => '1'])->assertSessionHasErrors('reason');
        $this->post(route('admin.finance.settlements.bulk-void'), ['settlements' => [$b->id], 'expected' => 1, 'reason' => 'Counted twice', 'confirm' => '1'])->assertSessionHas('status');
        $this->assertSame('50000.00', $this->owes());
        $this->assertSame(2, RiderSettlement::count(), 'Cancelled, never removed');
        $this->assertSame('0.00', $this->finance(['period' => 'all'])->viewData('collectedIncome'));
    }

    public function test_only_admins_can_record_or_cancel_payments(): void
    {
        $this->riderCollects50000();
        $this->pay('30000');
        $s = RiderSettlement::sole();
        $other = User::factory()->create(['name' => 'Other Rider']);

        // 11. Riders (the one who owes, or another) cannot record, cancel or open Admin finance pages.
        foreach ([$this->rider(), $other] as $rider) {
            $this->pay('20000', [], $rider)->assertForbidden();
            $this->actingAs($rider)->post(route('admin.finance.settlements.void', $s), ['reason' => 'x'])->assertForbidden();
            $this->actingAs($rider)->post(route('admin.finance.settlements.bulk-void'), ['settlements' => [$s->id], 'expected' => 1, 'reason' => 'xyz', 'confirm' => '1'])->assertForbidden();
            $this->actingAs($rider)->get(route('admin.finance.index'))->assertForbidden();
            $this->actingAs($rider)->get(route('admin.finance.riders.show', $this->rider()))->assertForbidden();
        }
        $this->actingAs($other)->get(route('delivery.money', ['period' => 'all']))->assertOk()->assertDontSee($s->reference);
        $this->actingAs($this->rider())->get(route('delivery.money', ['period' => 'all']))->assertOk()->assertSee($s->reference)->assertSee('Partially Paid')->assertDontSee('Save Payment');

        auth()->logout();
        $this->post(route('admin.finance.settlements.store'), ['rider_id' => $this->rider()->id, 'amount' => '1'])->assertRedirect(route('login'));
        $this->assertSame(1, RiderSettlement::count());
        $this->assertSame('20000.00', $this->owes());

        // Only active, approved Delivery Men are offered; an Admin can never be the rider.
        $deactivated = User::factory()->create(['name' => 'Gone Rider', 'is_active' => false]);
        $names = $this->finance()->viewData('handoverRiders')->pluck('name')->all();
        $this->assertContains('Other Rider', $names);
        $this->assertNotContains('Gone Rider', $names);
        $this->assertNotContains('Asha Admin', $names);
        $this->pay('1', ['rider_id' => $this->admin->id])->assertSessionHasErrors('rider_id');
        $this->assertNotNull($deactivated);
    }
}
