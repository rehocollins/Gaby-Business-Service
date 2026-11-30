<?php

namespace Tests\Support;

use App\Domain\Orders\CreateOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Commandes et personnel fictifs. S'utilise avec MakesShopData. */
trait MakesOrders
{
    protected function makeStaff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    /** Commande en attente de $quantity unités d'une nouvelle variante (stock initial 10). */
    protected function makeOrder(int $quantity = 2, ?int $variantId = null, string $fulfillment = 'delivery'): int
    {
        $variantId ??= $this->makeVariant(['stock' => 10]);
        $extra = [];
        $fee = 1000;
        if ($fulfillment === 'pickup') {
            $location = DB::table('pickup_locations')->insertGetId(['name' => 'Point fictif', 'address' => 'Adresse fictive']);
            $extra = ['fulfillment_method' => 'pickup', 'pickup_location_id' => $location];
            $fee = 0;
        }

        return app(CreateOrder::class)->handle(
            $this->makeCustomer()->id,
            $this->orderInput($variantId, $quantity, $this->makeZone(), 2500 * $quantity + $fee, $extra),
        )['order_id'];
    }

    protected function order(int $id): object
    {
        return DB::table('orders')->find($id);
    }

    protected function stockOfOrder(int $orderId): int
    {
        $variant = DB::table('order_items')->where('order_id', $orderId)->value('variant_id');

        return (int) DB::table('product_variants')->where('id', $variant)->value('stock');
    }

    protected function restockMovements(int $orderId): int
    {
        return DB::table('stock_movements')->where('order_id', $orderId)->where('reason', 'cancellation')->count();
    }
}
