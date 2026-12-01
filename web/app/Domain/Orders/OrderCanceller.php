<?php

namespace App\Domain\Orders;

use App\Domain\Discounts\Discounts;
use App\Domain\Stock\Lots;
use Illuminate\Support\Facades\DB;

/** Logique d'annulation partagée par CancelOrder et l'expiration. */
final class OrderCanceller
{
    public const BY_STAFF = 'staff';

    public const EXPIRED = 'expired';

    /**
     * Annule et rétablit le stock. L'appelant doit détenir le verrou de la
     * commande et avoir vérifié que le passage est autorisé.
     *
     * Aucun remboursement automatique : le montant dû devient nul, et ce qui a
     * été encaissé reste « à rembourser ». Aucuns frais retenus pour le moment :
     * les conditions de vente qui les permettraient ne sont pas encore publiées.
     */
    public static function cancelLocked(object $order, string $code, ?int $actorId, ?string $note): void
    {
        $now = now();
        DB::table('orders')->where('id', $order->id)->update([
            'status' => OrderStatus::Cancelled->value,
            'cancel_reason' => $code,
            'expires_at' => null,
            'updated_at' => $now,
        ]);

        Discounts::release($order->discount_code_id); // l'annulation n'arrive qu'une fois

        // Variantes verrouillées par identifiant croissant, comme à la création.
        $items = DB::table('order_items')->where('order_id', $order->id)->orderBy('variant_id')->get();
        foreach ($items as $item) {
            // Les unités d'un lot bloqué ou périmé retournent dans leur lot, pas dans la vente.
            $back = Lots::putBack((int) $item->id) ?? (int) $item->quantity;
            DB::table('product_variants')->where('id', $item->variant_id)->increment('stock', $back);
            DB::table('stock_movements')->insert([
                'variant_id' => $item->variant_id, 'delta' => $back, 'reason' => 'cancellation',
                'order_id' => $order->id, 'user_id' => $actorId,
                // Clé unique : la base elle-même refuse une seconde remise en stock.
                'request_id' => "cancel-{$order->id}-{$item->variant_id}",
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        OrderGuard::record($order->id, $actorId, 'status', $order->status, OrderStatus::Cancelled->value, $note, ['code' => $code]);
    }
}
