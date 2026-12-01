<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesShopData;
use Tests\Support\RunsWorkers;
use Tests\TestCase;

/**
 * Commandes réellement simultanées : un processus et une connexion par tentative.
 * Les données doivent être validées en base, d'où DatabaseMigrations.
 */
class CreateOrderConcurrencyTest extends TestCase
{
    use DatabaseMigrations, MakesShopData, RunsWorkers;

    private const ROUNDS = 3;

    public function test_the_last_item_is_sold_only_once(): void
    {
        $variant = $this->makeVariant(['stock' => 1]);
        $zone = $this->makeZone();
        $users = array_map(fn () => $this->makeCustomer()->id, range(1, 6));

        for ($round = 0; $round < self::ROUNDS; $round++) {
            $this->reset($variant, 1);
            $outcomes = $this->orderRace(array_map(
                fn (int $user) => [$user, $this->orderInput($variant, 1, $zone, 3500)], $users,
            ));

            $this->assertSame(['CREATED' => 1, 'REJECTED:cart_changed' => 5], $outcomes);
            $this->assertState($variant, orders: 1, stock: 0);
        }
    }

    public function test_the_same_request_sent_at_once_creates_one_order(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $user = $this->makeCustomer()->id;
        $zone = $this->makeZone();

        for ($round = 0; $round < self::ROUNDS; $round++) {
            $this->reset($variant, 10);
            $input = $this->orderInput($variant, 1, $zone, 3500);
            $outcomes = $this->orderRace(array_fill(0, 5, [$user, $input]));

            $this->assertSame(['CREATED' => 1, 'DUPLICATE' => 4], $outcomes);
            $this->assertState($variant, orders: 1, stock: 9);
        }
    }

    public function test_simultaneous_requests_cannot_exceed_the_pending_limit(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $user = $this->makeCustomer()->id;
        $zone = $this->makeZone();

        for ($round = 0; $round < self::ROUNDS; $round++) {
            $this->reset($variant, 10);
            $outcomes = $this->orderRace(array_map(
                fn () => [$user, $this->orderInput($variant, 1, $zone, 3500)], range(1, 6),
            ));

            $this->assertSame(['CREATED' => 3, 'REJECTED:pending_limit' => 3], $outcomes);
            $this->assertState($variant, orders: 3, stock: 7);
        }
    }

    public function test_without_an_account_simultaneous_requests_keep_the_limit_and_the_single_order(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $zone = $this->makeZone();
        $guest = fn (array $input, string $token) => ['create', ['user' => null, 'input' => $input, 'guest' => str_repeat($token, 64)]];

        for ($round = 0; $round < self::ROUNDS; $round++) {
            // Six navigateurs différents, le même numéro WhatsApp.
            $this->reset($variant, 10);
            $outcomes = $this->race(array_map(
                fn (int $i) => $guest($this->orderInput($variant, 1, $zone, 3500), (string) $i), range(1, 6),
            ));
            $this->assertSame(['CREATED' => 3, 'REJECTED:pending_limit' => 3], $outcomes);
            $this->assertState($variant, orders: 3, stock: 7);

            // Un navigateur qui envoie cinq fois la même demande.
            $this->reset($variant, 10);
            $input = $this->orderInput($variant, 1, $zone, 3500);
            $outcomes = $this->race(array_fill(0, 5, $guest($input, 'a')));
            $this->assertSame(['CREATED' => 1, 'DUPLICATE' => 4], $outcomes);
            $this->assertState($variant, orders: 1, stock: 9);
        }
    }

    public function test_two_carts_with_the_same_items_in_opposite_order_both_succeed(): void
    {
        $first = $this->makeVariant(['stock' => 100]);
        $second = $this->makeVariant(['stock' => 100]);
        $zone = $this->makeZone();
        $users = array_map(fn () => $this->makeCustomer()->id, range(1, 4));

        $outcomes = $this->orderRace(array_map(function (int $i) use ($users, $first, $second, $zone) {
            $ids = $i % 2 ? [$first, $second] : [$second, $first];

            return [$users[$i], $this->orderInput($first, 1, $zone, 6000, [
                'items' => array_map(fn ($id) => ['variant_id' => $id, 'quantity' => 1], $ids),
            ])];
        }, range(0, 3)));

        $this->assertSame(['CREATED' => 4], $outcomes);
    }

    private function reset(int $variant, int $stock): void
    {
        DB::table('stock_movements')->delete();
        DB::table('order_items')->delete();
        DB::table('orders')->delete();
        DB::table('product_variants')->where('id', $variant)->update(['stock' => $stock]);
    }

    private function assertState(int $variant, int $orders, int $stock): void
    {
        $this->assertSame($orders, DB::table('orders')->count());
        $this->assertSame($stock, (int) DB::table('product_variants')->where('id', $variant)->value('stock'));
    }

    /** @param list<array{0: int, 1: array<string, mixed>}> $attempts */
    private function orderRace(array $attempts): array
    {
        return $this->race(array_map(fn (array $a) => ['create', ['user' => $a[0], 'input' => $a[1]]], $attempts));
    }
}
