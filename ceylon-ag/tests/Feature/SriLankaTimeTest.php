<?php

namespace Tests\Feature;

use App\Models\StockUnit;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Times are stored in UTC; days, filters, displays and date codes follow Sri Lanka time (UTC+5:30). */
class SriLankaTimeTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    public function test_the_sri_lanka_day_starts_at_18_30_utc(): void
    {
        $this->travelTo('2026-12-16 18:45:00'); // 17 Dec, 00:15 in Sri Lanka
        $this->assertSame('2026-12-17', LocalTime::date());
        $this->assertSame('2026-12-16 18:30:00', LocalTime::today()->format('Y-m-d H:i:s'));
        $this->assertSame('20261217', LocalTime::dayCode());
        $this->assertSame('17 Dec 2026, 00:15', now()->local()->format('d M Y, H:i'));
    }

    public function test_today_counts_filters_and_waybill_dates_use_sri_lanka_days(): void
    {
        $admin = User::factory()->admin()->create();

        $this->travelTo('2026-12-16 18:00:00'); // 16 Dec, 23:30 in Sri Lanka
        $late = $this->shipOrders([$this->orderRow(['order_number' => 'LATE'])], $admin)->first();
        $this->travelTo('2026-12-16 19:00:00'); // 17 Dec, 00:30 in Sri Lanka
        $early = $this->shipOrders([$this->orderRow(['order_number' => 'EARLY'])], $admin)->first();

        $this->assertStringStartsWith('WAY-20261216-', $late->waybill_code);
        $this->assertStringStartsWith('WAY-20261217-', $early->waybill_code, 'Waybill date is the Sri Lanka date');

        $this->travelTo('2026-12-17 09:00:00');
        $this->actingAs($admin);
        $this->assertSame(1, $this->get(route('admin.shipping.index'))->viewData('today'), 'Moved to Shipping today');
        $this->assertSame(1, $this->get(route('admin.assignments.index'))->viewData('totals')['assigned_today']);
        $this->assertSame(['EARLY'], $this->get(route('admin.shipping.index', ['from' => '2026-12-17', 'to' => '2026-12-17']))->viewData('units')->pluck('order_number')->all());
        $this->assertSame(['LATE'], $this->get(route('admin.shipping.index', ['from' => '2026-12-16', 'to' => '2026-12-16']))->viewData('units')->pluck('order_number')->all());

        $this->get(route('admin.shipping.index'))->assertSee('17 Dec 2026, 00:30')->assertSee('16 Dec 2026, 23:30');
        $this->assertSame(1, $this->actingAs($this->rider())->get(route('delivery.dashboard'))->viewData('today')['assigned']);
        $this->assertSame(2, StockUnit::count());
    }
}
