<?php

namespace App\Domain\Orders;

use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;

/** Annulation par le propriétaire ou le gérant, avec un motif. */
final class CancelOrder
{
    /**
     * @param  bool  $goodsReturned  obligatoire pour une commande partie en livraison
     * @return bool faux si la commande était déjà annulée : le stock n'est pas rétabli deux fois
     */
    public function handle(int $actorId, int $orderId, string $reason, bool $goodsReturned = false): bool
    {
        $reason = trim($reason);

        return DB::transaction(function () use ($actorId, $orderId, $reason, $goodsReturned) {
            $role = OrderGuard::actorRole($actorId);
            if (! in_array($role, [Role::Owner, Role::Manager], true)) {
                throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
            }
            if ($reason === '' || mb_strlen($reason) > 1000) {
                throw new OrderActionRefused(OrderActionRefused::REASON_REQUIRED);
            }
            $order = OrderGuard::lockOrder($orderId, $actorId, $role);

            $from = OrderStatus::from($order->status);
            if ($from === OrderStatus::Cancelled) {
                return false;
            }
            if (! $from->canBecome(OrderStatus::Cancelled, $order->fulfillment_method)) {
                throw new OrderActionRefused(OrderActionRefused::TRANSITION_NOT_ALLOWED);
            }
            if ($from === OrderStatus::Delivering && ! $goodsReturned) {
                throw new OrderActionRefused(OrderActionRefused::GOODS_NOT_RETURNED);
            }

            OrderCanceller::cancelLocked($order, OrderCanceller::BY_STAFF, $actorId, $reason);

            return true;
        }, 5);
    }
}
