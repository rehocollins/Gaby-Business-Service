<?php

namespace App\Domain\Orders;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Annule les commandes en attente, SANS paiement enregistré, dont l'échéance est passée. */
final class ExpireOrders
{
    /**
     * Une transaction par commande : un échec n'empêche pas les autres.
     *
     * @return array{expired: int, failed: int}
     */
    public function handle(): array
    {
        $result = ['expired' => 0, 'failed' => 0];

        // Simple liste de candidates : chaque condition est revérifiée sous verrou.
        $this->due(DB::table('orders'))->orderBy('id')->select('id')->chunkById(200, function ($candidates) use (&$result) {
            foreach ($candidates as $candidate) {
                try {
                    $result['expired'] += $this->expire((int) $candidate->id) ? 1 : 0;
                } catch (Throwable $e) {
                    $result['failed']++;
                    report($e);
                }
            }
        });

        return $result;
    }

    /** @return bool faux si la commande n'est plus à expirer (confirmée, payée, déjà annulée…) */
    public function expire(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId) {
            $order = $this->due(DB::table('orders')->where('id', $orderId))->lockForUpdate()->first();
            if (! $order) {
                return false;
            }
            OrderCanceller::cancelLocked($order, OrderCanceller::EXPIRED, null, null);

            return true;
        }, 5);
    }

    private function due(Builder $query): Builder
    {
        return $query->where('status', OrderStatus::Pending->value)
            ->where('amount_paid', 0)
            ->where('expires_at', '<=', now());
    }
}
