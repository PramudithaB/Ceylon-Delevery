<?php

namespace Tests\Feature;

use App\Http\Controllers\Public\TrackingController;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Customers track parcels on the public homepage by Order ID or Waybill ID, without logging in. */
class PublicTrackingTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 04:30:00'); // 10:00 in Sri Lanka
        $this->admin = User::factory()->admin()->create(['name' => 'Secret Admin Name']);
        RateLimiter::clear('track-miss:'.sha1('127.0.0.1'));
        RateLimiter::clear('track-found:'.sha1('127.0.0.1'));
    }

    private function order(array $row = [], bool $confirm = true): StockUnit
    {
        $this->enterOrders([$this->orderRow(['customer_name' => 'Nimali Perera', 'address' => '42 Lotus Lane, Kandy', 'phone' => '0712345678',
            'cod_amount' => '4321.50', 'remarks' => 'Fragile: call first', ...$row])], $this->admin, confirm: $confirm);

        return StockUnit::latest('id')->first();
    }

    private function track(string $id)
    {
        auth()->logout();

        return $this->getJson(route('tracking.show', ['id' => $id]));
    }

    private function ship(StockUnit $unit): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.warehouse.ship'), ['code' => $unit->barcode, 'rider_id' => $this->rider()->id])->assertJsonPath('ok', true);
    }

    private function outcome(StockUnit $unit, string $mode): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.shipping.scan'), ['code' => $unit->barcode, 'mode' => $mode])->assertJsonPath('ok', true);
    }

    public function test_a_guest_tracks_by_waybill_or_order_id_and_sees_only_safe_details(): void
    {
        $unit = $this->order(['order_number' => 'CA-7781']);
        $this->travel(1)->hours();
        $this->ship($unit);

        foreach ([$unit->waybill_code, strtolower($unit->waybill_code), 'CA-7781', '  ca-7781 '] as $id) {
            $res = $this->track($id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertJson(['found' => true, 'message' => null]);
            $html = $res->json('html');
            $this->assertStringContainsString('CA-7781', $html);
            $this->assertStringContainsString($unit->waybill_code, $html);
            $this->assertStringContainsString('Shipping', $html);
        }

        // Never personal, payment, internal or staff details
        $body = $this->track($unit->waybill_code)->getContent();
        foreach (['Nimali', 'Perera', 'Lotus Lane', '0712345678', '4321', '4,321', 'Fragile', 'Secret Admin Name', $unit->barcode, $unit->unit_code, 'BATCH-', 'Kandy'] as $secret) {
            $this->assertStringNotContainsString($secret, $body, "Tracking must not show {$secret}");
        }

        // Dates in Sri Lanka time
        $this->assertStringContainsString('17 Dec 2026, 10:00 AM', $res->json('html'));
        $this->assertStringContainsString('17 Dec 2026, 11:00 AM', $res->json('html'));
    }

    public function test_every_status_shows_its_own_badge_and_returned_or_rescheduled_are_never_delivered(): void
    {
        $pending = $this->order(confirm: false);
        $this->assertStringContainsString('Pending Print', $this->track($pending->waybill_code)->json('html'));

        $warehouse = $this->order();
        $html = $this->track($warehouse->waybill_code)->json('html');
        $this->assertStringContainsString('<span class="track-badge">In Warehouse</span>', $html);
        $this->assertStringContainsString('track-step is-current', $html);

        $returned = $this->order();
        $this->ship($returned);
        $this->outcome($returned, 'returned');
        $html = $this->track($returned->waybill_code)->json('html');
        $this->assertStringContainsString('<span class="track-badge">Returned</span>', $html);
        $this->assertStringContainsString('track-step is-alert', $html);
        $this->assertStringNotContainsString('Your parcel has been delivered', $html);
        $this->assertStringNotContainsString('>Delivered<', $html);

        $rescheduled = $this->order();
        $this->ship($rescheduled);
        $this->outcome($rescheduled, 'rescheduled');
        $html = $this->track($rescheduled->waybill_code)->json('html');
        $this->assertStringContainsString('<span class="track-badge">Rescheduled</span>', $html);
        $this->assertStringContainsString('track-step is-warning', $html);
        $this->assertStringNotContainsString('>Delivered<', $html);

        $delivered = $this->order();
        $this->ship($delivered);
        $this->actingAs($this->admin)->post(route('admin.shipping.deliver'), ['units' => [$delivered->id], 'expected' => 1]);
        $html = $this->track($delivered->waybill_code)->json('html');
        $this->assertStringContainsString('<span class="track-badge">Delivered</span>', $html);
        $this->assertStringContainsString('Your parcel has been delivered.', $html);
        $this->assertSame(4, substr_count($html, 'track-step is-done'));
    }

    public function test_the_history_shows_a_rescheduled_parcel_going_out_again(): void
    {
        $unit = $this->order();
        $this->ship($unit);
        $this->travel(1)->days();
        $this->outcome($unit, 'rescheduled');
        $this->travel(1)->days();
        $this->actingAs($this->admin)->postJson(route('admin.rescheduled.scan'), ['code' => $unit->barcode, 'mode' => 'shipping'])->assertJsonPath('ok', true);

        $html = $this->track($unit->waybill_code)->json('html');
        $this->assertStringContainsString('<span class="track-badge">Shipping</span>', $html);
        $this->assertSame(['Order registered', 'In Warehouse', 'Shipping', 'Rescheduled', 'Shipping'],
            array_reverse(array_map(fn ($m) => trim(strip_tags($m)), $this->timeline($html))));
    }

    private function timeline(string $html): array
    {
        preg_match_all('/<ul class="track-timeline[^"]*">(.*?)<\/ul>/s', $html, $ul);
        preg_match_all('/<strong>(.*?)<\/strong>/s', $ul[1][0], $m);

        return $m[1];
    }

    public function test_unknown_deleted_cancelled_and_malformed_ids_reveal_nothing(): void
    {
        $deleted = $this->order();
        $deletedWaybill = $deleted->waybill_code;
        $deleted->delete();

        $notFound = 'We couldn\'t find a parcel with that Order ID or Waybill ID. Check the ID on your order confirmation or delivery label and try again.';
        $this->track('WAY-20990101-000001')->assertNotFound()->assertExactJson(['found' => false, 'message' => $notFound, 'html' => null]);
        $this->track($deletedWaybill)->assertNotFound()->assertJsonPath('message', $notFound);

        $this->track('')->assertStatus(422)->assertJsonPath('message', 'Enter your Order ID or Waybill ID.');
        $this->track("' OR 1=1 --")->assertStatus(422);
        $this->track('<script>')->assertStatus(422);
        $this->track(str_repeat('A', 55))->assertStatus(422);
        $this->track('%')->assertStatus(422);
    }

    public function test_guessing_ids_is_slowed_down(): void
    {
        $unit = $this->order();

        for ($i = 1; $i <= TrackingController::MAX_MISSES; $i++) {
            $this->track("WAY-20990101-00000{$i}")->assertNotFound();
        }
        // After too many misses even a real ID waits, so IDs can't be guessed one after another.
        $this->track($unit->waybill_code)->assertStatus(429)->assertJsonPath('found', false)
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Too many searches'));

        $this->travel(TrackingController::MISS_WINDOW + 1)->seconds();
        $this->track($unit->waybill_code)->assertOk()->assertJsonPath('found', true);

        // A found parcel does not reset the misses.
        for ($i = 1; $i < TrackingController::MAX_MISSES; $i++) {
            $this->track("WAY-20990101-00001{$i}")->assertNotFound();
            $this->track($unit->waybill_code)->assertOk();
        }
        $this->track('WAY-20990101-000099')->assertNotFound();
        $this->track($unit->waybill_code)->assertStatus(429);
    }

    public function test_walking_through_real_ids_is_capped_but_refreshing_one_parcel_is_not(): void
    {
        config(['cache.default' => 'array']);
        $this->enterOrders(TrackingController::MAX_FOUND + 1, $this->admin);
        $waybills = StockUnit::orderBy('id')->pluck('waybill_code');

        // Spaced out to stay under the 20-a-minute request limit, which is tested on its own.
        for ($i = 0; $i < 50; $i++) {
            $this->travel(4)->seconds();
            $this->track($waybills[0])->assertOk(); // the same parcel, again and again
        }
        foreach ($waybills->slice(1, TrackingController::MAX_FOUND - 1) as $waybill) {
            $this->travel(4)->seconds();
            $this->track($waybill)->assertOk();
        }
        $this->travel(4)->seconds();
        $this->track($waybills->last())->assertStatus(429)->assertJsonPath('html', null)
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Too many parcels tracked'));
        $this->travel(4)->seconds();
        $this->track($waybills[3])->assertOk(); // already seen: still fine
    }

    public function test_too_many_requests_a_minute_are_refused(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->track('WAY-20990101-00000'.($i % 9 + 1))->assertStatus($i <= TrackingController::MAX_MISSES ? 404 : 429);
        }
        $this->track('ANY-ID')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_tracking_works_without_javascript_and_is_not_indexed(): void
    {
        $unit = $this->order();
        auth()->logout();

        $this->get(route('tracking.show', ['id' => $unit->waybill_code]))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Track Your Parcel')->assertSee($unit->waybill_code)->assertSee('In Warehouse')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->get(route('tracking.show', ['id' => 'NOPE-1']))->assertNotFound()->assertSee('couldn&#039;t find a parcel', false);
    }

    public function test_the_route_is_rate_limited(): void
    {
        $this->assertContains('throttle:tracking', app('router')->getRoutes()->getByName('tracking.show')->gatherMiddleware());
    }

    public function test_the_homepage_has_every_section_and_no_internal_data(): void
    {
        $this->order();
        auth()->logout();

        $this->get('/')->assertOk()
            ->assertSee('Your Deliveries,')->assertSee('Always Within Reach.')
            ->assertSee('Track your parcels easily and stay updated on every step of your delivery journey with Ceylon AG.')
            ->assertSee('Track Your Parcel')->assertSee('Contact Us')
            ->assertSee('Enter your Order ID or Waybill ID to check your latest delivery status.')
            ->assertSee('id="track-form"', false)->assertSee(route('tracking.show'), false)
            ->assertSeeInOrder(['01', 'Order Registered', '02', 'Warehouse Processing', '03', 'On the Way', '04', 'Delivered'])
            ->assertSee('Easy Parcel Tracking')->assertSee('Convenient Delivery Updates')->assertSee('Organized Parcel Processing')->assertSee('Customer Support')
            ->assertSee('About Us')->assertSee(route('login'), false)->assertSee(route('register'), false)
            ->assertSee('images/brand/ceylon-ag-logo-96.webp', false)
            ->assertDontSee('Nimali')->assertDontSee('Customer 1')->assertDontSee('Dashboard');
    }

    public function test_contact_details_appear_only_when_configured(): void
    {
        $this->get('/')->assertOk()->assertDontSee('mailto:', false)->assertDontSee('tel:', false);

        config(['ceylon.contact.email' => 'help@ceylonag.test', 'ceylon.contact.phone' => '+94 11 234 5678']);
        $this->get('/')->assertOk()->assertSee('mailto:help@ceylonag.test', false)->assertSee('tel:+94112345678', false);
    }

    public function test_staff_logins_and_admin_pages_are_unchanged(): void
    {
        $this->get(route('login'))->assertOk();
        $this->get(route('register'))->assertOk();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        $this->actingAs($this->admin)->get('/')->assertOk()->assertSee(route('dashboard'), false);
    }
}
