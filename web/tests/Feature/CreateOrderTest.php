<?php

namespace Tests\Feature;

use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\OrderRejected;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\MakesShopData;
use Tests\TestCase;

class CreateOrderTest extends TestCase
{
    use MakesShopData, RefreshDatabase;

    public function test_it_records_the_order_with_frozen_prices_and_updates_stock(): void
    {
        $this->freezeSecond();
        $user = $this->makeCustomer();
        $variant = $this->makeVariant(['stock' => 20]);
        $zone = $this->makeZone();

        $result = $this->create()->handle($user->id, $this->orderInput($variant, 12, $zone, 25000));

        $this->assertTrue($result['created']);
        $order = DB::table('orders')->find($result['order_id']);
        $this->assertSame(sprintf('GBS-%06d', $order->id), $order->number);
        $this->assertSame([24000, 1000, 25000, 'pending', 0], [
            (int) $order->subtotal, (int) $order->delivery_fee, (int) $order->total, $order->status, (int) $order->amount_paid,
        ]);
        $this->assertSame(now()->addHours(48)->format('Y-m-d H:i:s'), $order->expires_at);
        $this->assertSame(8, $this->stock($variant));
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'unit_price' => 2000, 'retail_price' => 2500, 'quantity' => 12]);
        $this->assertDatabaseHas('stock_movements', ['order_id' => $order->id, 'delta' => -12, 'reason' => 'order']);

        DB::table('product_variants')->where('id', $variant)->update(['price' => 9999]);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'retail_price' => 2500]);
    }

    public function test_repeating_the_same_request_returns_the_same_order_and_debits_once(): void
    {
        $user = $this->makeCustomer();
        $variant = $this->makeVariant(['stock' => 10]);
        $input = $this->orderInput($variant, 2, $this->makeZone(), 6000);

        $first = $this->create()->handle($user->id, $input);
        $second = $this->create()->handle($user->id, $input);

        $this->assertSame($first['order_id'], $second['order_id']);
        $this->assertFalse($second['created']);
        $this->assertSame(8, $this->stock($variant));
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_request_ids_are_case_sensitive_and_scoped_to_the_customer(): void
    {
        $variant = $this->makeVariant();
        $zone = $this->makeZone();
        $a = $this->makeCustomer();
        $b = $this->makeCustomer();
        $input = $this->orderInput($variant, 1, $zone, 3500, ['request_id' => 'abc']);

        $this->create()->handle($a->id, $input);
        $this->assertTrue($this->create()->handle($a->id, ['request_id' => 'ABC'] + $input)['created']);
        $this->assertTrue($this->create()->handle($b->id, $input)['created']);
    }

    public function test_a_fourth_pending_order_is_refused_but_a_confirmed_one_does_not_count(): void
    {
        $user = $this->makeCustomer();
        $variant = $this->makeVariant();
        $zone = $this->makeZone();
        for ($i = 0; $i < 3; $i++) {
            $this->create()->handle($user->id, $this->orderInput($variant, 1, $zone, 3500));
        }

        $this->assertRejected(OrderRejected::PENDING_LIMIT, $user->id, $this->orderInput($variant, 1, $zone, 3500));

        DB::table('orders')->orderBy('id')->limit(1)->update(['status' => 'confirmed']);
        $this->assertTrue($this->create()->handle($user->id, $this->orderInput($variant, 1, $zone, 3500))['created']);
    }

    public function test_a_changed_price_creates_nothing_and_reports_the_new_total(): void
    {
        $user = $this->makeCustomer();
        $variant = $this->makeVariant(['price' => 2600, 'stock' => 10]);

        $e = $this->assertRejected(OrderRejected::CART_CHANGED, $user->id, $this->orderInput($variant, 1, $this->makeZone(), 3500));

        $this->assertSame(3600, $e->details['total']);
        $this->assertNothingRecorded($variant, 10);
    }

    public function test_one_unavailable_line_rejects_the_whole_order(): void
    {
        $user = $this->makeCustomer();
        $zone = $this->makeZone();
        $good = $this->makeVariant(['stock' => 10]);
        $short = $this->makeVariant(['stock' => 1]);
        $hidden = $this->makeVariant([], ['published' => false]);
        $removed = $this->makeVariant([], ['deleted_at' => now()]);
        $inactive = $this->makeVariant(['active' => false]);

        $e = $this->assertRejected(OrderRejected::CART_CHANGED, $user->id, $this->orderInput($good, 1, $zone, 1, [
            'items' => array_map(fn ($id) => ['variant_id' => $id, 'quantity' => 2], [$good, $short, $hidden, $removed, $inactive, 999999]),
        ]));

        $this->assertEqualsCanonicalizing([$short, $hidden, $removed, $inactive, 999999], array_column($e->details['problems'], 'variant_id'));
        $this->assertNothingRecorded($good, 10);
    }

    public function test_delivery_is_free_from_the_zone_threshold(): void
    {
        $user = $this->makeCustomer();
        $variant = $this->makeVariant();
        $zone = $this->makeZone(['fee' => 1500, 'free_above' => 5000]);

        $result = $this->create()->handle($user->id, $this->orderInput($variant, 2, $zone, 5000));

        $this->assertDatabaseHas('orders', ['id' => $result['order_id'], 'delivery_fee' => 0, 'delivery_base_fee' => 1500]);
    }

    public function test_pickup_is_free_and_stores_no_delivery_address(): void
    {
        $user = $this->makeCustomer();
        $variant = $this->makeVariant();
        $location = DB::table('pickup_locations')->insertGetId(['name' => 'Point fictif', 'address' => 'Adresse fictive']);

        $result = $this->create()->handle($user->id, $this->orderInput($variant, 1, 0, 2500, [
            'fulfillment_method' => 'pickup', 'pickup_location_id' => $location,
        ]));

        $this->assertDatabaseHas('orders', [
            'id' => $result['order_id'], 'delivery_fee' => 0, 'pickup_name' => 'Point fictif',
            'city' => null, 'neighborhood' => null, 'delivery_zone_id' => null,
        ]);
    }

    public function test_an_inactive_zone_or_pickup_location_is_refused(): void
    {
        $user = $this->makeCustomer();
        $variant = $this->makeVariant(['stock' => 5]);

        $this->assertRejected(OrderRejected::DELIVERY_UNAVAILABLE, $user->id,
            $this->orderInput($variant, 1, $this->makeZone(['active' => false]), 3500));
        $this->assertNothingRecorded($variant, 5);
    }

    public function test_a_disabled_account_cannot_order(): void
    {
        $user = $this->makeCustomer();
        $user->forceFill(['disabled_at' => now()])->save();
        $variant = $this->makeVariant();

        $this->assertRejected(OrderRejected::ACCOUNT_DISABLED, $user->id, $this->orderInput($variant, 1, $this->makeZone(), 3500));
    }

    public function test_invalid_input_is_refused(): void
    {
        $user = $this->makeCustomer();
        $variant = $this->makeVariant();
        $valid = $this->orderInput($variant, 1, $this->makeZone(), 3500);
        $line = ['variant_id' => $variant, 'quantity' => 1];

        $cases = [
            'autre ville' => ['city' => 'Douala'],
            'sans repère' => ['landmark' => ''],
            'quantité nulle' => ['items' => [['variant_id' => $variant, 'quantity' => 0]]],
            'quantité négative' => ['items' => [['variant_id' => $variant, 'quantity' => -3]]],
            'quantité décimale' => ['items' => [['variant_id' => $variant, 'quantity' => 1.5]]],
            'variante en double' => ['items' => [$line, $line]],
            'panier vide' => ['items' => []],
            'paiement inconnu' => ['payment_choice' => 'gratuit'],
            'identifiant de demande invalide' => ['request_id' => "a' OR 1=1"],
        ];

        foreach ($cases as $label => $change) {
            try {
                $this->create()->handle($user->id, array_merge($valid, $change));
                $this->fail("Accepté à tort : $label");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_server_values_sent_by_the_browser_are_ignored(): void
    {
        $user = $this->makeCustomer();
        $other = $this->makeCustomer();
        $variant = $this->makeVariant();

        $result = $this->create()->handle($user->id, $this->orderInput($variant, 1, $this->makeZone(), 3500, [
            'user_id' => $other->id, 'status' => 'delivered', 'total' => 1, 'subtotal' => 1, 'amount_paid' => 3500,
            'delivery_fee' => 0, 'items' => [['variant_id' => $variant, 'quantity' => 1, 'unit_price' => 1]],
        ]));

        $this->assertDatabaseHas('orders', [
            'id' => $result['order_id'], 'user_id' => $user->id, 'status' => 'pending',
            'total' => 3500, 'amount_paid' => 0, 'delivery_fee' => 1000,
        ]);
        $this->assertDatabaseHas('order_items', ['order_id' => $result['order_id'], 'unit_price' => 2500]);
    }

    public function test_a_failure_in_the_middle_records_nothing(): void
    {
        $user = $this->makeCustomer();
        $variant = $this->makeVariant(['stock' => 10]);
        $zone = $this->makeZone();
        // Provoque une erreur à la dernière écriture, après la commande et le stock.
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'update `product_variants`')) {
                throw new \RuntimeException('panne simulée');
            }
        });

        try {
            $this->create()->handle($user->id, $this->orderInput($variant, 2, $zone, 6000));
            $this->fail('La panne aurait dû interrompre la commande.');
        } catch (\RuntimeException $e) {
            $this->assertSame('panne simulée', $e->getMessage());
        }

        $this->assertNothingRecorded($variant, 10);
    }

    public function test_two_root_categories_cannot_share_a_name(): void
    {
        DB::table('categories')->insert(['name' => 'Épices', 'slug' => 'a']);
        $this->expectException(QueryException::class);
        DB::table('categories')->insert(['name' => 'Épices', 'slug' => 'b']);
    }

    private function create(): CreateOrder
    {
        return app(CreateOrder::class);
    }

    private function stock(int $variantId): int
    {
        return (int) DB::table('product_variants')->where('id', $variantId)->value('stock');
    }

    /** @param array<string, mixed> $input */
    private function assertRejected(string $reason, int $userId, array $input): OrderRejected
    {
        try {
            $this->create()->handle($userId, $input);
        } catch (OrderRejected $e) {
            $this->assertSame($reason, $e->reason);

            return $e;
        }
        $this->fail("La commande aurait dû être refusée ($reason).");
    }

    private function assertNothingRecorded(int $variantId, int $stock): void
    {
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame($stock, $this->stock($variantId));
    }
}
