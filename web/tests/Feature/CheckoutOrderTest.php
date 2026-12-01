<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/**
 * La commande du client depuis la page de livraison. Poivre 100 g : 2 500 FCFA,
 * 2 000 dès 12 unités, 60 en stock. Zone A : 1 000 FCFA, gratuite dès 50 000.
 */
class CheckoutOrderTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
        $this->customer = User::factory()->create(['name' => 'Awa Essai Fictif', 'email' => 'awa@example.test'])->refresh();
    }

    public function test_a_customer_order_is_saved_with_server_prices_and_takes_the_stock(): void
    {
        $this->asCustomer();

        $response = $this->postJson('/commande', $this->order() + ['user_id' => 999, 'total' => 1, 'status' => 'delivered']);

        $saved = DB::table('orders')->sole();
        $response->assertOk()->assertExactJson(['redirect' => "/commande/$saved->number/confirmation"]);
        $this->assertSame([$this->customer->id, 'pending', 25000, 'Quartier inventé'], [(int) $saved->user_id, $saved->status, (int) $saved->total, $saved->neighborhood]);
        $this->assertSame(48, (int) $this->stock());
    }

    public function test_the_confirmation_offers_the_message_and_empties_the_cart_only_just_after_ordering(): void
    {
        config(['shop.whatsapp_number' => '600000000']);
        $this->asCustomer();
        $url = $this->postJson('/commande', $this->order())->json('redirect');

        $response = $this->get($url)->assertOk()
            ->assertSee('Commande enregistrée')
            ->assertSee('data-commande-enregistree', false)
            ->assertSee('12 × Poivre de Penja (exemple) 100 g')
            ->assertSee('Livraison à domicile (Yaoundé, Quartier inventé)')
            ->assertSee('https://wa.me/237600000000?text=Bonjour', false)
            // Ni second numéro ni adresse de facturation dans la page ou le message.
            ->assertDontSee('000 000 001');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        // Relue plus tard : le panier en cours ne doit pas être vidé.
        $this->asCustomer();
        $this->get($url)->assertOk()->assertDontSee('data-commande-enregistree', false);
        $this->get('/compte')->assertSee($url, false);
    }

    public function test_without_a_shop_number_the_message_can_only_be_copied(): void
    {
        config(['shop.whatsapp_number' => null]);
        $this->asCustomer();
        $url = $this->postJson('/commande', $this->order())->json('redirect');

        $this->get($url)->assertOk()->assertSee('n’est pas encore réglé')->assertDontSee('wa.me', false);
    }

    public function test_the_same_request_sent_twice_creates_one_order(): void
    {
        $this->asCustomer();
        $input = $this->order();

        $first = $this->postJson('/commande', $input)->assertOk()->json('redirect');
        $this->postJson('/commande', $input)->assertOk()->assertJson(['redirect' => $first]);

        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(48, (int) $this->stock());
    }

    public function test_only_a_google_customer_can_order(): void
    {
        $this->postJson('/commande', $this->order())->assertUnauthorized();
        $this->signInAs($this->staffUser('owner'));
        $this->postJson('/commande', $this->order())->assertForbidden();

        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_an_order_is_visible_to_its_own_customer_only(): void
    {
        $this->asCustomer();
        $url = $this->postJson('/commande', $this->order())->json('redirect');

        $this->signInAs(User::factory()->create()->refresh(), Identity::GOOGLE);
        $this->get($url)->assertNotFound();
        $this->get('/commande/GBS-999999/confirmation')->assertNotFound();
    }

    public function test_the_checkout_page_asks_visitors_to_sign_in_and_prefills_a_customer(): void
    {
        $this->get('/commande')->assertOk()->assertSee('/commande/connexion', false)
            ->assertDontSee('data-envoi', false)->assertDontSee('data-valider', false);
        $this->get('/commande/connexion')->assertRedirect('/connexion')->assertSessionHas('url.intended', route('checkout'));

        $this->asCustomer();
        $this->get('/commande')->assertSee('data-envoi="/commande"', false)->assertSee('data-valider', false)
            ->assertSee('value="awa@example.test"', false)->assertSee('value="Awa"', false)->assertSee('value="Essai Fictif"', false);

        $this->signInAs($this->staffUser('owner'));
        $this->get('/commande')->assertSee('compte de l’équipe')->assertDontSee('data-envoi', false);
    }

    public function test_pickup_needs_no_address(): void
    {
        $this->asCustomer();
        $input = array_merge($this->order(), [
            'fulfillment_method' => 'pickup', 'pickup_location_id' => $this->pickupId(), 'expected_total' => 24000,
            'city' => null, 'neighborhood' => null, 'landmark' => null, 'delivery_zone_id' => null,
        ]);

        $url = $this->postJson('/commande', $input)->assertOk()->json('redirect');

        $this->get($url)->assertSee('Retrait en boutique');
    }

    public function test_missing_and_invalid_fields_are_reported_in_french(): void
    {
        $this->asCustomer();
        $response = $this->postJson('/commande', ['items' => [$this->item()], 'fulfillment_method' => 'delivery', 'expected_total' => 0]);

        $response->assertStatus(422)->assertJsonValidationErrors([
            'contact', 'first_name', 'last_name', 'whatsapp_phone', 'city', 'neighborhood', 'landmark', 'delivery_zone_id', 'payment_choice', 'request_id',
        ]);
        $this->assertSame('Ce champ est obligatoire.', $response->json('errors.first_name.0'));

        $this->postJson('/commande', array_merge($this->order(), ['city' => 'Douala']))
            ->assertJsonValidationErrors(['city' => 'La livraison est assurée à Yaoundé uniquement.']);
        $this->postJson('/commande', array_merge($this->order(), ['contact' => 'abc']))
            ->assertJsonValidationErrors(['contact' => 'Indiquez un numéro de téléphone ou une adresse e-mail valide.']);
        $this->postJson('/commande', array_merge($this->order(), ['whatsapp_phone' => '12']))
            ->assertJsonValidationErrors(['whatsapp_phone']);
        $this->postJson('/commande', array_merge($this->order(), ['billing_address' => ['country' => 'France']]))
            ->assertJsonValidationErrors(['billing_address.first_name', 'billing_address.address', 'billing_address.city']);
        $this->postJson('/commande', array_merge($this->order(), ['items' => [$this->item(), $this->item()]]))
            ->assertStatus(422);

        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_a_changed_total_stock_or_zone_creates_nothing(): void
    {
        $this->asCustomer();

        $this->postJson('/commande', array_merge($this->order(), ['expected_total' => 1]))
            ->assertStatus(422)->assertJsonValidationErrors(['items']);
        $this->postJson('/commande', array_merge($this->order(), ['delivery_zone_id' => 99]))
            ->assertStatus(422)->assertJsonValidationErrors(['delivery_zone_id']);
        $this->postJson('/commande', array_merge($this->order(), ['items' => [$this->item(q: 61)]]))
            ->assertStatus(422)->assertJsonValidationErrors(['items']);

        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(60, (int) $this->stock());
    }

    public function test_a_fourth_pending_order_is_refused_with_a_clear_message(): void
    {
        $this->asCustomer();
        $small = fn () => array_merge($this->order(), ['items' => [$this->item(q: 1)], 'expected_total' => 3500]);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/commande', $small())->assertOk();
        }

        $response = $this->postJson('/commande', $small())->assertStatus(422);

        $this->assertStringContainsString('3 commandes en attente', $response->json('errors.items.0'));
    }

    public function test_ordering_is_hidden_in_production(): void
    {
        $this->asCustomer();
        $this->app['env'] = 'production';
        $this->withSession(['_token' => 'jeton-essai'])->withHeader('X-CSRF-TOKEN', 'jeton-essai');

        $this->postJson('/commande', $this->order())->assertNotFound();
        $this->get('/commande')->assertNotFound();
    }

    private function asCustomer(): void
    {
        $this->signInAs($this->customer, Identity::GOOGLE);
    }

    /** @return array{p: string, v: int, q: int} */
    private function item(int $q = 12): array
    {
        return ['p' => 'poivre-de-penja', 'v' => $this->variantId('poivre-de-penja', '100 g'), 'q' => $q];
    }

    private function stock(): int
    {
        return (int) DB::table('product_variants')->where('id', $this->item()['v'])->value('stock');
    }

    /** @return array<string, mixed> données entièrement inventées */
    private function order(): array
    {
        return [
            'request_id' => (string) Str::uuid(),
            'items' => [$this->item()], 'fulfillment_method' => 'delivery', 'delivery_zone_id' => $this->zoneId('A'), 'expected_total' => 25000,
            'contact' => 'essai@example.test', 'first_name' => 'Prénom', 'last_name' => 'Inventé',
            'whatsapp_phone' => '+000 000 000 000', 'secondary_phone' => '+000 000 001', 'city' => 'Yaoundé',
            'neighborhood' => 'Quartier inventé', 'landmark' => 'Repère inventé', 'payment_choice' => 'on_delivery',
        ];
    }
}
