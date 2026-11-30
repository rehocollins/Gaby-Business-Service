<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\Support\RunsWorkers;
use Tests\TestCase;

/** Actions réellement simultanées sur des commandes existantes. */
class OrderLifecycleConcurrencyTest extends TestCase
{
    use DatabaseMigrations, MakesOrders, MakesShopData, RunsWorkers;

    public function test_simultaneous_cancellations_restock_only_once(): void
    {
        $actors = [$this->makeStaff('owner')->id, $this->makeStaff('manager')->id];

        for ($round = 0; $round < 3; $round++) {
            $order = $this->makeOrder();
            $outcomes = $this->race(array_map(
                fn (int $i) => ['cancel', ['actor' => $actors[$i % 2], 'order' => $order]], range(0, 4),
            ));

            $this->assertSame(['ALREADY_CANCELLED' => 4, 'CANCELLED' => 1], $outcomes);
            $this->assertSame(10, $this->stockOfOrder($order));
            $this->assertSame(1, $this->restockMovements($order));
        }
    }

    public function test_confirmation_and_expiry_at_the_same_time_give_one_coherent_result(): void
    {
        $manager = $this->makeStaff('manager')->id;

        for ($round = 0; $round < 5; $round++) {
            $order = $this->makeOrder();
            DB::table('orders')->where('id', $order)->update(['expires_at' => now()->subMinute()]);

            $outcomes = $this->race([
                ['confirm', ['actor' => $manager, 'order' => $order]],
                ['expire', ['order' => $order]],
            ]);
            $status = $this->order($order)->status;

            if ($status === 'confirmed') {
                $this->assertSame(['CONFIRMED' => 1, 'NOT_EXPIRED' => 1], $outcomes);
                $this->assertSame([8, 0], [$this->stockOfOrder($order), $this->restockMovements($order)]);
            } else {
                $this->assertSame('cancelled', $status);
                $this->assertSame(['EXPIRED' => 1, 'REJECTED:transition_not_allowed' => 1], $outcomes);
                $this->assertSame([10, 1], [$this->stockOfOrder($order), $this->restockMovements($order)]);
            }
        }
    }

    public function test_cancellation_and_expiry_at_the_same_time_restock_once(): void
    {
        $manager = $this->makeStaff('manager')->id;

        for ($round = 0; $round < 3; $round++) {
            $order = $this->makeOrder();
            DB::table('orders')->where('id', $order)->update(['expires_at' => now()->subMinute()]);

            $outcomes = $this->race([
                ['cancel', ['actor' => $manager, 'order' => $order]],
                ['expire', ['order' => $order]],
            ]);

            $this->assertContains($outcomes, [
                ['CANCELLED' => 1, 'NOT_EXPIRED' => 1],
                ['ALREADY_CANCELLED' => 1, 'EXPIRED' => 1],
            ]);
            $this->assertSame([10, 1], [$this->stockOfOrder($order), $this->restockMovements($order)]);
        }
    }

    public function test_cancellations_and_new_orders_on_the_same_item_keep_stock_exact(): void
    {
        $manager = $this->makeStaff('manager')->id;
        $variant = $this->makeVariant(['stock' => 10]);
        $existing = [$this->makeOrder(2, $variant), $this->makeOrder(2, $variant), $this->makeOrder(2, $variant)];
        $zone = $this->makeZone();

        $jobs = array_map(fn (int $order) => ['cancel', ['actor' => $manager, 'order' => $order]], $existing);
        for ($i = 0; $i < 3; $i++) {
            $jobs[] = ['create', ['user' => $this->makeCustomer()->id, 'input' => $this->orderInput($variant, 1, $zone, 3500)]];
        }

        $this->assertSame(['CANCELLED' => 3, 'CREATED' => 3], $this->race($jobs));

        $stock = (int) DB::table('product_variants')->where('id', $variant)->value('stock');
        $this->assertSame(7, $stock);                                       // 10 - 3 nouvelles unités
        $this->assertSame($stock - 10, (int) DB::table('stock_movements')->sum('delta'));
    }
}
