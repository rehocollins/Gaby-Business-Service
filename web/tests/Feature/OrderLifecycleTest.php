<?php

namespace Tests\Feature;

use App\Domain\Orders\AssignCourier;
use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\ExpireOrders;
use App\Domain\Orders\OrderActionRefused;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\UpdateOrderStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use MakesOrders, MakesShopData, RefreshDatabase;

    // --- Statuts et rôles ---

    public function test_a_delivery_follows_its_whole_path_with_history(): void
    {
        $order = $this->makeOrder();
        $preparer = $this->makeStaff('preparer')->id;
        $courier = $this->makeStaff('courier')->id;

        $this->assertTrue($this->move($preparer, $order, OrderStatus::Confirmed));
        $this->assertNull($this->order($order)->expires_at);
        $this->refused(OrderActionRefused::COURIER_REQUIRED, fn () => $this->move($preparer, $order, OrderStatus::Delivering));

        app(AssignCourier::class)->handle($preparer, $order, $courier);
        $this->assertTrue($this->move($courier, $order, OrderStatus::Delivering));
        $this->assertTrue(app(UpdateOrderStatus::class)->handle($courier, $order, OrderStatus::Delivered, ['amount' => 0, 'method' => null]));

        $this->assertSame('delivered', $this->order($order)->status);
        $this->assertSame(8, $this->stockOfOrder($order));
        $this->assertSame(
            ['pending>confirmed', 'confirmed>delivering', 'delivering>delivered'],
            DB::table('order_events')->where('order_id', $order)->where('type', 'status')->orderBy('id')->get()
                ->map(fn ($e) => "$e->from_status>$e->to_status")->all(),
        );
    }

    public function test_a_pickup_uses_ready_and_never_delivering(): void
    {
        $order = $this->makeOrder(fulfillment: 'pickup');
        $manager = $this->makeStaff('manager')->id;
        $this->move($manager, $order, OrderStatus::Confirmed);

        $this->refused(OrderActionRefused::TRANSITION_NOT_ALLOWED, fn () => $this->move($manager, $order, OrderStatus::Delivering));
        $this->assertTrue($this->move($manager, $order, OrderStatus::Ready));
        $this->assertTrue($this->move($manager, $order, OrderStatus::Delivered));
    }

    public function test_steps_cannot_be_skipped_or_reversed_and_a_double_click_changes_nothing(): void
    {
        $order = $this->makeOrder();
        $owner = $this->makeStaff('owner')->id;

        $this->refused(OrderActionRefused::TRANSITION_NOT_ALLOWED, fn () => $this->move($owner, $order, OrderStatus::Delivered));
        $this->assertTrue($this->move($owner, $order, OrderStatus::Confirmed));
        $this->assertFalse($this->move($owner, $order, OrderStatus::Confirmed));
        $this->assertSame(1, DB::table('order_events')->where('order_id', $order)->count());
        $this->refused(OrderActionRefused::TRANSITION_NOT_ALLOWED, fn () => $this->move($owner, $order, OrderStatus::Pending));
        // L'annulation ne peut pas contourner le rétablissement du stock.
        $this->refused(OrderActionRefused::TRANSITION_NOT_ALLOWED, fn () => $this->move($owner, $order, OrderStatus::Cancelled));
    }

    public function test_customers_and_disabled_or_removed_staff_can_do_nothing(): void
    {
        $order = $this->makeOrder();
        $disabled = $this->makeStaff('owner');
        $disabled->forceFill(['disabled_at' => now()])->save();
        $removed = $this->makeStaff('manager');
        $removed->forceFill(['role' => 'customer'])->save();
        $customer = $this->order($order)->user_id;

        foreach ([$customer, $disabled->id, $removed->id, 999999] as $actor) {
            $this->refused(OrderActionRefused::FORBIDDEN, fn () => $this->move($actor, $order, OrderStatus::Confirmed));
            $this->refused(OrderActionRefused::FORBIDDEN, fn () => $this->cancel($actor, $order));
            $this->refused(OrderActionRefused::FORBIDDEN, fn () => app(AssignCourier::class)->handle($actor, $order, 1));
        }
        $this->assertSame('pending', $this->order($order)->status);
    }

    public function test_preparers_and_couriers_cannot_cancel(): void
    {
        $order = $this->makeOrder();

        foreach (['preparer', 'courier'] as $role) {
            $actor = $this->makeStaff($role)->id;
            $this->refused(OrderActionRefused::FORBIDDEN, fn () => $this->cancel($actor, $order));
        }
        $this->assertSame(8, $this->stockOfOrder($order));
    }

    public function test_a_courier_only_acts_on_assigned_deliveries_and_learns_nothing_else(): void
    {
        $order = $this->makeOrder();
        $manager = $this->makeStaff('manager')->id;
        $mine = $this->makeStaff('courier')->id;
        $other = $this->makeStaff('courier')->id;
        $this->move($manager, $order, OrderStatus::Confirmed);
        app(AssignCourier::class)->handle($manager, $order, $mine);

        $this->refused(OrderActionRefused::FORBIDDEN, fn () => $this->move($other, $order, OrderStatus::Delivering));
        $this->refused(OrderActionRefused::FORBIDDEN, fn () => $this->move($other, 999999, OrderStatus::Delivering));
        $this->refused(OrderActionRefused::FORBIDDEN, fn () => $this->move($mine, $order, OrderStatus::Confirmed));
        $this->refused(OrderActionRefused::FORBIDDEN, fn () => app(AssignCourier::class)->handle($mine, $order, $other));

        // Après réattribution, l'ancien livreur perd l'accès.
        app(AssignCourier::class)->handle($manager, $order, $other);
        $this->refused(OrderActionRefused::FORBIDDEN, fn () => $this->move($mine, $order, OrderStatus::Delivering));
        $this->assertTrue($this->move($other, $order, OrderStatus::Delivering));
    }

    public function test_only_an_active_courier_can_be_assigned_to_a_confirmed_delivery(): void
    {
        $manager = $this->makeStaff('manager')->id;
        $courier = $this->makeStaff('courier');
        $order = $this->makeOrder();
        $assign = fn (int $id, int $who) => app(AssignCourier::class)->handle($manager, $id, $who);

        $this->refused(OrderActionRefused::TRANSITION_NOT_ALLOWED, fn () => $assign($order, $courier->id));
        $this->move($manager, $order, OrderStatus::Confirmed);
        $this->refused(OrderActionRefused::INVALID_COURIER, fn () => $assign($order, $manager));

        $assign($order, $courier->id);
        $courier->forceFill(['disabled_at' => now()])->save();
        $this->refused(OrderActionRefused::COURIER_REQUIRED, fn () => $this->move($manager, $order, OrderStatus::Delivering));
        $this->refused(OrderActionRefused::INVALID_COURIER, fn () => $assign($order, $courier->id));
    }

    // --- Annulation ---

    public function test_cancelling_restores_stock_once_and_keeps_the_reason(): void
    {
        $order = $this->makeOrder(3);
        $manager = $this->makeStaff('manager')->id;
        $this->assertSame(7, $this->stockOfOrder($order));

        $this->assertTrue($this->cancel($manager, $order, '  Demande du client  '));
        $this->assertFalse($this->cancel($manager, $order));

        $this->assertSame(10, $this->stockOfOrder($order));
        $this->assertSame(1, $this->restockMovements($order));
        $this->assertSame(['cancelled', 'staff'], [$this->order($order)->status, $this->order($order)->cancel_reason]);
        $this->assertDatabaseHas('order_events', ['order_id' => $order, 'user_id' => $manager, 'reason' => 'Demande du client']);
    }

    public function test_a_reason_is_required(): void
    {
        $order = $this->makeOrder();

        $this->refused(OrderActionRefused::REASON_REQUIRED, fn () => $this->cancel($this->makeStaff('owner')->id, $order, '   '));
        $this->assertSame('pending', $this->order($order)->status);
    }

    public function test_every_line_is_restocked_even_if_the_product_was_withdrawn(): void
    {
        $first = $this->makeVariant(['stock' => 10]);
        $second = $this->makeVariant(['stock' => 10]);
        $order = app(CreateOrder::class)->handle($this->makeCustomer()->id, $this->orderInput($first, 1, $this->makeZone(), 8500, [
            'items' => [['variant_id' => $first, 'quantity' => 1], ['variant_id' => $second, 'quantity' => 2]],
        ]))['order_id'];
        DB::table('products')->update(['published' => false, 'deleted_at' => now()]);

        $this->cancel($this->makeStaff('owner')->id, $order);

        $this->assertSame([10, 10], DB::table('product_variants')->orderBy('id')->pluck('stock')->map(fn ($s) => (int) $s)->all());
        $this->assertSame(2, $this->restockMovements($order));
    }

    public function test_a_delivery_under_way_needs_the_goods_back_and_a_delivered_order_is_final(): void
    {
        $order = $this->makeOrder();
        $manager = $this->makeStaff('manager')->id;
        $this->move($manager, $order, OrderStatus::Confirmed);
        app(AssignCourier::class)->handle($manager, $order, $this->makeStaff('courier')->id);
        $this->move($manager, $order, OrderStatus::Delivering);

        $this->refused(OrderActionRefused::GOODS_NOT_RETURNED, fn () => $this->cancel($manager, $order));
        $this->assertSame(8, $this->stockOfOrder($order));

        $this->move($manager, $order, OrderStatus::Delivered);
        $this->refused(OrderActionRefused::TRANSITION_NOT_ALLOWED, fn () => app(CancelOrder::class)->handle($manager, $order, 'essai', true));
        $this->assertSame(0, $this->restockMovements($order));
    }

    public function test_cancelling_after_return_of_goods_restocks(): void
    {
        $order = $this->makeOrder();
        $manager = $this->makeStaff('manager')->id;
        $this->move($manager, $order, OrderStatus::Confirmed);
        app(AssignCourier::class)->handle($manager, $order, $this->makeStaff('courier')->id);
        $this->move($manager, $order, OrderStatus::Delivering);

        $this->assertTrue(app(CancelOrder::class)->handle($manager, $order, 'client absent', true));
        $this->assertSame(10, $this->stockOfOrder($order));
    }

    public function test_cancelling_never_erases_what_was_paid(): void
    {
        $order = $this->makeOrder();
        DB::table('orders')->where('id', $order)->update(['amount_paid' => 6000]);

        $this->cancel($this->makeStaff('owner')->id, $order);

        // Montant dû nul (aucuns frais retenus) : les 6 000 restent à rembourser.
        $this->assertSame([6000, 0], [(int) $this->order($order)->amount_paid, (int) $this->order($order)->cancellation_fee]);
    }

    public function test_a_failure_during_cancellation_changes_nothing(): void
    {
        $order = $this->makeOrder();
        $manager = $this->makeStaff('manager')->id;
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into `order_events`')) {
                throw new \RuntimeException('panne simulée');
            }
        });

        try {
            $this->cancel($manager, $order);
            $this->fail('La panne aurait dû interrompre l\'annulation.');
        } catch (\RuntimeException $e) {
            $this->assertSame('panne simulée', $e->getMessage());
        }

        $this->assertSame('pending', $this->order($order)->status);
        $this->assertSame(8, $this->stockOfOrder($order));
        $this->assertSame(0, $this->restockMovements($order));
    }

    // --- Expiration ---

    public function test_an_order_expires_at_48_hours_and_not_a_second_before(): void
    {
        $this->freezeSecond();
        $order = $this->makeOrder();

        $this->travel(48 * 3600 - 1)->seconds();
        $this->assertSame(['expired' => 0, 'failed' => 0], app(ExpireOrders::class)->handle());

        $this->travel(1)->seconds();
        $this->assertSame(['expired' => 1, 'failed' => 0], app(ExpireOrders::class)->handle());
        $this->assertSame(['expired' => 0, 'failed' => 0], app(ExpireOrders::class)->handle());

        $this->assertSame(['cancelled', 'expired'], [$this->order($order)->status, $this->order($order)->cancel_reason]);
        $this->assertSame(10, $this->stockOfOrder($order));
        $this->assertSame(1, $this->restockMovements($order));
        $this->assertDatabaseHas('order_events', ['order_id' => $order, 'user_id' => null, 'to_status' => 'cancelled']);
    }

    public function test_confirmed_or_paid_orders_never_expire(): void
    {
        $confirmed = $this->makeOrder();
        $paid = $this->makeOrder();
        $this->move($this->makeStaff('manager')->id, $confirmed, OrderStatus::Confirmed);
        DB::table('orders')->where('id', $paid)->update(['amount_paid' => 1]);

        $this->travel(30)->days();

        $this->assertSame(['expired' => 0, 'failed' => 0], app(ExpireOrders::class)->handle());
        $this->assertFalse(app(ExpireOrders::class)->expire($paid));
        $this->assertSame(['confirmed', 'pending'], [$this->order($confirmed)->status, $this->order($paid)->status]);
        $this->assertSame(8, $this->stockOfOrder($paid));
    }

    public function test_an_expired_order_frees_a_place_under_the_pending_limit(): void
    {
        $order = $this->makeOrder();
        $this->travel(49)->hours();
        app(ExpireOrders::class)->handle();

        $user = (int) $this->order($order)->user_id;
        $this->assertSame(0, DB::table('orders')->where('user_id', $user)->where('status', 'pending')->count());
        $this->refused(
            OrderActionRefused::TRANSITION_NOT_ALLOWED,
            fn () => $this->move($this->makeStaff('manager')->id, $order, OrderStatus::Confirmed),
        );
    }

    public function test_one_failing_order_does_not_block_the_others(): void
    {
        $broken = $this->makeOrder();
        $healthy = $this->makeOrder();
        // La clé unique de remise en stock existe déjà : cette annulation échouera.
        $variant = DB::table('order_items')->where('order_id', $broken)->value('variant_id');
        DB::table('stock_movements')->insert([
            'variant_id' => $variant, 'delta' => 0, 'reason' => 'essai', 'request_id' => "cancel-$broken-$variant",
        ]);
        $this->travel(49)->hours();

        $this->assertSame(['expired' => 1, 'failed' => 1], app(ExpireOrders::class)->handle());

        $this->assertSame(['pending', 'cancelled'], [$this->order($broken)->status, $this->order($healthy)->status]);
        $this->assertSame(8, $this->stockOfOrder($broken));
    }

    public function test_the_artisan_command_expires_and_is_scheduled_every_fifteen_minutes(): void
    {
        $order = $this->makeOrder();
        $this->travel(49)->hours();

        $this->artisan('orders:expire')->expectsOutput('Commandes expirées : 1 ; échecs : 0')->assertExitCode(0);
        $this->assertSame('cancelled', $this->order($order)->status);

        $this->app->make(Kernel::class)->bootstrap();
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'orders:expire'));
        $this->assertSame(['*/15 * * * *'], $events->pluck('expression')->values()->all());
    }

    private function move(int $actor, int $order, OrderStatus $to): bool
    {
        return app(UpdateOrderStatus::class)->handle($actor, $order, $to);
    }

    private function cancel(int $actor, int $order, string $reason = 'essai'): bool
    {
        return app(CancelOrder::class)->handle($actor, $order, $reason);
    }

    private function refused(string $reason, \Closure $action): void
    {
        try {
            $action();
        } catch (OrderActionRefused $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }
        $this->fail("L'action aurait dû être refusée ($reason).");
    }
}
