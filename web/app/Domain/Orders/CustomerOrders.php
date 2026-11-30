<?php

namespace App\Domain\Orders;

use App\Domain\Payments\Balance;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Les commandes d'un client, pour son espace. L'identifiant vient de la session.
 * Ne rend que ce qu'il peut voir : ni notes internes, ni noms du personnel.
 */
final class CustomerOrders
{
    public const PER_PAGE = 10;

    public function paginate(int $userId): LengthAwarePaginator
    {
        $page = DB::table('orders')->where('user_id', $userId)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['id', 'number', 'status', 'fulfillment_method', 'total', 'amount_paid', 'returned_amount', 'cancellation_fee', 'created_at'], 'commandes');

        $items = DB::table('order_items')->whereIn('order_id', collect($page->items())->pluck('id'))
            ->orderBy('id')->get(['order_id', 'product_name', 'variant_label', 'quantity'])->groupBy('order_id');

        return $page->through(fn (object $order) => [
            'number' => $order->number,
            'date' => $order->created_at,
            'status' => self::statusLabel(OrderStatus::from($order->status)),
            'total' => (int) $order->total,
            'balance' => Balance::of($order),
            'items' => $items->get($order->id, collect())->map(fn ($i) => [
                'name' => $i->product_name, 'label' => $i->variant_label, 'quantity' => (int) $i->quantity,
            ])->all(),
        ]);
    }

    private static function statusLabel(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::Pending => 'En attente de confirmation',
            OrderStatus::Confirmed => 'Confirmée',
            OrderStatus::Delivering => 'En livraison',
            OrderStatus::Ready => 'Prête à retirer',
            OrderStatus::Delivered => 'Livrée',
            OrderStatus::Cancelled => 'Annulée',
        };
    }
}
