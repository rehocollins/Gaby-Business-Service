<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Catalog\CatalogRefused;
use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\OrderExport;
use App\Domain\Orders\OrderMessage;
use App\Domain\Payments\Balance;
use App\Domain\Payments\RecordPayment;
use App\Domain\Returns\ProcessReturn;
use App\Domain\Returns\TransferCredit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Retours, reports et reçus (docs/retours.md et docs/espace-client.md). */
class ReturnsAndReceiptsTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase;

    private User $owner;

    private ProcessReturn $returns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->staffUser('owner');
        $this->returns = app(ProcessReturn::class);
    }

    public function test_each_unit_is_worth_what_was_paid_even_below_the_wholesale_quantity(): void
    {
        // 12 unités à 2 000 (gros), livraison 1 000, payées : exemple des documents.
        [$id, $item, $variant] = $this->delivered(12, paid: 25000);

        $return = $this->open($id, [$item => 11]);
        $this->assertSame(22000, $this->returns->estimate($return));
        $this->returns->decide($this->owner->id, $return, true, 'Défaut inventé');
        $this->returns->receive($this->owner->id, $return, [$this->line($return) => 'resellable']);

        $order = $this->order($id);
        $this->assertSame([22000, 25000], [(int) $order->returned_amount, (int) $order->total]);
        $this->assertSame(-22000, Balance::of($order));
        $this->assertSame(11, $this->stock($variant) - 38); // 50 au départ, 12 vendues, 11 rendues
        $this->assertDatabaseHas('stock_movements', ['reason' => 'return', 'delta' => 11, 'order_id' => $id]);

        // Après remboursement : plus rien à payer ni à rendre.
        app(RecordPayment::class)->handle($this->owner->id, $id, ['request_id' => 'rembourse-1', 'amount' => -22000, 'method' => 'cash']);
        $this->assertSame(0, Balance::of($this->order($id)));
        $this->assertSame(3000, app(OrderExport::class)->report()['totals']['amount']);
    }

    public function test_a_reception_counts_once_and_a_damaged_item_does_not_go_back_to_stock(): void
    {
        [$id, $item, $variant] = $this->delivered(3);
        $return = $this->open($id, [$item => 2]);

        $this->refused(fn () => $this->returns->receive($this->owner->id, $return, []), 'accepté');
        $this->returns->decide($this->owner->id, $return, true, 'Accord inventé');
        $this->returns->receive($this->owner->id, $return, []);
        $this->refused(fn () => $this->returns->receive($this->owner->id, $return, [$this->line($return) => 'resellable']), 'une seule fois');

        $this->assertSame([5000, 47, 'damaged'], [(int) $this->order($id)->returned_amount, $this->stock($variant), DB::table('return_items')->value('condition')]);
        $this->assertDatabaseMissing('stock_movements', ['reason' => 'return']);
    }

    public function test_a_line_can_never_be_returned_twice_over_and_only_delivered_orders_are_concerned(): void
    {
        [$id, $item] = $this->delivered(3);
        $first = $this->open($id, [$item => 2]);
        $this->refused(fn () => $this->open($id, [$item => 2]), 'Quantité');
        $this->returns->decide($this->owner->id, $first, false, 'Refus inventé');
        $this->open($id, [$item => 3]); // le retour refusé ne compte pas
        $this->refused(fn () => $this->open($id, [$item => 1]), 'Quantité');
        $this->refused(fn () => $this->returns->decide($this->owner->id, $first, true, 'x'), 'déjà changé');

        $pending = $this->makeOrder();
        $line = DB::table('order_items')->where('order_id', $pending)->value('id');
        $this->refused(fn () => $this->open($pending, [$line => 1]), 'livrée');
        $this->refused(fn () => $this->open($id, []), 'au moins un article');
    }

    public function test_successive_returns_with_a_discount_give_back_exactly_what_was_paid(): void
    {
        [$id, $item] = $this->delivered(3); // 7 500 d'articles
        DB::table('orders')->where('id', $id)->update(['discount_amount' => 1000, 'total' => 7500]); // 6 500 d'articles payés

        $amounts = [];
        foreach ([1, 1, 1] as $quantity) {
            $return = $this->open($id, [$item => $quantity]);
            $this->returns->decide($this->owner->id, $return, true, 'ok');
            $this->returns->receive($this->owner->id, $return, []);
            $amounts[] = (int) DB::table('returns')->where('id', $return)->value('merchandise_amount');
        }

        $this->assertSame(6500, array_sum($amounts));
        $this->assertSame([2167, 2167, 2166], $amounts);
    }

    public function test_the_delivery_fee_is_given_back_case_by_case_once_with_a_reason(): void
    {
        [$id, $item] = $this->delivered(3);
        $first = $this->open($id, [$item => 1]);
        $second = $this->open($id, [$item => 1]);
        foreach ([$first, $second] as $return) {
            $this->returns->decide($this->owner->id, $return, true, 'ok');
        }

        $this->refused(fn () => $this->returns->receive($this->owner->id, $first, [], 1001, 'trop'), 'Frais');
        $this->refused(fn () => $this->returns->receive($this->owner->id, $first, [], 500, ''), 'Frais');
        $this->returns->receive($this->owner->id, $first, [], 1000, 'Erreur de la boutique (inventée)');
        $this->refused(fn () => $this->returns->receive($this->owner->id, $second, [], 100, 'encore'), 'une seule fois');

        $this->assertSame(3500, (int) $this->order($id)->returned_amount);
    }

    public function test_roles_are_checked_on_direct_requests(): void
    {
        [$id, $item] = $this->delivered(3);
        $form = ['request_id' => (string) Str::uuid(), 'motif_retour' => 'Motif inventé', 'rendre' => [$item => ['quantite' => '1', 'raison' => 'shop']]];

        $this->signInAs($this->staffUser('courier'));
        $this->post("/equipe/commandes/$id/retours", $form)->assertForbidden();
        $this->get('/equipe/retours')->assertForbidden();

        $this->signInAs($this->staffUser('preparer'));
        $this->post("/equipe/commandes/$id/retours", $form)->assertSessionHas('succes');
        $this->post("/equipe/commandes/$id/retours", $form)->assertSessionHas('succes'); // double envoi
        $return = (int) DB::table('returns')->sole()->id;
        $this->get('/equipe/retours')->assertOk()->assertSee('RET-');
        $this->get("/equipe/commandes/$id")->assertSee('Motif inventé')->assertDontSee('Accepter le retour')->assertDontSee('Reçu</a>', false);
        $this->post("/equipe/retours/$return/decision", ['decision' => 'accepter', 'note' => 'x'])->assertForbidden();
        $this->post("/equipe/retours/$return/reception", [])->assertForbidden();

        $this->signInAs($this->staffUser('manager'));
        $this->get("/equipe/commandes/$id")->assertSee('Accepter le retour')->assertSee('2'."\u{202F}".'500');
        $this->post("/equipe/retours/$return/decision", ['decision' => 'accepter', 'note' => 'Accord inventé'])->assertSessionHas('succes');
        $change = DB::table('order_events')->find($this->order($id)->to_inform_event_id);
        $this->assertStringContainsString('est accepté', OrderMessage::toCustomer($this->order($id), $change));
        $this->post("/equipe/retours/$return/reception", ['etat' => [$this->line($return) => 'resellable']])->assertSessionHas('succes');
        $this->get("/equipe/commandes/$id")->assertSee('Montant rendu');
    }

    public function test_a_credit_moves_only_between_orders_of_the_same_customer_within_limits_and_once(): void
    {
        [$from, $item] = $this->delivered(3, paid: 8500);
        $return = $this->open($from, [$item => 2]);
        $this->returns->decide($this->owner->id, $return, true, 'ok');
        $this->returns->receive($this->owner->id, $return, []); // 5 000 à rembourser
        $to = $this->makeOrder();    // 6 000 à payer, autre client
        $transfer = app(TransferCredit::class);
        $this->refused(fn () => $transfer->handle($this->owner->id, $from, $to, 1000, 'r1'), 'même client');

        DB::table('orders')->where('id', $to)->update(['user_id' => $this->order($from)->user_id]);
        foreach ([0, 5001] as $wrong) {
            $this->refused(fn () => $transfer->handle($this->owner->id, $from, $to, $wrong, "r-$wrong"), 'Montant');
        }
        $this->assertTrue($transfer->handle($this->owner->id, $from, $to, 4000, 'r2'));
        $this->assertFalse($transfer->handle($this->owner->id, $from, $to, 4000, 'r2'));

        $this->assertSame([-1000, 2000], [Balance::of($this->order($from)), Balance::of($this->order($to))]);
        $this->assertSame([-4000, 4000], DB::table('payments')->where('method', 'transfer')->orderBy('id')->pluck('amount')->map(fn ($a) => (int) $a)->all());
        $this->refused(fn () => $transfer->handle($this->staffUser('preparer')->id, $from, $to, 100, 'r3'), 'droit');
        // « Report » ne s'enregistre pas à la main comme un paiement.
        $this->signInAs($this->owner);
        $this->post("/equipe/commandes/$to/paiement", ['request_id' => 'a-la-main', 'sens' => 'encaissement', 'montant' => '10', 'moyen' => 'transfer'])->assertSessionHasErrors();
    }

    public function test_a_receipt_and_the_order_detail_are_only_for_that_customer_and_cash_staff(): void
    {
        [$id] = $this->delivered(3, paid: 1000);
        $payment = DB::table('payments')->value('id');
        $number = $this->order($id)->number;
        $customer = User::find($this->order($id)->user_id);
        DB::table('order_events')->insert(['order_id' => $id, 'user_id' => $this->owner->id, 'type' => 'courier', 'reason' => 'Note interne secrète', 'created_at' => now()]);

        $this->get("/recu/$payment")->assertNotFound();
        $this->get("/compte/commandes/$number")->assertNotFound();
        $this->signInAs($this->makeCustomer(), Identity::GOOGLE);
        $this->get("/recu/$payment")->assertNotFound();
        $this->get("/compte/commandes/$number")->assertNotFound();
        $this->signInAs($this->staffUser('preparer'));
        $this->get("/recu/$payment")->assertNotFound();

        $this->signInAs($customer, Identity::GOOGLE);
        $receipt = $this->get("/recu/$payment")->assertOk()->assertSee('REC-')->assertSee('n’est pas une facture')->assertSee('Restait à payer');
        $this->assertStringContainsString('no-store', $receipt->headers->get('Cache-Control'));
        $this->get("/compte/commandes/$number")->assertOk()->assertSee('Voir le reçu')->assertDontSee('Note interne secrète')->assertDontSee($this->owner->name);
        $this->get('/compte')->assertSee('Détail, suivi et reçus');

        $this->signInAs($this->owner);
        $this->get("/recu/$payment")->assertOk();
        $this->get('/recu/999999')->assertNotFound();
    }

    /** Commande livrée de $quantity unités à 2 500 (2 000 dès 12), livraison 1 000. @return array{0: int, 1: int, 2: int} */
    private function delivered(int $quantity, int $paid = 0): array
    {
        $variant = $this->makeVariant(['stock' => 50]);
        $total = ($quantity >= 12 ? 2000 : 2500) * $quantity + 1000;
        $id = app(CreateOrder::class)->handle($this->makeCustomer()->id, $this->orderInput($variant, $quantity, $this->makeZone(), $total))['order_id'];
        DB::table('orders')->where('id', $id)->update(['status' => 'delivered', 'expires_at' => null]);
        if ($paid > 0) {
            app(RecordPayment::class)->handle($this->owner->id, $id, ['request_id' => "paie-$id", 'amount' => $paid, 'method' => 'cash']);
        }

        return [$id, (int) DB::table('order_items')->where('order_id', $id)->value('id'), $variant];
    }

    /** @param  array<int, int>  $quantities */
    private function open(int $order, array $quantities): int
    {
        return $this->returns->open($this->owner->id, $order, (string) Str::uuid(), 'Motif inventé',
            array_map(fn (int $q) => ['quantity' => $q, 'reason_type' => 'shop'], $quantities));
    }

    private function line(int $return): int
    {
        return (int) DB::table('return_items')->where('return_id', $return)->value('id');
    }

    private function stock(int $variant): int
    {
        return (int) DB::table('product_variants')->where('id', $variant)->value('stock');
    }

    private function refused(callable $action, string $about): void
    {
        try {
            $action();
        } catch (CatalogRefused $e) {
            $this->assertStringContainsString($about, $e->getMessage());

            return;
        }
        $this->fail("Refus attendu : $about");
    }
}
