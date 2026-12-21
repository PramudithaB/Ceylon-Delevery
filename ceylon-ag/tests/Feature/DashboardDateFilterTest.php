<?php

namespace Tests\Feature;

use App\Models\CodCollection;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\DashboardMetrics;
use App\Support\Filters\Period;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/**
 * The date filter on the Admin dashboard. Now is Thursday 17 Dec 2026, 15:30 in Sri Lanka
 * (10:00 UTC), so: yesterday = 16 Dec, this week = 14–17 Dec, this month = 1–17 Dec,
 * last month = November. Times below are UTC; Sri Lanka is UTC+5:30.
 */
class DashboardDateFilterTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    /** @var array<string, StockUnit> */
    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 10:00:00');
        $this->admin = User::factory()->admin()->create();

        $units = $this->shipOrders(array_map(fn ($cod) => $this->orderRow(['cod_amount' => $cod]),
            ['1000', '2000', '400', '800', '1600', '3200', '5000', '6000', '7000', '9000']), $this->admin)->values();
        $old = '2026-11-15 04:00:00';
        $set = function (int $i, string $key, array $values) use ($units, $old) {
            $units[$i]->forceFill($values + ['created_at' => $old])->save();
            $this->u[$key] = $units[$i]->fresh();
        };

        $set(0, 'today', ['status' => 'delivered', 'delivered_at' => '2026-12-17 08:00:00', 'created_at' => '2026-12-15 04:00:00']); // 13:30 today
        $set(1, 'late_yesterday', ['status' => 'delivered', 'delivered_at' => '2026-12-16 18:29:59']); // 23:59:59 on the 16th
        $set(2, 'midnight', ['status' => 'delivered', 'delivered_at' => '2026-12-16 18:30:00']); // 00:00:00 on the 17th
        $set(3, 'monday', ['status' => 'delivered', 'delivered_at' => '2026-12-14 03:00:00']);
        $set(4, 'early_month', ['status' => 'delivered', 'delivered_at' => '2026-12-02 05:00:00']);
        $set(5, 'end_november', ['status' => 'delivered', 'delivered_at' => '2026-11-30 18:29:00']); // 23:59 on 30 Nov
        $set(6, 'returned', ['status' => 'returned', 'returned_at' => '2026-12-17 05:00:00']);
        $set(7, 'rescheduled', ['status' => 'rescheduled', 'rescheduled_at' => '2026-12-16 07:00:00']);
        $set(8, 'shipped_today', ['status' => 'shipping', 'shipped_at' => '2026-12-17 04:00:00']);
        $set(9, 'shipped_november', ['status' => 'shipping', 'shipped_at' => '2026-11-20 04:00:00']);

        // Today's parcel was paid in cash to the rider: the only collected COD.
        $a = $this->u['today'];
        CodCollection::create([
            'stock_unit_id' => $a->id, 'rider_id' => $a->rider_id, 'expected_amount' => '1000.00', 'collected_amount' => '1000.00',
            'difference' => '0.00', 'payment_method' => 'cash', 'status' => 'collected', 'active_key' => $a->id,
            'recorded_by' => $this->admin->id, 'collected_at' => '2026-12-17 08:05:00',
        ]);
    }

    private function orders(array $query): array
    {
        return $this->actingAs($this->admin)->get(route('admin.dashboard', $query))->assertOk()->viewData('orders');
    }

    private function pick(array $o): array
    {
        return [$o['delivered'], $o['delivered_cod'], $o['returned'], $o['rescheduled'], $o['shipping']];
    }

    public function test_each_preset_counts_by_the_date_of_each_event(): void
    {
        // [delivered, delivered COD, returned, rescheduled, sent out and still shipping]
        $this->assertSame([2, '1400.00', 1, 0, 1], $this->pick($this->orders(['period' => 'today'])), 'Today includes a delivery at 00:00:00');
        $this->assertSame([1, '2000.00', 0, 1, 0], $this->pick($this->orders(['period' => 'yesterday'])), 'Yesterday includes 23:59:59');
        $this->assertSame([4, '4200.00', 1, 1, 1], $this->pick($this->orders(['period' => 'week'])));
        $this->assertSame([5, '5800.00', 1, 1, 1], $this->pick($this->orders(['period' => 'month'])));
        $this->assertSame([1, '3200.00', 0, 0, 1], $this->pick($this->orders(['period' => 'last_month'])), 'Last month includes 23:59 on its last day');
        $this->assertSame([2, '4800.00', 0, 0, 0], $this->pick($this->orders(['period' => 'custom', 'from' => '2026-11-30', 'to' => '2026-12-02'])), 'Start and end days are included');
        $this->assertSame([1, '2000.00', 0, 1, 0], $this->pick($this->orders(['period' => 'custom', 'from' => '2026-12-16', 'to' => '2026-12-16'])));

        // Out with riders now, whenever sent: shown next to In Shipping for every range.
        $this->assertSame(2, $this->orders(['period' => 'yesterday'])['shipping_now']);
    }

    public function test_returned_and_rescheduled_parcels_are_never_delivered_income(): void
    {
        $all = $this->orders(['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-12-17']);

        $this->assertSame(6, $all['delivered']);
        // 1000 + 2000 + 400 + 800 + 1600 + 3200: not the 5000 returned or 6000 rescheduled parcel.
        $this->assertSame('9000.00', $all['delivered_cod']);
        // The same as the database's own delivered records.
        $this->assertSame(StockUnit::where('status', 'delivered')->count(), $all['delivered']);
        $this->assertSame(Money::fromCents(Money::toCents(number_format((float) StockUnit::where('status', 'delivered')->sum('cod_amount'), 2, '.', ''))), $all['delivered_cod']);
    }

    public function test_charts_attention_and_top_riders_use_the_same_range_as_the_cards(): void
    {
        $res = $this->actingAs($this->admin)->get(route('admin.dashboard', ['period' => 'week']))->assertOk();
        $json = json_decode(Str::between($res->getContent(), '<script type="application/json" id="dashboard-data">', '</script>'), true);
        $t = $json['trend'];

        $this->assertSame(['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17'], $t['dates']);
        $this->assertSame([1, 0, 1, 2], $t['delivered'], 'Delivered by delivery date (late on the 16th stays on the 16th)');
        $this->assertSame([0, 1, 0, 0], $t['created'], 'Created by creation date');
        $this->assertSame(['0.00', '0.00', '0.00', '1000.00'], $t['collected']);
        $this->assertSame($res->viewData('orders')['delivered'], array_sum($t['delivered']), 'Chart and card agree');

        $m = $res->viewData('m');
        $this->assertSame('1000.00', $m['kpis']['collected']['value']);
        $this->assertSame(4, $m['topDeliveryMen'][0]['delivered']);
        // Delivered this week with COD not collected: the 16th (late), midnight and Monday parcels.
        $this->assertSame(3, collect($m['attention'])->firstWhere('label', 'Delivered in this period, COD not collected')['count']);

        $today = app(DashboardMetrics::class)->forRange(Period::make('today')->from, Period::make('today')->to);
        $this->assertSame([2], $today['trend']['delivered']);
        $this->assertSame(1, collect($today['attention'])->firstWhere('label', 'Delivered in this period, COD not collected')['count'], 'Only the midnight parcel');
    }

    public function test_today_is_the_default_and_the_choice_is_remembered(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('period', fn (Period $p) => $p->preset === 'today')
            ->assertSee('id="dashboard-data"', false)
            ->assertSeeInOrder(['id="dashboard-dates"', 'Order deliveries', 'Parcels per day'], false)
            ->assertDontSee('dash-reset', false);

        $this->get(route('admin.dashboard', ['period' => 'month']))->assertOk()
            ->assertSee(route('admin.delivered.index', ['from' => '2026-12-01', 'to' => '2026-12-17']))
            ->assertSee('dash-reset', false);

        // Refreshing or coming back to the dashboard keeps This month.
        $this->get(route('admin.dashboard'))->assertViewHas('period', fn (Period $p) => $p->preset === 'month');
        // Reset goes back to Today.
        $this->get(route('admin.dashboard', ['period' => 'today']));
        $this->get(route('admin.dashboard'))->assertViewHas('period', fn (Period $p) => $p->preset === 'today');
    }

    public function test_custom_dates_are_validated(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard', ['period' => 'week']));

        $bad = [
            'end before start' => [['from' => '2026-12-10', 'to' => '2026-12-09'], 'to'],
            'missing end' => [['from' => '2026-12-10'], 'to'],
            'not a date' => [['from' => 'garbage', 'to' => '2026-12-09'], 'from'],
            'future start' => [['from' => '2026-12-20', 'to' => '2026-12-21'], 'from'],
            'too long' => [['from' => '2025-01-01', 'to' => '2026-12-17'], 'to'],
            'unknown preset' => [['period' => 'forever'], 'period'],
        ];
        foreach ($bad as $case => [$query, $field]) {
            $this->get(route('admin.dashboard', $query + ['period' => 'custom']))
                ->assertRedirect(route('admin.dashboard', ['period' => 'week']))
                ->assertSessionHasErrors($field);
        }

        $this->get(route('admin.dashboard', ['period' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-09']));
        $this->followingRedirects()->get(route('admin.dashboard', ['period' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-09']))
            ->assertOk()->assertSee('The end date cannot be before the start date.')->assertSee('is-invalid', false);
    }
}
