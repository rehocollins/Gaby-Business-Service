<?php

namespace Tests\Feature;

use App\Domain\Delivery\CourierCash;
use App\Domain\Delivery\ValidateCollection;
use App\Domain\Orders\AssignCourier;
use App\Domain\Orders\OrderMessage;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\UpdateOrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Date prévue, échecs de livraison et argent déclaré par les livreurs (docs/livraisons.md). */
class DeliveryFollowUpTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase;

    private User $owner;

    private User $courier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->staffUser('owner');
        $this->courier = $this->staffUser('courier');
    }

    public function test_a_planned_date_is_kept_and_a_new_one_is_to_be_told_to_the_customer(): void
    {
        $id = $this->confirmed();
        $today = now('Africa/Douala')->format('Y-m-d');
        $later = now('Africa/Douala')->addDays(3)->format('Y-m-d');
        $this->signInAs($this->staffUser('preparer'));
        $url = "/equipe/commandes/$id/livreur";

        foreach (['2020-01-01', '2026-02-30', 'demain'] as $wrong) {
            $this->post($url, ['livreur' => $this->courier->id, 'date' => $wrong])->assertSessionHasErrors(['commande']);
        }
        $this->post($url, ['livreur' => $this->courier->id, 'date' => $today])->assertSessionHas('succes');
        $this->post($url, ['livreur' => $this->courier->id, 'date' => $later])->assertSessionHas('succes');

        $this->assertSame($later, $this->order($id)->delivery_date);
        $change = DB::table('order_events')->find($this->order($id)->to_inform_event_id);
        $this->assertSame('schedule', $change->type);
        $this->assertStringContainsString('est prévue le '.now('Africa/Douala')->addDays(3)->format('d/m/Y'), OrderMessage::toCustomer($this->order($id), $change));
    }

    public function test_failures_are_kept_without_touching_the_stock_and_two_absences_leave_the_decision_to_a_manager(): void
    {
        $id = $this->delivering();
        $stock = $this->stockOfOrder($id);
        $this->signInAs($this->courier);
        $url = "/equipe/commandes/$id/tentative";

        $this->post($url, ['resultat' => 'refused', 'motif' => '', 'echecs' => 0])->assertSessionHasErrors(['commande']);
        $this->post($url, ['resultat' => 'perdu', 'motif' => 'x', 'echecs' => 0])->assertSessionHasErrors(['commande']);
        $this->post($url, ['resultat' => 'absent', 'motif' => '', 'echecs' => 0])->assertSessionHas('succes');
        $this->post($url, ['resultat' => 'absent', 'motif' => '', 'echecs' => 0])->assertSessionHasErrors(['commande']); // double appui
        $change = DB::table('order_events')->find($this->order($id)->to_inform_event_id);
        $this->assertStringContainsString('n’avons pas pu vous livrer', str_replace("'", '’', OrderMessage::toCustomer($this->order($id), $change)));
        $this->post($url, ['resultat' => 'absent', 'motif' => 'Toujours absent (inventé)', 'echecs' => 1])->assertSessionHas('succes');

        $this->assertSame(['delivering', $stock, 2], [$this->order($id)->status, $this->stockOfOrder($id), DB::table('delivery_attempts')->where('order_id', $id)->count()]);
        $this->signInAs($this->owner);
        $this->get("/equipe/commandes/$id")->assertSee('Deux absences')->assertSee('Toujours absent (inventé)')->assertSee('Échec de livraison');
        $this->get('/equipe/commandes')->assertSee('Échecs de livraison');

        // Un autre livreur, ou une commande pas partie : refus.
        $this->signInAs($this->staffUser('courier'));
        $this->post($url, ['resultat' => 'absent', 'motif' => '', 'echecs' => 2])->assertForbidden();
        $this->signInAs($this->owner);
        $this->post('/equipe/commandes/'.$this->confirmed().'/tentative', ['resultat' => 'absent', 'motif' => '', 'echecs' => 0])->assertSessionHasErrors(['commande']);
    }

    public function test_what_a_courier_declares_is_not_a_payment_until_checked_and_counts_only_once(): void
    {
        $id = $this->delivering(); // total 6 000
        $this->signInAs($this->courier);
        $status = "/equipe/commandes/$id/statut";

        $this->get("/equipe/commandes/$id")->assertSee('Ce que vous avez reçu')->assertSee('value="6000"', false)->assertSee('Appeler');
        $this->post($status, ['statut' => 'delivered'])->assertSessionHasErrors(['commande']);
        $this->post($status, ['statut' => 'delivered', 'montant' => '5000', 'moyen' => 'chèque'])->assertSessionHasErrors(['commande']);
        $this->post($status, ['statut' => 'delivered', 'montant' => 'beaucoup', 'moyen' => 'cash'])->assertSessionHasErrors(['commande']);
        $this->assertSame('delivering', $this->order($id)->status);
        $this->post($status, ['statut' => 'delivered', 'montant' => '5 000', 'moyen' => 'cash'])->assertRedirect('/equipe/commandes');

        $this->assertSame([0, 'delivered'], [(int) $this->order($id)->amount_paid, $this->order($id)->status]);
        $this->assertDatabaseCount('payments', 0);
        $collection = DB::table('courier_collections')->sole();
        $this->assertSame([6000, 5000, 'cash'], [(int) $collection->due_amount, (int) $collection->declared_amount, $collection->method]);
        $day = app(CourierCash::class)->summary()[0];
        $this->assertSame([6000, 5000, 0, 5000], [$day['due'], $day['declared'], $day['received'], $day['waiting']]);

        // Le livreur et le préparateur n'ont pas accès à la vérification.
        foreach ([$this->courier, $this->staffUser('preparer')] as $other) {
            $this->signInAs($other);
            $this->get('/equipe/argent-livreurs')->assertForbidden();
            $this->post("/equipe/argent-livreurs/$collection->id", ['recu' => '5000', 'moyen' => 'cash'])->assertForbidden();
        }

        $this->signInAs($this->staffUser('manager'));
        $this->get('/equipe/argent-livreurs')->assertOk()->assertSee($this->order($id)->number)->assertSee('Pas encore remis');
        $url = "/equipe/argent-livreurs/$collection->id";
        $this->post($url, ['recu' => '4500', 'moyen' => 'cash'])->assertSessionHasErrors(['commande']); // écart sans explication
        $this->post($url, ['recu' => '4500', 'moyen' => 'orange_money', 'ecart' => 'Écart inventé'])->assertSessionHasErrors(['commande']); // sans référence
        $this->assertDatabaseCount('payments', 0);
        $this->post($url, ['recu' => '4500', 'moyen' => 'cash', 'ecart' => 'Écart inventé'])->assertSessionHas('succes');
        $this->post($url, ['recu' => '4500', 'moyen' => 'cash', 'ecart' => 'Écart inventé'])->assertSessionHas('succes');

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(4500, (int) $this->order($id)->amount_paid);
        $day = app(CourierCash::class)->summary()[0];
        $this->assertSame([4500, -500, 0], [$day['received'], $day['gap'], $day['waiting']]);
    }

    public function test_nothing_received_creates_no_payment_and_a_paid_order_needs_no_declaration(): void
    {
        $nothing = $this->delivering();
        app(UpdateOrderStatus::class)->handle($this->courier->id, $nothing, OrderStatus::Delivered, ['amount' => 0, 'method' => null]);
        $collection = DB::table('courier_collections')->sole();
        $this->assertNull($collection->method);
        $this->assertTrue(app(ValidateCollection::class)->handle($this->owner->id, $collection->id, 0, '', '', ''));
        $this->assertDatabaseCount('payments', 0);

        $paid = $this->delivering();
        DB::table('orders')->where('id', $paid)->update(['amount_paid' => $this->order($paid)->total]);
        app(UpdateOrderStatus::class)->handle($this->courier->id, $paid, OrderStatus::Delivered);
        $this->assertDatabaseCount('courier_collections', 1);
    }

    public function test_the_round_is_sorted_by_planned_date(): void
    {
        [$later, $sooner] = [$this->confirmed(), $this->confirmed()];
        $assign = app(AssignCourier::class);
        $assign->handle($this->owner->id, $later, $this->courier->id, now('Africa/Douala')->addDays(2)->format('Y-m-d'));
        $assign->handle($this->owner->id, $sooner, $this->courier->id, now('Africa/Douala')->format('Y-m-d'));
        $this->signInAs($this->courier);

        $this->get('/equipe/commandes')->assertOk()
            ->assertSeeInOrder([$this->order($sooner)->number, $this->order($later)->number])
            ->assertSee('Quartier fictif')->assertSee('Repère fictif')->assertSee('href="tel:', false);
    }

    private function confirmed(): int
    {
        $id = $this->makeOrder();
        app(UpdateOrderStatus::class)->handle($this->owner->id, $id, OrderStatus::Confirmed);

        return $id;
    }

    private function delivering(): int
    {
        $id = $this->confirmed();
        app(AssignCourier::class)->handle($this->owner->id, $id, $this->courier->id);
        app(UpdateOrderStatus::class)->handle($this->owner->id, $id, OrderStatus::Delivering);

        return $id;
    }
}
