<?php

namespace App\Domain\Orders;

use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;

/** Attribue ou change le livreur et la date prévue ; sert aussi à replanifier après un échec. */
final class AssignCourier
{
    /** @param  ?string  $date  AAAA-MM-JJ à l'heure du Cameroun ; vide : la date actuelle est gardée */
    public function handle(int $actorId, int $orderId, int $courierId, ?string $date = null): bool
    {
        return DB::transaction(function () use ($actorId, $orderId, $courierId, $date) {
            $role = OrderGuard::actorRole($actorId);
            if ($role === Role::Courier) {
                throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
            }
            $order = OrderGuard::lockOrder($orderId, $actorId, $role);

            if ($order->fulfillment_method !== 'delivery'
                || ! in_array($order->status, [OrderStatus::Confirmed->value, OrderStatus::Delivering->value], true)) {
                throw new OrderActionRefused(OrderActionRefused::TRANSITION_NOT_ALLOWED);
            }
            $valid = DB::table('users')->where('id', $courierId)->where('role', Role::Courier->value)
                ->whereNull('disabled_at')->sharedLock()->exists();
            if (! $valid) {
                throw new OrderActionRefused(OrderActionRefused::INVALID_COURIER);
            }
            if ($date !== null) {
                $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                $today = now('Africa/Douala')->format('Y-m-d');
                if (! $parsed || $parsed->format('Y-m-d') !== $date || ($date < $today && $date !== $order->delivery_date)) {
                    throw new OrderActionRefused(OrderActionRefused::INVALID_DATE);
                }
            }
            $date ??= $order->delivery_date;
            if ((int) $order->courier_id === $courierId && $date === $order->delivery_date) {
                return false;
            }

            DB::table('orders')->where('id', $orderId)->update(['courier_id' => $courierId, 'delivery_date' => $date, 'updated_at' => now()]);
            // Une date déjà donnée qui change est à annoncer au client.
            $type = $order->delivery_date !== null && $date !== $order->delivery_date ? 'schedule' : 'courier';
            OrderGuard::record($orderId, $actorId, $type, details: [
                'previous' => $order->courier_id, 'courier' => $courierId, 'date' => $date,
            ]);

            return true;
        }, 5);
    }
}
