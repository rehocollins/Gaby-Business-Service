<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** Expédition hors de Yaoundé : tarif propre, paiement d'avance seulement, rien ne part sans être payé. */
class ShippingTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    private int $anywhere;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_shipping_only_appears_once_the_team_creates_a_destination(): void
    {
        $this->get('/commande')->assertDontSee('value="shipping"', false);
        $this->get('/')->assertDontSee('expédition ailleurs');

        $this->createDestination();

        $this->get('/commande')->assertSee('value="shipping"', false)->assertSee('Toute ville hors de Yaoundé')->assertSee('data-ville-libre', false);
        $this->get('/')->assertSee('expédition ailleurs au Cameroun');
        $this->postJson('/panier/devis', ['items' => [$this->item()], 'fulfillment_method' => 'shipping', 'delivery_zone_id' => $this->anywhere])
            ->assertJson(['delivery_chosen' => true, 'total_amount' => 7500]);
    }

    public function test_a_customer_orders_to_another_city_and_the_message_says_so(): void
    {
        $this->createDestination();

        $url = $this->postJson('/commande', $this->order())->assertOk()->json('redirect');

        $order = DB::table('orders')->sole();
        $this->assertSame(['shipping', 'Ville inventée', 'Agence inventée', null, 5000, 7500, 'advance'],
            [$order->fulfillment_method, $order->city, $order->neighborhood, $order->landmark, (int) $order->delivery_fee, (int) $order->total, $order->payment_choice]);
        $this->get($url)->assertOk()->assertSee('Expédition (Ville inventée, Agence inventée)')->assertSee('Attendez notre confirmation');
    }

    public function test_a_named_destination_fixes_the_city_whatever_the_browser_sends(): void
    {
        $this->createDestination(['name' => 'Douala', 'any_city' => null]);

        $this->postJson('/commande', $this->order(['destination_city' => 'Ailleurs']))->assertOk();

        $this->assertSame('Douala', DB::table('orders')->value('city'));
    }

    public function test_the_browser_cannot_swap_prices_between_yaounde_and_shipping(): void
    {
        $this->createDestination();
        $local = $this->zoneId('A'); // 1 000 FCFA à Yaoundé

        // Tarif de Yaoundé pour une expédition, puis l'inverse.
        $this->postJson('/commande', $this->order(['delivery_zone_id' => $local, 'expected_total' => 3500]))
            ->assertStatus(422)->assertJsonValidationErrors(['delivery_zone_id']);
        $this->postJson('/commande', $this->order([
            'fulfillment_method' => 'delivery', 'city' => 'Yaoundé', 'landmark' => 'Repère',
        ]))->assertStatus(422)->assertJsonValidationErrors(['delivery_zone_id']);
        $this->postJson('/panier/devis', ['items' => [$this->item()], 'fulfillment_method' => 'shipping', 'delivery_zone_id' => $local])
            ->assertJson(['delivery_chosen' => false]);

        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_shipping_is_paid_in_advance_and_needs_a_city_and_a_place(): void
    {
        $this->createDestination();

        $this->postJson('/commande', $this->order(['payment_choice' => 'on_delivery']))
            ->assertStatus(422)->assertJsonValidationErrors(['payment_choice']);
        $this->postJson('/commande', $this->order(['destination_city' => '  ']))
            ->assertStatus(422)->assertJsonValidationErrors(['destination_city' => 'Écrivez le nom de votre ville.']);
        $this->postJson('/commande', $this->order(['neighborhood' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['neighborhood']);

        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(60, (int) DB::table('product_variants')->where('id', $this->item()['v'])->value('stock'));
    }

    public function test_the_parcel_cannot_leave_before_full_payment_and_needs_no_courier(): void
    {
        $this->createDestination();
        $this->postJson('/commande', $this->order())->assertOk();
        $id = (int) DB::table('orders')->value('id');
        $this->flushSession();
        $this->signInAs($this->staffUser('owner'));
        $url = "/equipe/commandes/$id";

        $this->post("$url/statut", ['statut' => 'confirmed'])->assertSessionHas('succes');
        $this->get($url)->assertSee('Client et expédition')->assertSee('Marquer « expédiée »')->assertSee('à payer d’avance')->assertDontSee('titre-livreur', false);
        $this->post("$url/statut", ['statut' => 'delivering'])->assertSessionHasErrors(['commande']);
        $this->payment($url, '7 000');
        $this->post("$url/statut", ['statut' => 'delivering'])->assertSessionHasErrors(['commande']);
        $this->post("$url/statut", ['statut' => 'ready'])->assertSessionHasErrors(['commande']);
        $this->assertSame('confirmed', DB::table('orders')->value('status'));

        $this->payment($url, '500');
        $this->post("$url/statut", ['statut' => 'delivering'])->assertSessionHas('succes');

        $this->get($url)->assertSee('Expédiée')->assertSee('vers%20Ville%20invent', false);
        $this->post("$url/livreur", ['livreur' => $this->staffUser('courier')->id])->assertSessionHasErrors(['commande']);
        $this->post("$url/statut", ['statut' => 'delivered'])->assertSessionHas('succes');
        $this->get('/equipe/commandes?etat=toutes')->assertSee('Expédition (Ville inventée, Agence inventée)');
    }

    public function test_a_destination_stays_a_destination_when_edited(): void
    {
        $this->createDestination();
        $this->signInAs($this->staffUser('owner'));

        $this->put("/equipe/livraison/zones/$this->anywhere", ['kind' => 'local', 'name' => 'Toute ville hors de Yaoundé', 'fee' => '6 000', 'active' => '1', 'any_city' => '1'])
            ->assertSessionHas('succes');

        $saved = DB::table('delivery_zones')->where('id', $this->anywhere)->first();
        $this->assertSame(['shipping', 6000, 1, ''], [$saved->kind, (int) $saved->fee, (int) $saved->any_city, $saved->neighborhoods]);
        $this->get('/equipe/livraison')->assertOk()->assertSee('Expédition hors de Yaoundé');
    }

    private function createDestination(array $changes = []): void
    {
        $this->signInAs($this->staffUser('owner'));
        $input = $changes + ['kind' => 'shipping', 'name' => 'Toute ville hors de Yaoundé', 'neighborhoods' => '', 'fee' => '5 000', 'free_above' => '', 'any_city' => '1', 'active' => '1'];
        $this->post('/equipe/livraison/zones', $input)->assertSessionHas('succes', 'Destination enregistrée.');
        $this->anywhere = (int) DB::table('delivery_zones')->where('name', $input['name'])->value('id');
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    private function payment(string $url, string $amount): void
    {
        $this->post("$url/paiement", ['request_id' => (string) Str::uuid(), 'sens' => 'encaissement', 'montant' => $amount, 'moyen' => 'cash'])->assertSessionHas('succes');
    }

    /** @return array{p: string, v: int, q: int} un poivre à 2 500 FCFA */
    private function item(): array
    {
        return ['p' => 'poivre-de-penja', 'v' => $this->variantId('poivre-de-penja', '100 g'), 'q' => 1];
    }

    /** @return array<string, mixed> données entièrement inventées */
    private function order(array $changes = []): array
    {
        return $changes + [
            'request_id' => (string) Str::uuid(), 'items' => [$this->item()], 'fulfillment_method' => 'shipping',
            'delivery_zone_id' => $this->anywhere, 'expected_total' => 7500, 'destination_city' => 'Ville inventée', 'neighborhood' => 'Agence inventée',
            'contact' => 'essai@example.test', 'first_name' => 'Prénom', 'last_name' => 'Inventé',
            'whatsapp_phone' => '+000 000 000 000', 'payment_choice' => 'advance',
        ];
    }
}
