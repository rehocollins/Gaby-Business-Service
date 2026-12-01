<?php

namespace App\Domain\Orders;

use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;

/**
 * « Marquer comme prévenu » : la personne dit avoir écrit au client. La boutique ne peut pas
 * vérifier l'envoi réel ; elle garde qui l'a dit et quand.
 */
final class MarkInformed
{
    /**
     * @param  int  $eventId  le changement affiché à l'écran : un changement plus récent reste à annoncer
     * @return bool faux si c'était déjà fait (double appui)
     */
    public function handle(int $actorId, int $orderId, int $eventId): bool
    {
        return DB::transaction(function () use ($actorId, $orderId, $eventId) {
            $role = OrderGuard::actorRole($actorId);
            if ($role === Role::Courier) {
                throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
            }
            $order = OrderGuard::lockOrder($orderId, $actorId, $role);

            if ($order->to_inform_event_id === null) {
                return false;
            }
            if ((int) $order->to_inform_event_id !== $eventId) {
                throw new OrderActionRefused(OrderActionRefused::CHANGED);
            }
            DB::table('orders')->where('id', $orderId)->update(['to_inform_event_id' => null]);
            OrderGuard::record($orderId, $actorId, 'informed');

            return true;
        }, 5);
    }
}
