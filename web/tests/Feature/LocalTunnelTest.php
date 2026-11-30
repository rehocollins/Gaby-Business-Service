<?php

namespace Tests\Feature;

use App\Support\LocalTunnel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LocalTunnelTest extends TestCase
{
    use RefreshDatabase;

    private const TUNNEL = 'essai-8000.use.devtunnels.ms';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        TrustProxies::flushState();
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_in_development_pages_use_the_public_address_of_the_tunnel(): void
    {
        LocalTunnel::trust('local');

        $this->visit('127.0.0.1')->assertSee('https://'.self::TUNNEL.'/panier', false)
            ->assertDontSee('http://localhost', false);
    }

    public function test_the_announced_address_is_ignored_when_it_does_not_come_from_this_computer(): void
    {
        LocalTunnel::trust('local');

        $this->visit('203.0.113.7')->assertDontSee(self::TUNNEL, false);
    }

    public function test_the_announced_address_is_ignored_outside_development(): void
    {
        LocalTunnel::trust('production');
        LocalTunnel::trust('testing');

        $this->visit('127.0.0.1')->assertDontSee(self::TUNNEL, false);
    }

    public function test_in_development_a_page_announces_its_exact_size(): void
    {
        $this->app['env'] = 'local';

        $response = $this->get('/')->assertOk();

        $this->assertSame((string) strlen($response->getContent()), $response->headers->get('Content-Length'));
    }

    public function test_outside_development_the_size_is_left_to_the_web_server(): void
    {
        $this->assertNull($this->get('/')->assertOk()->headers->get('Content-Length'));
    }

    private function visit(string $from): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $from])
            ->get('/', ['X-Forwarded-Host' => self::TUNNEL, 'X-Forwarded-Proto' => 'https'])
            ->assertOk();
    }
}
