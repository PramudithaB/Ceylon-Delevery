<?php

namespace Tests\Feature;

use App\Enums\ImportBatchStatus;
use App\Enums\ParcelStatus;
use App\Models\DeliveryManSettlement;
use App\Models\Parcel;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockImportBatch;
use App\Models\User;
use App\Services\DashboardMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesWarehouseStock;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use CreatesWarehouseStock, RefreshDatabase;

    private User $admin;

    private User $rider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 10:00:00');
        $this->admin = User::factory()->admin()->create();
        $this->rider = User::factory()->create(['name' => 'Kasun']);
    }

    private function parcel(string $created, ParcelStatus $status = ParcelStatus::Created, ?string $delivered = null, string $total = '2240.00'): Parcel
    {
        $p = Parcel::factory()->create(['total_amount' => $total, 'created_by' => $this->admin->id]);
        $p->forceFill([
            'status' => $status, 'created_at' => $created, 'updated_at' => $delivered ?? $created,
            'delivered_at' => $delivered, 'assigned_to' => $delivered ? $this->rider->id : null,
        ])->save();

        return $p;
    }

    private function payment(Parcel $parcel, string $amount, string $at, bool $byRider = true): Payment
    {
        return Payment::create([
            'parcel_id' => $parcel->id, 'amount' => $amount, 'method' => 'cod', 'idempotency_key' => (string) Str::uuid(),
            'collected_by' => $byRider ? $this->rider->id : null, 'recorded_by' => $this->admin->id, 'received_at' => $at,
        ]);
    }

    public function test_kpis_compare_the_period_with_the_one_before(): void
    {
        // This 7-day period: 8–14 Dec. Previous: 1–7 Dec.
        $a = $this->parcel('2026-12-13 09:00', ParcelStatus::Delivered, '2026-12-14 08:00', '1000.10');
        $b = $this->parcel('2026-12-12 09:00', ParcelStatus::Delivered, '2026-12-13 08:00', '2000.20');
        $this->parcel('2026-12-10 09:00', ParcelStatus::ReturnedToWarehouse, '2026-12-11 09:00');
        $this->parcel('2026-12-14 09:30');
        $old = $this->parcel('2026-12-03 09:00', ParcelStatus::Delivered, '2026-12-04 09:00', '500.00');
        $this->parcel('2026-11-01 09:00');

        $this->payment($a, '1000.10', '2026-12-14 08:00');
        $this->payment($b, '2000.20', '2026-12-13 08:00', byRider: false);
        $this->payment($old, '500.00', '2026-12-04 09:00');

        $k = app(DashboardMetrics::class)->for(7)['kpis'];

        $this->assertSame(['value' => 4, 'previous' => 1], $k['parcels']);
        $this->assertSame(['value' => 2, 'previous' => 1], $k['delivered']);
        $this->assertSame(66.7, $k['success_rate']);
        $this->assertSame(['value' => '3000.30', 'previous' => '500.00'], $k['sales']);
        $this->assertSame(['value' => '3000.30', 'previous' => '500.00'], $k['collected']);
        // Rider cash not handed in: both rider payments, whatever the period.
        $this->assertSame(['value' => '1500.10', 'riders' => 1], $k['cash_with_riders']);
    }

    public function test_daily_trend_has_a_point_for_every_day(): void
    {
        $p = $this->parcel('2026-12-14 09:00', ParcelStatus::Delivered, '2026-12-14 11:00');
        // Days are Sri Lanka days (UTC+5:30): the 7 days start at 2026-12-07 18:30 UTC.
        $this->parcel('2026-12-07 19:00'); // 8 Dec, 00:30 in Sri Lanka: inside
        $this->parcel('2026-12-07 18:00'); // 7 Dec, 23:30 in Sri Lanka: outside the 7 days
        $this->payment($p, '99.95', '2026-12-14 11:00');

        $t = app(DashboardMetrics::class)->for(7)['trend'];

        $this->assertSame('2026-12-08', $t['dates'][0]);
        $this->assertSame('2026-12-14', $t['dates'][6]);
        $this->assertSame([1, 0, 0, 0, 0, 0, 1], $t['created']);
        $this->assertSame([0, 0, 0, 0, 0, 0, 1], $t['delivered']);
        $this->assertSame('99.95', $t['collected'][6]);
        $this->assertSame('0.00', $t['collected'][0]);
        $this->assertCount(30, app(DashboardMetrics::class)->for(30)['trend']['dates']);
        $this->assertCount(30, app(DashboardMetrics::class)->for(12345)['trend']['dates'], 'Unknown ranges fall back to 30 days');
    }

    public function test_attention_items_include_uploads_waiting_for_label_printing(): void
    {
        $pesto = Product::factory()->create(['name' => 'PESTO']);
        $this->stockUp($pesto, 4);
        $this->stockUp($pesto, 6, 'saved_pending_print');
        StockImportBatch::query()->latest('id')->first()->update(['status' => ImportBatchStatus::PendingPrint]);

        User::factory()->create(['status' => User::STATUS_PENDING]);
        DeliveryManSettlement::create(['reference' => 'SET-1', 'delivery_man_id' => $this->rider->id, 'expected_amount' => '10.00', 'declared_amount' => '10.00', 'status' => 'submitted']);
        $this->parcel('2026-12-14 08:00', ParcelStatus::AtWarehouse);

        $m = app(DashboardMetrics::class)->for(30);

        $this->assertArrayNotHasKey('stock', $m, 'No stock figures on the dashboard');
        $this->assertSame(
            ['Registration requests' => 1, 'Parcels waiting to be assigned' => 1, 'Settlements to verify' => 1, 'Uploads waiting for label printing' => 1],
            collect($m['attention'])->pluck('count', 'label')->all(),
        );
        $this->assertSame([['status' => 'at_warehouse', 'label' => 'At Warehouse', 'color' => 'info', 'count' => 1]], $m['statusMix']);
    }

    public function test_top_delivery_men_ranks_deliveries_in_the_period(): void
    {
        $this->parcel('2026-12-13 09:00', ParcelStatus::Delivered, '2026-12-14 08:00');
        $this->parcel('2026-12-12 09:00', ParcelStatus::Delivered, '2026-12-13 08:00');
        $this->parcel('2026-10-01 09:00', ParcelStatus::Delivered, '2026-10-02 08:00');

        $this->assertSame([['name' => 'Kasun', 'delivered' => 2]], app(DashboardMetrics::class)->for(7)['topDeliveryMen']);
    }

    public function test_dashboard_page_renders_figures_and_chart_data(): void
    {
        $p = $this->parcel('2026-12-14 09:00', ParcelStatus::Delivered, '2026-12-14 11:00', '1890.50');
        $this->payment($p, '1890.50', '2026-12-14 11:00');

        $res = $this->actingAs($this->admin)->get(route('admin.dashboard', ['period' => 'custom', 'from' => '2026-12-08', 'to' => '2026-12-14']))->assertOk();

        $res->assertSee('id="dashboard-data"', false)
            ->assertSee('data-chart="parcels"', false)
            ->assertSee('data-chart="collected"', false)
            ->assertSee('Rs 1,890.50')
            ->assertSee('Order deliveries')
            ->assertSee('Total Successfully Delivered Parcels')
            ->assertSee('Total Delivered COD Amount (LKR)')
            ->assertDontSee('Delivery success')
            ->assertDontSee('Delivered vs returned')
            ->assertDontSee('Delivered sales')
            ->assertDontSee('Cash with delivery men')
            ->assertDontSee('Nothing outstanding')
            ->assertDontSee('vs previous')
            ->assertDontSee('kpi-card', false)
            ->assertSee('aria-current="true"', false);

        $json = json_decode(Str::between($res->getContent(), '<script type="application/json" id="dashboard-data">', '</script>'), true);
        $this->assertSame(['trend', 'statusMix'], array_keys($json));
        $this->assertSame('1890.50', $json['trend']['collected'][6]);
    }

    public function test_empty_dashboard_shows_friendly_states_without_errors(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('No parcels in this period.')
            ->assertSee('No payments recorded in this period.')
            ->assertSee('All caught up.')
            ->assertDontSee('data-chart="parcels"', false);
    }

    public function test_dashboard_has_no_stock_cards_and_offers_quick_actions(): void
    {
        $this->stockUp(Product::factory()->create(['name' => 'PESTO']), 3);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Stock by product')
            ->assertDontSee('Bottles by stage')
            ->assertDontSee('low stock')
            ->assertDontSee('data-chart="stock"', false)
            ->assertSee(route('admin.order-entry.create'), false)
            ->assertSee(route('admin.warehouse.index'), false);
    }

    public function test_only_admins_see_the_dashboard(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($this->rider)->get(route('admin.dashboard'))->assertForbidden();
    }
}
