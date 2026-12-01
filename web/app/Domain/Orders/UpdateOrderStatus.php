<?php

namespace App\Domain\Orders;

use App\Domain\Payments\Balance;
use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;

/** Passages de statut, hors annulation (voir CancelOrder). */
final class UpdateOrderStatus
{
    /**
     * @return bool faux si la commande avait déjà ce statut (double clic) : rien n'est réécrit
     */
    public function handle(int $actorId, int $orderId, OrderStatus $to): bool
    {
        // L'annulation rétablit le stock : elle ne passe jamais par ici.
        if ($to === OrderStatus::Cancelled || $to === OrderStatus::Pending) {
            throw new OrderActionRefused(OrderActionRefused::TRANSITION_NOT_ALLOWED);
        }

        return DB::transaction(function () use ($actorId, $orderId, $to) {
            $role = OrderGuard::actorRole($actorId);
            // Un livreur démarre et termine ses livraisons ; il ne confirme rien.
            if ($role === Role::Courier && ! in_array($to, [OrderStatus::Delivering, OrderStatus::Delivered], true)) {
                throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
            }
            $order = OrderGuard::lockOrder($orderId, $actorId, $role);

            $from = OrderStatus::from($order->status);
            if ($from === $to) {
                return false;
            }
            if (! $from->canBecome($to, $order->fulfillment_method)) {
                throw new OrderActionRefused(OrderActionRefused::TRANSITION_NOT_ALLOWED);
            }
            // Une expédition part par un transporteur, sans livreur, mais seulement une fois entièrement payée.
            // La commande est verrouillée : un remboursement simultané ne peut pas se glisser entre les deux.
            if ($to === OrderStatus::Delivering && $order->fulfillment_method === 'shipping') {
                if (Balance::of($order) > 0) {
                    throw new OrderActionRefused(OrderActionRefused::PAYMENT_REQUIRED);
                }
            } elseif ($to === OrderStatus::Delivering && ! $this->isActiveCourier($order->courier_id)) {
                throw new OrderActionRefused(OrderActionRefused::COURIER_REQUIRED);
            }

            DB::table('orders')->where('id', $orderId)->update([
                'status' => $to->value,
                'expires_at' => null,                // seule une commande en attente expire
                'updated_at' => now(),
            ]);
            OrderGuard::record($orderId, $actorId, 'status', $from->value, $to->value);

            return true;
        }, 5);
    }

    private function isActiveCourier(?int $courierId): bool
    {
        return $courierId !== null && DB::table('users')->where('id', $courierId)
            ->where('role', Role::Courier->value)->whereNull('disabled_at')->sharedLock()->exists();
    }
}
