<?php

namespace App\Providers;

use App\Domain\Account\AccountRemover;
use App\Domain\Auth\FirebaseIdentityVerifier;
use App\Domain\Auth\IdentityVerifier;
use App\Support\EmulatorGuard;
use App\Support\LocalTunnel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(IdentityVerifier::class, FirebaseIdentityVerifier::class);
        $this->app->bind(AccountRemover::class, FirebaseIdentityVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        EmulatorGuard::assertSafe((string) $this->app->environment());
        LocalTunnel::trust((string) $this->app->environment());

        // Relais de l'hébergeur (adresse privée) : la vraie adresse du visiteur est dans X-Forwarded-For.
        // Seules les demandes venant de ces adresses sont crues ; un visiteur qui invente l'en-tête ne l'est pas.
        $proxies = array_filter(array_map('trim', explode(',', (string) config('app.trusted_proxies'))));
        if ($proxies !== []) {
            TrustProxies::at($proxies);
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }

        if ($this->app->environment('production')) {
            // Le cookie de session ne voyage qu'en HTTPS et reste illisible par JavaScript.
            config(['session.secure' => true, 'session.http_only' => true]);
        }
    }
}
