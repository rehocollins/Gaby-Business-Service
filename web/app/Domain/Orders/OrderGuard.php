<?php

namespace App\Domain\Orders;

use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;

/**
 * Lectures verrouillées communes. À appeler DANS une transaction, dans cet ordre :
 * auteur, commande, puis variantes.
 */
final class OrderGuard
{
    /** Rôle actuel de l'auteur, relu à chaque action : un retrait prend effet tout de suite. */
    public static function actorRole(int $actorId): Role
    {
        $actor = DB::table('users')->where('id', $actorId)->sharedLock()->first();
        $role = $actor && $actor->disabled_at === null ? Role::tryFrom($actor->role) : null;

        if ($role === null || $role === Role::Customer) {
            throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
        }

        return $role;
    }

    /**
     * Verrouille la commande. Un livreur n'obtient que les siennes, et la même
     * réponse pour une commande inexistante : il n'apprend rien des autres.
     */
    public static function lockOrder(int $orderId, int $actorId, Role $role): object
    {
        $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();

        if ($role === Role::Courier && (! $order || (int) $order->courier_id !== $actorId || $order->fulfillment_method !== 'delivery')) {
            throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
        }
        if (! $order) {
            throw new OrderActionRefused(OrderActionRefused::NOT_FOUND);
        }

        return $order;
    }

    /** @param array<string, mixed>|null $details */
    public static function record(int $orderId, ?int $actorId, string $type, ?string $from = null, ?string $to = null, ?string $reason = null, ?array $details = null): void
    {
        $id = DB::table('order_events')->insertGetId([
            'order_id' => $orderId, 'user_id' => $actorId, 'type' => $type,
            'from_status' => $from, 'to_status' => $to, 'reason' => $reason,
            'details' => $details === null ? null : json_encode($details),
            'created_at' => now(),
        ]);

        // Ces changements sont à annoncer au client. Une commande remise en main propre ne l'est plus.
        if (in_array($type, ['status', 'update', 'attempt', 'schedule', 'return'], true)) {
            DB::table('orders')->where('id', $orderId)->update(['to_inform_event_id' => $to === OrderStatus::Delivered->value ? null : $id]);
        }
    }
}
