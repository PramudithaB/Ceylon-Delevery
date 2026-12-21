<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The health check, and how the app reads requests that arrive through Traefik and Cloudflare. */
class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Echoes what the app sees about a request.
        Route::middleware('web')->get('/_probe', fn (Request $r) => ['ip' => $r->ip(), 'secure' => $r->isSecure(), 'url' => url('/x')]);
    }

    public function test_health_reports_ok_with_a_working_database(): void
    {
        $this->getJson('/api/health')->assertOk()
            ->assertJson(['status' => 'ok', 'database' => 'ok'])
            ->assertJsonStructure(['status', 'database', 'response_ms', 'time'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_health_answers_503_without_details_when_the_database_is_down(): void
    {
        DB::shouldReceive('select')->andThrow(new \RuntimeException('SQLSTATE[HY000] [2002] Connection refused (host=db-secret)'));

        $res = $this->getJson('/api/health')->assertStatus(503)->assertJson(['status' => 'error', 'database' => 'unreachable']);
        $this->assertStringNotContainsString('db-secret', $res->getContent());
        $this->assertStringNotContainsString('SQLSTATE', $res->getContent());
    }

    public function test_https_from_traefik_is_detected(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443', 'X-Forwarded-For' => '203.0.113.7'])
            ->get('http://ceylon.test/_probe')
            ->assertJson(['secure' => true, 'ip' => '203.0.113.7', 'url' => 'https://ceylon.test/x']);
    }

    public function test_the_visitor_address_comes_from_cloudflare_only_when_cloudflare_sent_it(): void
    {
        config(['ceylon.cloudflare.enabled' => true]);
        $via = fn (string $edge, string $visitor) => $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5'])
            ->withHeaders(['X-Forwarded-For' => $edge, 'X-Forwarded-Proto' => 'https', 'CF-Connecting-IP' => $visitor])
            ->get('/_probe')->json();

        // Through Cloudflare (173.245.48.0/20, 2606:4700::/32): the visitor's address.
        $this->assertSame(['ip' => '198.51.100.23', 'secure' => true], array_intersect_key($via('173.245.48.10', '198.51.100.23'), ['ip' => 1, 'secure' => 1]));
        $this->assertSame('2001:db8::5', $via('2606:4700::1', '2001:db8::5')['ip']);
        // Straight to the server with a made-up header: ignored.
        $this->assertSame('192.0.2.50', $via('192.0.2.50', '198.51.100.23')['ip']);
        // Not an address: ignored.
        $this->assertSame('173.245.48.10', $via('173.245.48.10', 'not-an-ip')['ip']);

        config(['ceylon.cloudflare.enabled' => false]);
        $this->assertSame('173.245.48.10', $via('173.245.48.10', '198.51.100.23')['ip'], 'Off unless CLOUDFLARE_PROXY=true');
    }
}
