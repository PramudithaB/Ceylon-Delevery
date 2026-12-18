<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** The shared filter bar sits at the top of every list page and its presets carry real filters. */
class FilterBarTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    public function test_every_list_page_has_the_filter_bar_first(): void
    {
        $this->travelTo('2026-12-18 04:30:00');
        $admin = User::factory()->admin()->create();
        $this->enterOrders(2, $admin);

        foreach ([
            'admin.warehouse.index', 'admin.shipping.index', 'admin.returned.index', 'admin.rescheduled.index', 'admin.delivered.index',
            'admin.assignments.index', 'admin.riders.index', 'admin.bulk-history.index', 'admin.stock-imports.index', 'admin.parcels.index',
            'admin.finance.index', 'admin.finance.collections.index', 'admin.finance.reports', 'admin.reconciliation.index', 'admin.api-syncs.index',
        ] as $route) {
            $html = $this->actingAs($admin)->get(route($route))->assertOk()->getContent();
            $main = substr($html, strpos($html, '<main class="admin-content">'));
            $this->assertStringContainsString('data-filter-bar', $main, $route);
            // Nothing but tabs comes before the filter bar: no cards or tables.
            $before = substr($main, 0, strpos($main, 'data-filter-bar'));
            $this->assertStringNotContainsString('<table', $before, $route);
            $this->assertStringNotContainsString('stat-card', $before, $route);
        }

        $this->actingAs($this->rider())->get(route('delivery.parcels.index'))->assertOk()->assertSee('data-filter-bar', false);
        $this->actingAs($this->rider())->get(route('delivery.money'))->assertOk()->assertSee('data-filter-bar', false);
    }

    public function test_presets_keep_other_filters_and_bad_dates_are_ignored(): void
    {
        $this->travelTo('2026-12-18 04:30:00'); // 10:00, 18 Dec in Sri Lanka
        $admin = User::factory()->admin()->create();

        // Range pages: "Yesterday" fills both dates and keeps the search.
        $page = $this->actingAs($admin)->get(route('admin.warehouse.index', ['q' => 'ORD', 'page' => 2]))->assertOk();
        $page->assertSee(e(route('admin.warehouse.index', ['q' => 'ORD', 'from' => '2026-12-17', 'to' => '2026-12-17'])), false);
        $page->assertDontSee('page=2', false);

        // Period pages: presets set ?period= and keep the rider.
        $this->get(route('admin.finance.index', ['rider' => 5]))->assertOk()
            ->assertSee(e(route('admin.finance.index', ['rider' => 5, 'period' => 'last_month'])), false);

        // The current preset is marked, and Clear filters appears only when something is filtered.
        $week = $this->get(route('admin.finance.index', ['period' => 'week']))->assertSee('Clear filters')->getContent();
        $this->assertMatchesRegularExpression('/aria-current="true"\s*>This week</', $week);
        $this->get(route('admin.riders.index'))->assertDontSee('Clear filters');

        $this->get(route('admin.assignments.index', ['from' => '2026-13-45']))->assertSessionHasErrors();
    }

    public function test_messages_show_as_toasts_and_confirmations_use_the_dialog(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->withSession(['status' => 'Saved it.'])->get(route('admin.riders.index'))
            ->assertSee('data-toast', false)->assertSee('Saved it.')->assertSee('id="ui-confirm"', false);

        foreach (glob(resource_path('views/**/*.blade.php')) + glob(resource_path('views/*/*/*.blade.php')) + glob(resource_path('views/*/*/*/*.blade.php')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/return confirm\(|\balert\(/', file_get_contents($file), $file);
        }
    }
}
