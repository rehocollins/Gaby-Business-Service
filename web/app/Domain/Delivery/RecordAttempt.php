<?php

namespace App\Domain\Delivery;

use App\Domain\Orders\OrderActionRefused;
use App\Domain\Orders\OrderGuard;
use App\Domain\Orders\OrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * Note un échec de livraison. La commande reste « en livraison » et le stock ne bouge pas.
 * Après deux absences, c'est le gérant ou le propriétaire qui décide : rien n'est annulé tout seul.
 */
final class RecordAttempt
{
    /** Motif demandé pour tous les résultats, sauf une simple absence. */
    public const RESULTS = ['absent' => 'Client absent ou injoignable', 'refused' => 'Refusée par le client', 'other' => 'Autre échec'];

    public const ABSENCES_BEFORE_DECISION = 2;

    /** @param  int  $seen  nombre d'échecs affichés à l'écran : un double appui n'en ajoute qu'un */
    public function handle(int $actorId, int $orderId, string $result, string $reason, int $seen): void
    {
        $reason = trim($reason);

        DB::transaction(function () use ($actorId, $orderId, $result, $reason, $seen) {
            $role = OrderGuard::actorRole($actorId);
            $order = OrderGuard::lockOrder($orderId, $actorId, $role);

            if ($order->fulfillment_method !== 'delivery' || $order->status !== OrderStatus::Delivering->value) {
                throw new OrderActionRefused(OrderActionRefused::TRANSITION_NOT_ALLOWED);
            }
            if (! array_key_exists($result, self::RESULTS) || mb_strlen($reason) > 500 || ($result !== 'absent' && $reason === '')) {
                throw new OrderActionRefused(OrderActionRefused::ATTEMPT_REASON_REQUIRED);
            }
            if (DB::table('delivery_attempts')->where('order_id', $orderId)->count() !== $seen) {
                throw new OrderActionRefused(OrderActionRefused::CHANGED);
            }

            DB::table('delivery_attempts')->insert([
                'order_id' => $orderId, 'courier_id' => $order->courier_id, 'user_id' => $actorId,
                'result' => $result, 'reason' => $reason === '' ? null : $reason, 'created_at' => now(),
            ]);
            DB::table('orders')->where('id', $orderId)->update(['updated_at' => now()]);
            OrderGuard::record($orderId, $actorId, 'attempt', reason: $reason === '' ? null : $reason, details: ['result' => $result]);
        }, 5);
    }
}
