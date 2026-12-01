<?php

namespace App\Domain\Orders;

use App\Domain\Payments\Balance;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Les commandes d'un client, pour son espace. L'identifiant vient de la session.
 * Ne rend que ce qu'il peut voir : ni notes internes, ni noms du personnel.
 */
final class CustomerOrders
{
    public const PER_PAGE = 10;

    /**
     * Le détail d'une commande. Du suivi, le client ne reçoit que les étapes et les modifications :
     * ni noms du personnel, ni motifs internes.
     *
     * @return array{items: Collection, steps: Collection, payments: Collection, returns: Collection}
     */
    public function detail(object $order): array
    {
        return [
            'items' => DB::table('order_items')->where('order_id', $order->id)->orderBy('id')->get(),
            'steps' => DB::table('order_events')->where('order_id', $order->id)
                ->where(fn ($q) => $q->where('type', 'update')->orWhere(fn ($s) => $s->where('type', 'status')->whereNotNull('to_status')))
                ->orderBy('id')->get(['type', 'to_status', 'created_at']),
            'payments' => DB::table('payments')->where('order_id', $order->id)->orderBy('id')->get(['id', 'amount', 'method', 'created_at']),
            'returns' => DB::table('returns')->where('order_id', $order->id)->orderBy('id')->get(['number', 'status', 'merchandise_amount', 'delivery_refund']),
        ];
    }

    /** Les retours du client, pour son espace. */
    public function returns(int $userId): Collection
    {
        return DB::table('returns')->join('orders', 'orders.id', '=', 'returns.order_id')->where('orders.user_id', $userId)
            ->orderByDesc('returns.id')->limit(20)
            ->get(['returns.number', 'returns.status', 'returns.merchandise_amount', 'returns.delivery_refund', 'orders.number as order_number']);
    }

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
            'status' => OrderStatus::from($order->status)->label($order->fulfillment_method),
            'total' => (int) $order->total,
            'balance' => Balance::of($order),
            'items' => $items->get($order->id, collect())->map(fn ($i) => [
                'name' => $i->product_name, 'label' => $i->variant_label, 'quantity' => (int) $i->quantity,
            ])->all(),
        ]);
    }
}
