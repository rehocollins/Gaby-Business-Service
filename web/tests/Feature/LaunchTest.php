<?php

namespace Tests\Feature;

use App\Domain\Pages\Pages;
use App\Domain\Settings\PaymentMethods;
use App\Domain\Settings\ShopWhatsapp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** L'ouverture au public : fermée tant que SHOP_ONLINE n'est pas posé, et contrôle avant de la poser. */
class LaunchTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
        config(['shop.whatsapp_number' => null]);
    }

    public function test_production_stays_closed_unless_the_switch_is_exactly_on(): void
    {
        $this->app['env'] = 'production';

        foreach ([false, null, 'false', '0', 'oui', 1] as $value) {
            config(['shop.online' => $value]);
            foreach (['/', '/panier', '/commande', '/comment-acheter', '/connexion', '/equipe/connexion'] as $page) {
                $this->get($page)->assertNotFound();
            }
        }

        config(['shop.online' => true]);
        $this->get('/')->assertOk()->assertDontSee('APERÇU');
        $this->get('/equipe/livraison')->assertRedirect(); // l'équipe reste protégée par la connexion
    }

    public function test_no_preview_banner_shows_even_while_the_shop_is_closed(): void
    {
        config(['shop.online' => false]);

        $this->get('/')->assertOk()->assertDontSee('APERÇU');
    }

    public function test_the_check_fails_on_a_trial_shop_and_names_what_is_missing(): void
    {
        $this->artisan('shop:pret')
            ->expectsOutputToContain('[À FAIRE]  Aucune zone d’exemple')
            ->expectsOutputToContain('[À FAIRE]  Un numéro WhatsApp')
            ->assertFailed();
    }

    public function test_the_check_passes_once_every_automatic_point_is_settled(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'app.url' => 'https://boutique.example.test', 'session.secure' => true, 'mail.default' => 'smtp']);
        app(ShopWhatsapp::class)->set($this->staffUser('owner')->id, '600000001');
        foreach (['delivery_zones', 'pickup_locations', 'products'] as $table) {
            DB::table($table)->update(['name' => DB::raw("CONCAT('Réel ', id)")]);
        }

        $owner = DB::table('users')->where('role', 'owner')->value('id');
        app(PaymentMethods::class)->set($owner, ['cash']);
        app(Pages::class)->publish($owner, Pages::TERMS, 'Conditions inventées');
        app(Pages::class)->publish($owner, Pages::PRIVACY, 'Confidentialité inventée');

        $this->artisan('shop:pret')->doesntExpectOutputToContain('[À FAIRE]')->assertSuccessful();
    }
}
