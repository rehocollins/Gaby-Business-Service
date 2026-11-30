<?php

namespace App\Domain\Payments;

use App\Domain\Orders\OrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Solde d'une commande : montant dû moins montant net encaissé.
 * Positif : reste à payer. Nul : à jour. Négatif : à rembourser.
 */
final class Balance
{
    public const TO_PAY = 'to_pay';

    public const SETTLED = 'settled';

    public const TO_REFUND = 'to_refund';

    /** Même règle que due(), en SQL. Les casts évitent les soustractions non signées. */
    private const BALANCE_SQL = "(CASE WHEN status = 'cancelled' THEN CAST(cancellation_fee AS SIGNED)
        ELSE CAST(total AS SIGNED) - CAST(returned_amount AS SIGNED) END) - CAST(amount_paid AS SIGNED)";

    public static function due(object $order): int
    {
        return $order->status === OrderStatus::Cancelled->value
            ? (int) $order->cancellation_fee
            : (int) $order->total - (int) $order->returned_amount;
    }

    public static function of(object $order): int
    {
        return self::due($order) - (int) $order->amount_paid;
    }

    public static function state(object $order): string
    {
        return match (self::of($order) <=> 0) {
            1 => self::TO_PAY,
            0 => self::SETTLED,
            -1 => self::TO_REFUND,
        };
    }

    /** Commandes sur lesquelles de l'argent reste à rendre. */
    public static function ordersToRefund(): Builder
    {
        return DB::table('orders')->whereRaw(self::BALANCE_SQL.' < 0');
    }

    /** Commandes livrées ou retirées mais pas entièrement payées. « Livrée » ne veut pas dire « payée ». */
    public static function deliveredWithAmountDue(): Builder
    {
        return DB::table('orders')->where('status', OrderStatus::Delivered->value)->whereRaw(self::BALANCE_SQL.' > 0');
    }
}
