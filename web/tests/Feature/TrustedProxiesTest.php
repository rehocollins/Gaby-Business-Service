<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Les limites contre les abus comptent par adresse : derrière le relais de l'hébergeur, il faut la vraie. */
class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TrustProxies::flushState();
        Route::get('/essai-adresse', fn (Request $request) => $request->ip());
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_behind_the_host_relay_the_visitor_address_is_the_one_the_relay_saw(): void
    {
        $this->bootWith('10.0.0.0/8, 172.16.0.0/12');

        $this->askFrom('10.20.30.40', '203.0.113.9')->assertContent('203.0.113.9');
        // Un visiteur qui ajoute un faux en-tête : le relais met la vraie adresse à la fin, c'est elle qui compte.
        $this->askFrom('10.20.30.40', '198.51.100.1, 203.0.113.9')->assertContent('203.0.113.9');
    }

    public function test_a_visitor_reaching_the_site_directly_cannot_choose_an_address(): void
    {
        $this->bootWith('10.0.0.0/8');

        $this->askFrom('203.0.113.9', '198.51.100.1')->assertContent('203.0.113.9');
    }

    public function test_without_the_setting_no_relay_is_trusted(): void
    {
        $this->bootWith('');

        $this->askFrom('10.20.30.40', '203.0.113.9')->assertContent('10.20.30.40');
    }

    private function bootWith(string $proxies): void
    {
        config(['app.trusted_proxies' => $proxies]);
        (new AppServiceProvider($this->app))->boot();
    }

    private function askFrom(string $connection, string $forwardedFor): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $connection])
            ->get('/essai-adresse', ['X-Forwarded-For' => $forwardedFor])->assertOk();
    }
}
