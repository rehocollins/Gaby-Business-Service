<?php

namespace Tests\Feature;

use App\Domain\Account\AccountRemover;
use App\Domain\Account\DeleteAccount;
use App\Domain\Auth\Identity;
use App\Http\AccountSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Compte du client : panier retrouvé, coordonnées, accords et suppression. Données inventées. */
class CustomerAccountTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase;

    private object $remover;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->remover = new class implements AccountRemover
        {
            public array $removed = [];

            public bool $broken = false;

            public function remove(string $uid): void
            {
                if ($this->broken) {
                    throw new RuntimeException('Firebase injoignable');
                }
                $this->removed[] = $uid;
            }
        };
        $this->app->instance(AccountRemover::class, $this->remover);
    }

    public function test_merging_keeps_the_largest_quantity_within_stock_and_repeating_does_not_grow_it(): void
    {
        $customer = $this->makeCustomer();
        [$a, $b] = [$this->makeVariant(['stock' => 10]), $this->makeVariant(['stock' => 3])];
        DB::table('cart_items')->insert(['user_id' => $customer->id, 'variant_id' => $a, 'quantity' => 4]);
        $this->signInAs($customer, Identity::GOOGLE);
        $device = [['v' => $a, 'q' => 2], ['v' => $b, 'q' => 50], ['v' => 999999, 'q' => 1]];

        foreach ([1, 2] as $_) {
            $items = $this->postJson('/compte/panier', ['mode' => 'merge', 'items' => $device])->assertOk()->json('items');
            $this->assertSame([$a => 4, $b => 3], array_column($items, 'q', 'v'));
        }
        $this->postJson('/compte/panier', ['mode' => 'replace', 'items' => [['v' => $a, 'q' => 1]]])->assertOk();
        $this->assertSame([$a => 1], array_column($this->getJson('/compte/panier')->json('items'), 'q', 'v'));
        $this->postJson('/compte/panier', ['mode' => 'replace', 'items' => []])->assertOk()->assertJson(['items' => []]);
        $this->postJson('/compte/panier', ['mode' => 'autre', 'items' => []])->assertStatus(422);
    }

    public function test_the_cart_is_private_and_the_team_has_none(): void
    {
        $this->getJson('/compte/panier')->assertUnauthorized();
        $this->signInAs($this->staffUser('owner'));
        $this->getJson('/compte/panier')->assertForbidden();
        $this->get('/')->assertDontSee('panier-compte');
        $this->signInAs($this->makeCustomer(), Identity::GOOGLE);
        $this->get('/')->assertSee('panier-compte', false)->assertSee('data-fusion="1"', false);
    }

    public function test_details_and_offers_are_kept_only_when_the_boxes_are_ticked(): void
    {
        $customer = $this->makeCustomer();
        $variant = $this->makeVariant(['stock' => 10]);
        $zone = $this->makeZone();
        $this->signInAs($customer, Identity::GOOGLE);
        $slug = DB::table('products')->join('product_variants', 'product_id', '=', 'products.id')->where('product_variants.id', $variant)->value('slug');
        // Les requêtes JSON des tests ne renvoient pas le cookie de session : on se reconnecte à chaque fois.
        $order = fn (array $more, string $id) => $this->signInAs($customer, Identity::GOOGLE)->postJson('/commande', $more + [
            'request_id' => $id, 'items' => [['p' => $slug, 'v' => $variant, 'q' => 1]], 'fulfillment_method' => 'delivery', 'delivery_zone_id' => $zone,
            'expected_total' => 3500, 'contact' => 'client@example.test', 'first_name' => 'Prénom', 'last_name' => 'Inventé', 'whatsapp_phone' => '+000 000 000 000',
            'city' => 'Yaoundé', 'neighborhood' => 'Quartier inventé', 'landmark' => 'Repère inventé', 'payment_choice' => 'on_delivery',
        ])->assertOk();

        $this->get('/commande')->assertSee('Sauvegarder mes coordonnées')->assertDontSee('checked class="mt-1 size-4 accent-vert"> Recevoir', false);
        $order([], 'sans-cases');
        $this->assertDatabaseCount('delivery_profiles', 0);
        $this->assertNull($customer->refresh()->email_offers_consent_at);

        $order(['save_profile' => true, 'offers' => ['email', 'inconnu']], 'avec-cases');
        $this->assertDatabaseHas('delivery_profiles', ['user_id' => $customer->id, 'neighborhood' => 'Quartier inventé']);
        $given = $customer->refresh()->email_offers_consent_at;
        $this->assertNotNull($given);
        $this->assertNull($customer->whatsapp_offers_consent_at);
        $order(['offers' => []], 'cases-vides'); // une case vide ne retire rien
        $this->assertEquals($given, $customer->refresh()->email_offers_consent_at);
        $this->signInAs($customer, Identity::GOOGLE);
        $this->get('/commande')->assertSee('value="Quartier inventé"', false);

        $this->put('/compte/accords', ['offres' => ['whatsapp']])->assertSessionHas('succes');
        $this->assertNull($customer->refresh()->email_offers_consent_at);
        $this->assertNotNull($customer->whatsapp_offers_consent_at);
        $this->delete('/compte/coordonnees')->assertSessionHas('succes');
        $this->assertDatabaseCount('delivery_profiles', 0);
    }

    public function test_deletion_is_refused_while_anything_is_open_then_erases_personal_data(): void
    {
        $id = $this->makeOrder();
        $customer = User::find($this->order($id)->user_id);
        $customer->forceFill(['firebase_uid' => 'uid-client', 'name' => 'Awa Dupont', 'email' => 'awa@example.test'])->save();
        DB::table('favorites')->insert(['user_id' => $customer->id, 'product_id' => DB::table('products')->value('id'), 'created_at' => now()]);
        // Textes libres écrits par un livreur : ils peuvent citer une adresse ou un numéro.
        DB::table('delivery_attempts')->insert(['order_id' => $id, 'user_id' => $customer->id, 'result' => 'failed', 'reason' => 'Client absent, rappeler en fin de journée', 'created_at' => now()]);
        DB::table('courier_collections')->insert(['order_id' => $id, 'courier_id' => $customer->id, 'due_amount' => 1000, 'declared_amount' => 1000, 'declared_at' => now(), 'note' => 'Reçu chez la voisine du 2e étage']);
        $this->signInAs($customer->refresh(), Identity::GOOGLE);
        $delete = fn () => $this->delete('/compte', ['confirmation' => 'SUPPRIMER']);

        $delete()->assertSessionHasErrors(['delete']); // commande en cours
        DB::table('orders')->where('id', $id)->update(['status' => 'delivered']);
        $delete()->assertSessionHasErrors(['delete']); // reste à payer
        DB::table('orders')->where('id', $id)->update(['amount_paid' => $this->order($id)->total]);
        $this->delete('/compte', ['confirmation' => 'oui'])->assertSessionHasErrors(['confirmation']);
        $this->withSession([AccountSession::STARTED_AT => now()->subHour()->timestamp]);
        $delete()->assertSessionHasErrors(['delete']); // connexion trop ancienne
        $this->assertSame([], $this->remover->removed);

        $this->signInAs($customer->refresh(), Identity::GOOGLE);
        $delete()->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertSame(['uid-client'], $this->remover->removed);
        $user = DB::table('users')->find($customer->id);
        $this->assertSame(['Compte supprimé', null, null], [$user->name, $user->email, $user->firebase_uid]);
        $order = $this->order($id);
        $this->assertSame(['Compte', 'supprimé', '', null], [$order->first_name, $order->last_name, $order->whatsapp_phone, $order->landmark]);
        $this->assertSame((int) $order->total, (int) $order->amount_paid); // les comptes restent
        $this->assertNull(DB::table('delivery_attempts')->where('order_id', $id)->value('reason'));
        $this->assertNull(DB::table('courier_collections')->where('order_id', $id)->value('note'));
        $this->assertSame(1000, (int) DB::table('courier_collections')->where('order_id', $id)->value('declared_amount')); // le montant reste
        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_a_failed_removal_at_firebase_leaves_the_account_closed_and_is_retried(): void
    {
        $customer = $this->makeCustomer();
        $customer->forceFill(['firebase_uid' => 'uid-panne'])->save();
        $this->remover->broken = true;

        app(DeleteAccount::class)->handle($customer->id);

        $this->assertNotNull(DB::table('users')->where('id', $customer->id)->value('disabled_at'));
        $this->assertSame('uid-panne', DB::table('users')->where('id', $customer->id)->value('firebase_uid'));
        $this->remover->broken = false;
        $this->artisan('accounts:purge')->assertSuccessful();
        $this->assertNull(DB::table('users')->where('id', $customer->id)->value('firebase_uid'));
        $this->assertSame(['uid-panne'], $this->remover->removed);
    }

    public function test_a_team_account_cannot_be_deleted_this_way(): void
    {
        $this->signInAs($this->staffUser('manager'), Identity::GOOGLE);

        $this->delete('/compte', ['confirmation' => 'SUPPRIMER'])->assertSessionHasErrors(['delete']);
        $this->assertSame([], $this->remover->removed);
    }
}
