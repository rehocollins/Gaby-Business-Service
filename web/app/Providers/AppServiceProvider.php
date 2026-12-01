<?php

namespace App\Providers;

use App\Domain\Account\AccountRemover;
use App\Domain\Auth\FirebaseIdentityVerifier;
use App\Domain\Auth\IdentityVerifier;
use App\Support\EmulatorGuard;
use App\Support\LocalTunnel;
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

        if ($this->app->environment('production')) {
            // Le cookie de session ne voyage qu'en HTTPS et reste illisible par JavaScript.
            config(['session.secure' => true, 'session.http_only' => true]);
        }
    }
}
