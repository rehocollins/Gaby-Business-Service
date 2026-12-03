<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** L'écran des commandes de l'équipe : qui voit quoi, et qui peut faire quoi, y compris par envoi direct. */
class StaffOrdersTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_the_list_shows_pending_orders_first_by_nearest_deadline(): void
    {
        [$late, $soon, $done] = [$this->makeOrder(), $this->makeOrder(), $this->makeOrder()];
        DB::table('orders')->where('id', $late)->update(['expires_at' => now()->addHours(40)]);
        DB::table('orders')->where('id', $soon)->update(['expires_at' => now()->addHours(2)]);
        DB::table('orders')->where('id', $done)->update(['status' => 'delivered', 'expires_at' => null]);
        $this->signInAs($this->staffUser('preparer'));

        $response = $this->get('/equipe/commandes')->assertOk()
            ->assertSeeInOrder([$this->order($soon)->number, $this->order($late)->number])
            ->assertDontSee($this->order($done)->number);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->get('/equipe/commandes?etat=toutes')->assertSee($this->order($done)->number);
        $this->get('/equipe/commandes?etat=n-importe-quoi')->assertDontSee($this->order($done)->number);
        $this->get('/equipe')->assertSee('2 à traiter');
    }

    public function test_the_owner_follows_an_order_to_delivery_and_records_the_payment(): void
    {
        $id = $this->makeOrder();
        $courier = $this->staffUser('courier');
        $this->signInAs($this->staffUser('owner'));
        $url = "/equipe/commandes/$id";

        $this->get($url)->assertOk()->assertSee('Confirmer la commande')->assertSee('Annuler la commande')->assertSee('https://wa.me/', false);
        $this->post("$url/statut", ['statut' => 'confirmed'])->assertSessionHas('succes');
        $this->post("$url/statut", ['statut' => 'delivering'])->assertSessionHasErrors(['commande' => 'Attribuez d’abord un livreur actif.']);
        $this->post("$url/livreur", ['livreur' => $courier->id])->assertSessionHas('succes');
        $this->post("$url/statut", ['statut' => 'delivering'])->assertSessionHas('succes');
        $this->post("$url/statut", ['statut' => 'delivered'])->assertSessionHas('succes');
        $this->get($url)->assertSee('Livrée mais pas entièrement payée');

        $payment = ['request_id' => 'essai-1', 'sens' => 'encaissement', 'montant' => '6 000', 'moyen' => 'cash', 'reference' => ''];
        $this->post("$url/paiement", $payment)->assertSessionHas('succes');
        $this->post("$url/paiement", $payment)->assertSessionHas('succes'); // double envoi : compté une fois

        $this->assertSame(['delivered', 6000], [$this->order($id)->status, (int) $this->order($id)->amount_paid]);
        $this->get($url)->assertDontSee('Livrée mais pas entièrement payée')->assertSee('Historique');
    }

    public function test_a_pending_order_without_an_account_asks_the_team_to_check_with_the_customer(): void
    {
        $id = $this->makeOrder();
        $this->signInAs($this->staffUser('owner'));
        $this->get("/equipe/commandes/$id")->assertDontSee('Commande sans compte');

        DB::table('orders')->where('id', $id)->update(['user_id' => null]);
        $this->get("/equipe/commandes/$id")->assertOk()->assertSee('Commande sans compte');

        $this->post("/equipe/commandes/$id/statut", ['statut' => 'confirmed'])->assertSessionHas('succes');
        $this->get("/equipe/commandes/$id")->assertOk()->assertDontSee('Commande sans compte');
    }

    public function test_unreadable_or_incomplete_payments_are_refused_in_french(): void
    {
        $id = $this->makeOrder();
        $this->signInAs($this->staffUser('manager'));
        $send = fn (array $values) => $this->post("/equipe/commandes/$id/paiement", $values + ['request_id' => 'essai', 'sens' => 'encaissement', 'montant' => '1000', 'moyen' => 'cash']);

        $send(['montant' => 'abc'])->assertSessionHasErrors(['amount']);
        $send(['montant' => 'abc', 'sens' => 'remboursement'])->assertSessionHasErrors(['amount']);
        $send(['montant' => '-50'])->assertSessionHasErrors(['amount']);
        $send(['moyen' => 'orange_money'])->assertSessionHasErrors(['reference']);
        $send(['sens' => 'remboursement'])->assertSessionHasErrors(['commande']);

        $this->assertSame(0, DB::table('payments')->count());
    }

    public function test_cancelling_needs_a_reason_and_restores_the_stock_once(): void
    {
        $id = $this->makeOrder(3);
        $this->signInAs($this->staffUser('owner'));

        $this->post("/equipe/commandes/$id/annuler", ['motif' => '  '])->assertSessionHasErrors(['commande']);
        $this->assertSame('pending', $this->order($id)->status);

        $this->post("/equipe/commandes/$id/annuler", ['motif' => 'Demande du client'])->assertSessionHas('succes');
        $this->post("/equipe/commandes/$id/annuler", ['motif' => 'Encore'])->assertSessionHas('succes');

        $this->assertSame(['cancelled', 10, 1], [$this->order($id)->status, $this->stockOfOrder($id), $this->restockMovements($id)]);
    }

    public function test_a_preparer_confirms_but_cannot_cancel_or_handle_money(): void
    {
        $id = $this->makeOrder();
        $this->signInAs($this->staffUser('preparer'));
        $url = "/equipe/commandes/$id";

        $this->get($url)->assertOk()->assertSee('Confirmer la commande')->assertDontSee('Annuler la commande')->assertDontSee('Enregistrer l’écriture');
        $this->post("$url/annuler", ['motif' => 'Interdit'])->assertForbidden();
        $this->post("$url/paiement", ['request_id' => 'x', 'montant' => '100', 'moyen' => 'cash'])->assertForbidden();
        $this->post("$url/statut", ['statut' => 'confirmed'])->assertSessionHas('succes');

        $this->assertSame(['confirmed', 0], [$this->order($id)->status, DB::table('payments')->count()]);
    }

    public function test_a_courier_only_sees_and_delivers_their_own_orders(): void
    {
        $courier = $this->staffUser('courier');
        [$mine, $other] = [$this->makeOrder(), $this->makeOrder()];
        DB::table('orders')->where('id', $mine)->update(['status' => 'confirmed', 'courier_id' => $courier->id, 'contact' => 'prive@example.test']);
        DB::table('orders')->where('id', $other)->update(['status' => 'confirmed']);
        $this->signInAs($courier);

        $this->get('/equipe/commandes?etat=toutes')->assertOk()->assertSee('Mes livraisons')
            ->assertSee($this->order($mine)->number)->assertDontSee($this->order($other)->number);
        $this->get("/equipe/commandes/$other")->assertNotFound();
        $this->post("/equipe/commandes/$other/statut", ['statut' => 'delivering'])->assertForbidden();

        $this->get("/equipe/commandes/$mine")->assertOk()->assertSee('Partir en livraison')->assertSee('Reste à encaisser')
            ->assertDontSee('prive@example.test')->assertDontSee('Historique')->assertDontSee('Annuler la commande')
            // Le livreur a un message neutre, pas ceux que prépare l'équipe.
            ->assertSee(rawurlencode('je suis le livreur'), false)->assertDontSee('Un message est préparé');
        $this->post("/equipe/commandes/$mine/livreur", ['livreur' => $courier->id])->assertForbidden();
        $this->post("/equipe/commandes/$mine/annuler", ['motif' => 'x'])->assertForbidden();
        $this->post("/equipe/commandes/$mine/statut", ['statut' => 'delivering'])->assertSessionHas('succes');
        $this->post("/equipe/commandes/$mine/statut", ['statut' => 'delivered', 'montant' => '0'])->assertRedirect('/equipe/commandes');

        // Terminée : elle sort de ses livraisons.
        $this->get("/equipe/commandes/$mine")->assertNotFound();
    }

    public function test_customers_and_google_sessions_stay_out(): void
    {
        $id = $this->makeOrder();
        $this->get('/equipe/commandes')->assertRedirect();

        foreach ([[User::factory()->create()->refresh(), Identity::GOOGLE], [$this->staffUser('owner'), Identity::GOOGLE]] as [$user, $provider]) {
            $this->signInAs($user, $provider);
            $this->get('/equipe/commandes')->assertForbidden();
            $this->get("/equipe/commandes/$id")->assertForbidden();
            $this->post("/equipe/commandes/$id/statut", ['statut' => 'confirmed'])->assertForbidden();
        }
        $this->assertSame('pending', $this->order($id)->status);
    }

    public function test_the_note_cannot_inject_code_into_the_page(): void
    {
        $id = $this->makeOrder();
        DB::table('orders')->where('id', $id)->update(['note' => '<script>alert(1)</script>']);
        $this->signInAs($this->staffUser('owner'));

        $this->get("/equipe/commandes/$id")->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_the_home_counts_open_orders_by_zone_and_leaves_out_finished_ones(): void
    {
        [$a, $b, $done] = [$this->makeOrder(), $this->makeOrder(), $this->makeOrder()];
        $zone = $this->makeZone(['name' => 'Zone essai Bastos']);
        DB::table('orders')->whereIn('id', [$a, $b, $done])->update(['delivery_zone_id' => $zone]);
        DB::table('orders')->where('id', $done)->update(['status' => 'delivered']);
        $this->signInAs($this->staffUser('manager'));

        $page = $this->get('/equipe')->assertOk()->assertSee('data-rideau', false);
        $this->assertMatchesRegularExpression('/Zone essai Bastos<\/span>.*?>2<\/span>/s', $page->getContent());
    }

    public function test_the_open_list_reads_step_by_step_and_a_confirmed_order_arrives_in_its_new_step(): void
    {
        [$pending, $other] = [$this->makeOrder(), $this->makeOrder()];
        DB::table('orders')->where('id', $other)->update(['status' => 'confirmed']);
        $this->signInAs($this->staffUser('preparer'));

        $this->get('/equipe/commandes')
            ->assertSeeInOrder(['<h2', 'En attente de confirmation', $this->order($pending)->number, 'Confirmer la commande', '<h2', 'Confirmée', $this->order($other)->number], false)
            ->assertDontSee('data-arrivee', false);

        $this->from('/equipe/commandes')->post("/equipe/commandes/$pending/statut", ['statut' => 'confirmed'])
            ->assertRedirect('/equipe/commandes')->assertSessionHas('arrivee', $pending);
        $this->assertSame('confirmed', $this->order($pending)->status);
        $this->get('/equipe/commandes')->assertSee('data-arrivee', false)->assertDontSee('Confirmer la commande');
    }

    public function test_orders_received_after_the_alert_are_marked_new_and_a_courier_gets_no_confirm_button(): void
    {
        [$old, $new] = [$this->makeOrder(), $this->makeOrder()];
        $this->signInAs($this->staffUser('owner'));

        $page = $this->get("/equipe/commandes?depuis=$old")->assertOk();
        $this->assertSame(1, substr_count($page->getContent(), 'data-nouvelle'));
        $page->assertSeeInOrder(['data-nouvelle', $this->order($new)->number], false);
        $this->get('/equipe/commandes?depuis=abc')->assertOk()->assertDontSee('data-nouvelle', false);

        $courier = $this->staffUser('courier');
        DB::table('orders')->where('id', $new)->update(['status' => 'confirmed', 'courier_id' => $courier->id]);
        $this->signInAs($courier);
        $this->get('/equipe/commandes')->assertSee($this->order($new)->number)->assertDontSee('Confirmer la commande');
    }
}
