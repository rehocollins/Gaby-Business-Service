<?php

namespace Tests\Feature;

use App\Domain\Discounts\Discounts;
use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\ExpireOrders;
use App\Domain\Orders\OrderMessage;
use App\Domain\Orders\UpdateOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Codes de réduction (docs/commandes.md). */
class DiscountCodeTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase;

    private User $owner;

    private int $variant;

    private int $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->staffUser('owner');
        $this->variant = $this->makeVariant(['stock' => 100, 'price' => 2500, 'wholesale_price' => 2000, 'min_wholesale_qty' => 12]);
        $this->zone = $this->makeZone(['fee' => 1000, 'free_above' => 24000]);
    }

    public function test_the_discount_adds_to_wholesale_rounds_down_and_never_touches_delivery(): void
    {
        $this->code(['code' => 'PROMO15', 'type' => 'percent', 'value' => 15]);

        // 12 × 2 000 = 24 000 : livraison gratuite calculée AVANT la réduction (3 600).
        $id = $this->place(12, 20400, ['discount_code' => ' promo15 ']);

        $order = $this->order($id);
        $this->assertSame([24000, 3600, 0, 20400, 'PROMO15'], [(int) $order->subtotal, (int) $order->discount_amount, (int) $order->delivery_fee, (int) $order->total, $order->discount_code]);
        $this->assertStringContainsString('Réduction (PROMO15) : −3', OrderMessage::fromCustomer($order, []));
        $this->assertSame(7, Discounts::amount(['type' => 'percent', 'value' => 15], 49)); // 7,35 → 7

        $this->code(['code' => 'GROS', 'type' => 'fixed', 'value' => 999999]);
        $this->assertSame(1000, (int) $this->order($this->place(1, 1000, ['discount_code' => 'GROS']))->total); // jamais plus que les articles
    }

    public function test_limits_dates_and_minimum_are_checked_again_by_the_server(): void
    {
        $this->code(['code' => 'UNEFOIS', 'type' => 'fixed', 'value' => 500, 'max_uses' => 1]);
        $this->code(['code' => 'MINIMUM', 'type' => 'fixed', 'value' => 500, 'min_subtotal' => 10000]);
        $this->code(['code' => 'DEMAIN', 'type' => 'fixed', 'value' => 500, 'starts_on' => now('Africa/Douala')->addDay()->format('Y-m-d')]);
        $this->code(['code' => 'CLIENT', 'type' => 'fixed', 'value' => 500, 'max_uses_per_customer' => 1]);

        $this->place(1, 3000, ['discount_code' => 'UNEFOIS']);
        foreach (['UNEFOIS', 'MINIMUM', 'DEMAIN', 'INCONNU'] as $code) {
            $this->refusedCode(fn () => $this->place(1, 3000, ['discount_code' => $code]));
        }
        $customer = $this->makeCustomer()->id;
        $this->place(1, 3000, ['discount_code' => 'CLIENT'], $customer);
        $this->refusedCode(fn () => $this->place(1, 3000, ['discount_code' => 'CLIENT'], $customer));
        $this->place(1, 3000, ['discount_code' => 'CLIENT']); // un autre client

        $this->assertSame(3, DB::table('orders')->count());
    }

    public function test_a_use_is_given_back_once_on_cancellation_or_expiry(): void
    {
        $this->code(['code' => 'RENDU', 'type' => 'fixed', 'value' => 500, 'max_uses' => 5]);
        [$cancelled, $expired] = [$this->place(1, 3000, ['discount_code' => 'RENDU']), $this->place(1, 3000, ['discount_code' => 'RENDU'])];
        $used = fn () => (int) DB::table('discount_codes')->value('used_count');
        $this->assertSame(2, $used());

        app(CancelOrder::class)->handle($this->owner->id, $cancelled, 'Essai');
        app(CancelOrder::class)->handle($this->owner->id, $cancelled, 'Essai');
        $this->assertSame(1, $used());
        DB::table('orders')->where('id', $expired)->update(['expires_at' => now()->subMinute()]);
        app(ExpireOrders::class)->expire($expired);
        $this->assertSame(0, $used());
    }

    public function test_a_changed_order_recomputes_with_frozen_terms_and_drops_a_code_whose_minimum_is_lost(): void
    {
        $this->code(['code' => 'DIXPC', 'type' => 'percent', 'value' => 10, 'min_subtotal' => 7000]);
        $id = $this->place(4, 10000, ['discount_code' => 'DIXPC']); // 10 000 − 1 000 + 1 000
        DB::table('discount_codes')->update(['value' => 50, 'active' => false]);

        $this->change($id, 6);
        $this->assertSame([1500, 14500], [(int) $this->order($id)->discount_amount, (int) $this->order($id)->total]);

        $result = $this->change($id, 2);
        $order = $this->order($id);
        $this->assertSame([0, 6000, null], [(int) $order->discount_amount, (int) $order->total, $order->discount_code]);
        $this->assertSame(0, $result['after']['discount_amount']);
        $this->assertSame(0, (int) DB::table('discount_codes')->value('used_count'));
    }

    public function test_the_cart_estimate_shows_the_discount_or_the_reason_of_a_refusal(): void
    {
        $this->code(['code' => 'DEVIS', 'type' => 'fixed', 'value' => 700, 'min_subtotal' => 2000]);
        $slug = DB::table('products')->join('product_variants', 'product_variants.product_id', '=', 'products.id')->where('product_variants.id', $this->variant)->value('slug');
        $quote = fn (string $code) => $this->postJson('/panier/devis', ['items' => [['p' => $slug, 'v' => $this->variant, 'q' => 1]], 'discount_code' => $code]);

        $quote('devis')->assertOk()->assertJson(['total_amount' => 1800, 'discount_message' => 'Code appliqué.']);
        $quote('FAUX')->assertJson(['total_amount' => 2500, 'discount' => null, 'discount_message' => 'Ce code n’est pas valable.']);
    }

    public function test_only_the_owner_and_manager_manage_codes_and_wrong_ones_are_refused(): void
    {
        $form = ['code' => 'ESSAI-1', 'type' => 'percent', 'value' => '10'];
        $this->signInAs($this->staffUser('manager'));
        $this->post('/equipe/codes', $form)->assertSessionHas('succes');
        $this->post('/equipe/codes', $form)->assertSessionHasErrors(['code']);
        foreach (['code' => 'a b', 'value' => '95', 'ends_on' => '2026-13-01', 'max_uses' => '0'] as $field => $wrong) {
            $this->post('/equipe/codes', [$field => $wrong] + ['code' => 'AUTRE'] + $form)->assertSessionHasErrors([$field]);
        }
        $id = DB::table('discount_codes')->value('id');
        $this->put("/equipe/codes/$id", ['active' => '0'])->assertSessionHas('succes');
        $this->get('/equipe/codes')->assertSee('désactivé');
        $this->signInAs($this->staffUser('preparer'));
        $this->get('/equipe/codes')->assertForbidden();
        $this->post('/equipe/codes', $form)->assertForbidden();
        $this->assertSame(1, DB::table('discount_codes')->count());
    }

    private function code(array $values): void
    {
        app(Discounts::class)->create($this->owner->id, $values + ['min_subtotal' => null, 'max_uses' => null, 'max_uses_per_customer' => null, 'starts_on' => '', 'ends_on' => '']);
    }

    private function place(int $quantity, int $total, array $extra = [], ?int $customer = null): int
    {
        return app(CreateOrder::class)->handle($customer ?? $this->makeCustomer()->id, $this->orderInput($this->variant, $quantity, $this->zone, $total, $extra))['order_id'];
    }

    private function change(int $id, int $quantity): array
    {
        $o = $this->order($id);
        $input = ['version' => UpdateOrder::version($o), 'lines' => [$this->variant => $quantity], 'reason' => 'Essai', 'customer_agreed' => '1',
            'fulfillment_method' => 'delivery', 'delivery_zone_id' => $o->delivery_zone_id, 'city' => 'Yaoundé', 'neighborhood' => $o->neighborhood, 'landmark' => $o->landmark,
            'contact' => $o->contact, 'first_name' => $o->first_name, 'last_name' => $o->last_name, 'whatsapp_phone' => $o->whatsapp_phone, 'payment_choice' => $o->payment_choice];
        $service = app(UpdateOrder::class);
        $total = $service->handle($this->owner->id, $id, $input, preview: true)['after']['total'];

        return $service->handle($this->owner->id, $id, $input + ['expected_total' => $total]);
    }

    private function refusedCode(callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('discount_code', $e->errors());

            return;
        }
        $this->fail('Refus du code attendu.');
    }
}
