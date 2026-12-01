<?php

namespace App\Domain\Orders;

use App\Domain\Payments\Balance;
use App\Domain\Staff\Role;
use App\Domain\Stock\Lots;
use Illuminate\Support\Facades\DB;

/** Passages de statut, hors annulation (voir CancelOrder). */
final class UpdateOrderStatus
{
    /**
     * @param  ?array{amount: int, method: ?string}  $collection  la somme que le livreur déclare avoir reçue
     * @return bool faux si la commande avait déjà ce statut (double clic) : rien n'est réécrit
     */
    public function handle(int $actorId, int $orderId, OrderStatus $to, ?array $collection = null): bool
    {
        // L'annulation rétablit le stock : elle ne passe jamais par ici.
        if ($to === OrderStatus::Cancelled || $to === OrderStatus::Pending) {
            throw new OrderActionRefused(OrderActionRefused::TRANSITION_NOT_ALLOWED);
        }

        return DB::transaction(function () use ($actorId, $orderId, $to, $collection) {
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
            // Un lot bloqué ou périmé ne part pas : la commande est d'abord modifiée ou annulée.
            if (in_array($to, [OrderStatus::Delivering, OrderStatus::Ready, OrderStatus::Delivered], true) && Lots::orderIsHeld($orderId)) {
                throw new OrderActionRefused(OrderActionRefused::LOT_HELD);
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

            if ($role === Role::Courier && $to === OrderStatus::Delivered && Balance::of($order) > 0) {
                $this->declare($actorId, $order, $collection);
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

    /** La déclaration n'est pas un paiement : la commande reste à encaisser jusqu'à la vérification. */
    private function declare(int $courierId, object $order, ?array $collection): void
    {
        $amount = $collection['amount'] ?? -1;
        $method = $amount > 0 ? ($collection['method'] ?? null) : null;
        if ($amount < 0 || $amount > (int) config('shop.max_payment_amount') || ($amount > 0 && ! array_key_exists((string) $method, config('shop.payment_methods')))) {
            throw new OrderActionRefused(OrderActionRefused::COLLECTION_REQUIRED);
        }
        DB::table('courier_collections')->insert([
            'order_id' => $order->id, 'courier_id' => $courierId, 'due_amount' => Balance::of($order),
            'declared_amount' => $amount, 'method' => $method, 'declared_at' => now(),
        ]);
    }

    private function isActiveCourier(?int $courierId): bool
    {
        return $courierId !== null && DB::table('users')->where('id', $courierId)
            ->where('role', Role::Courier->value)->whereNull('disabled_at')->sharedLock()->exists();
    }
}
