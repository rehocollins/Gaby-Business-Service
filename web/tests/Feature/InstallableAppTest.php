<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** L'application installable ne doit jamais garder une page sur l'appareil. */
class InstallableAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_service_worker_keeps_only_build_files_and_the_offline_page(): void
    {
        $worker = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("adresse.pathname.startsWith('/build/assets/')", $worker);
        // Une navigation va toujours au réseau ; hors ligne, seule la page prévue répond.
        $this->assertStringContainsString('fetch(requete).catch(() => caches.match(HORS_LIGNE))', $worker);
        $this->assertSame(1, substr_count($worker, 'cache.put('));
        $this->assertFileExists(public_path('hors-ligne.html'));
        $this->assertStringContainsString('hors ligne', file_get_contents(public_path('hors-ligne.html')));
    }

    public function test_the_shop_offers_installation_without_forcing_it(): void
    {
        $this->withoutVite();

        $this->get('/')->assertOk()->assertSee('data-installation hidden', false)->assertSee('/manifest.webmanifest', false);
    }
}
