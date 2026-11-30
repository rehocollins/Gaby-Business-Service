<?php

namespace App\Domain\Orders;

use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;

/** Attribue ou change le livreur. La date prévue et les tentatives restent à coder. */
final class AssignCourier
{
    public function handle(int $actorId, int $orderId, int $courierId): bool
    {
        return DB::transaction(function () use ($actorId, $orderId, $courierId) {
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
            if ((int) $order->courier_id === $courierId) {
                return false;
            }

            DB::table('orders')->where('id', $orderId)->update(['courier_id' => $courierId, 'updated_at' => now()]);
            OrderGuard::record($orderId, $actorId, 'courier', details: [
                'previous' => $order->courier_id, 'courier' => $courierId,
            ]);

            return true;
        }, 5);
    }
}
