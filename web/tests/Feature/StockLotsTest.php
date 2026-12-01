<?php

namespace Tests\Feature;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Orders\AssignCourier;
use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\OrderActionRefused;
use App\Domain\Orders\OrderRejected;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\UpdateOrder;
use App\Domain\Orders\UpdateOrderStatus;
use App\Domain\Returns\ProcessReturn;
use App\Domain\Stock\AdjustStock;
use App\Domain\Stock\Lots;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Lots et péremption : le stock reste toujours égal à la somme des lots en vente. */
class StockLotsTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase;

    private User $owner;

    private Lots $lots;

    private int $variant;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->staffUser('owner');
        $this->lots = app(Lots::class);
        $this->variant = $this->makeVariant(['stock' => 10, 'wholesale_price' => null, 'min_wholesale_qty' => null]);
        $this->product = (int) DB::table('product_variants')->where('id', $this->variant)->value('product_id');
    }

    public function test_activation_splits_all_the_stock_into_lots(): void
    {
        $this->refused(fn () => $this->enable([['A', 40, 6], ['B', 90, 3]]), 'exactement');
        $this->refused(fn () => $this->enable([['A', 10, 10]]), 'trop proche'); // 10 jours, 30 exigés
        $this->enable([['A', 90, 6], ['B', 40, 4]]);

        $this->assertInvariant();
        $this->assertDatabaseCount('stock_lots', 2);
        $this->refused(fn () => app(AdjustStock::class)->handle($this->owner->id, $this->variant, 'add', 1, 'essai-ajustement-001'), 'suivi par lot');
    }

    public function test_the_lot_closest_to_its_date_leaves_first_and_a_cancellation_gives_the_units_back(): void
    {
        $this->enable([['LOIN', 200, 6], ['PROCHE', 40, 4]]);

        $order = $this->makeOrder(5, $this->variant);

        $this->assertSame(['PROCHE' => 0, 'LOIN' => 5], $this->quantities());
        $this->assertSame(['PROCHE' => 4, 'LOIN' => 1], $this->taken($order));
        $this->assertInvariant();

        app(CancelOrder::class)->handle($this->owner->id, $order, 'Essai');
        $this->assertSame(['PROCHE' => 4, 'LOIN' => 6], $this->quantities());
        $this->assertSame(10, $this->stock());
        $this->assertInvariant();
    }

    public function test_a_lot_too_close_to_its_date_is_never_sold_even_if_the_daily_task_is_late(): void
    {
        $this->enable([['COURT', 31, 8], ['LONG', 200, 2]]);
        $this->travel(2)->days(); // « COURT » n'a plus 30 jours devant lui

        try {
            $this->makeOrder(3, $this->variant);
            $this->fail('Le lot trop proche ne doit pas être vendu.');
        } catch (OrderRejected $e) {
            $this->assertSame(OrderRejected::CART_CHANGED, $e->reason);
        }
        $this->assertSame(10, $this->stock()); // la transaction refusée n'a rien retiré

        $this->artisan('lots:expire')->assertSuccessful();
        $this->artisan('lots:expire')->assertSuccessful();
        $this->assertSame(2, $this->stock());
        $this->assertSame(1, DB::table('stock_movements')->where('reason', 'expiry')->count());
        $this->assertInvariant();
    }

    public function test_a_blocked_lot_leaves_sale_at_once_holds_its_orders_and_lists_them(): void
    {
        $this->enable([['A', 40, 4], ['B', 200, 6]]);
        $order = $this->makeOrder(2, $this->variant);
        $lot = (int) DB::table('stock_lots')->where('lot_number', 'A')->value('id');
        $status = app(UpdateOrderStatus::class);
        $status->handle($this->owner->id, $order, OrderStatus::Confirmed);

        $this->refused(fn () => $this->lots->block($this->owner->id, $lot, true, ' '), 'motif');
        $this->lots->block($this->owner->id, $lot, true, 'Qualité (essai)');

        $this->assertSame(6, $this->stock());
        $this->assertInvariant();
        app(AssignCourier::class)->handle($this->owner->id, $order, $this->staffUser('courier')->id);
        try {
            $status->handle($this->owner->id, $order, OrderStatus::Delivering);
            $this->fail('Une commande retenue ne part pas.');
        } catch (OrderActionRefused $e) {
            $this->assertSame(OrderActionRefused::LOT_HELD, $e->reason);
        }
        $this->assertSame([$this->order($order)->number], $this->lots->orders($lot)->pluck('number')->all());
        $this->signInAs($this->owner);
        $this->get("/equipe/commandes/$order")->assertSee('lot bloqué ou périmé');
        $this->get("/equipe/lots/$lot")->assertOk()->assertSee($this->order($order)->number);

        // Annulée : les unités retournent dans le lot bloqué, pas en vente.
        app(CancelOrder::class)->handle($this->owner->id, $order, 'Rappel (essai)');
        $this->assertSame(6, $this->stock());
        $this->assertSame(4, $this->quantities()['A']);
        $this->assertInvariant();
    }

    public function test_changing_an_order_and_returning_goods_keep_stock_and_lots_equal(): void
    {
        $this->enable([['A', 40, 4], ['B', 200, 6]]);
        $order = $this->makeOrder(6, $this->variant);

        $this->change($order, 3);
        $this->assertSame(['A' => 1, 'B' => 6], $this->quantities());
        $this->assertInvariant();
        $this->change($order, 7);
        $this->assertSame(['A' => 0, 'B' => 3], $this->quantities());
        $this->assertInvariant();

        DB::table('orders')->where('id', $order)->update(['status' => 'delivered']);
        $returns = app(ProcessReturn::class);
        $item = (int) DB::table('order_items')->where('order_id', $order)->value('id');
        $this->lots->block($this->owner->id, (int) DB::table('stock_lots')->where('lot_number', 'A')->value('id'), true, 'Essai');
        $id = $returns->open($this->owner->id, $order, (string) Str::uuid(), 'Essai', [$item => ['quantity' => 5, 'reason_type' => 'shop']]);
        $returns->decide($this->owner->id, $id, true, 'ok');
        $returns->receive($this->owner->id, $id, [(int) DB::table('return_items')->value('id') => 'resellable']);

        // 4 viennent du lot A, bloqué : elles ne reviennent pas en vente ; 1 retourne dans B.
        $this->assertSame(['A' => 0, 'B' => 4], $this->quantities());
        $this->assertSame(4, $this->stock());
        $this->assertInvariant();
    }

    public function test_entries_and_counts_by_lot_and_roles(): void
    {
        $this->enable([['A', 40, 10]]);
        $lot = (int) DB::table('stock_lots')->value('id');
        $this->signInAs($this->staffUser('preparer'));
        $this->get("/equipe/produits/$this->product/lots")->assertOk()->assertDontSee('Bloquer le lot');
        $this->put("/equipe/lots/$lot", ['action' => 'bloquer', 'motif' => 'x'])->assertForbidden();
        $this->get("/equipe/lots/$lot")->assertForbidden();

        $this->signInAs($this->owner);
        $date = now('Africa/Douala')->addDays(90)->format('Y-m-d');
        $this->post("/equipe/variantes/$this->variant/lots", ['numero' => 'C', 'date' => $date, 'quantite' => '5'])->assertSessionHas('succes');
        $this->post("/equipe/variantes/$this->variant/lots", ['numero' => 'A', 'date' => $date, 'quantite' => '5'])->assertSessionHasErrors(['lots']);
        $this->put("/equipe/lots/$lot", ['action' => 'compter', 'compte' => '7', 'attendu' => '9'])->assertSessionHasErrors(['lots']);
        $this->put("/equipe/lots/$lot", ['action' => 'compter', 'compte' => '7', 'attendu' => '10'])->assertSessionHas('succes');

        $this->assertSame(12, $this->stock());
        $this->assertInvariant();
    }

    /** @param  list<array{0: string, 1: int, 2: int}>  $lots  numéro, jours avant péremption, quantité */
    private function enable(array $lots): void
    {
        $this->lots->enable($this->owner->id, $this->product, 30, [$this->variant => array_map(fn (array $l) => [
            'lot_number' => $l[0], 'expires_on' => now('Africa/Douala')->addDays($l[1])->format('Y-m-d'), 'quantity' => $l[2],
        ], $lots)]);
    }

    private function assertInvariant(): void
    {
        $sum = (int) DB::table('stock_lots')->where('variant_id', $this->variant)->whereNull('blocked_at')->whereNull('expired_at')->sum('quantity');
        $this->assertSame($this->stock(), $sum, 'Le stock doit être égal à la somme des lots en vente.');
    }

    private function stock(): int
    {
        return (int) DB::table('product_variants')->where('id', $this->variant)->value('stock');
    }

    /** @return array<string, int> */
    private function quantities(): array
    {
        return DB::table('stock_lots')->orderBy('expires_on')->pluck('quantity', 'lot_number')->map(fn ($q) => (int) $q)->all();
    }

    private function taken(int $order): array
    {
        return Lots::ofOrder($order)->flatten(1)->pluck('quantity', 'lot_number')->map(fn ($q) => (int) $q)->all();
    }

    private function change(int $id, int $quantity): void
    {
        $o = $this->order($id);
        $input = ['version' => UpdateOrder::version($o), 'lines' => [$this->variant => $quantity], 'reason' => 'Essai', 'customer_agreed' => '1',
            'fulfillment_method' => 'delivery', 'delivery_zone_id' => $o->delivery_zone_id, 'city' => 'Yaoundé', 'neighborhood' => $o->neighborhood, 'landmark' => $o->landmark,
            'contact' => $o->contact, 'first_name' => $o->first_name, 'last_name' => $o->last_name, 'whatsapp_phone' => $o->whatsapp_phone, 'payment_choice' => $o->payment_choice];
        $service = app(UpdateOrder::class);
        $total = $service->handle($this->owner->id, $id, $input, preview: true)['after']['total'];
        $service->handle($this->owner->id, $id, $input + ['expected_total' => $total]);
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
