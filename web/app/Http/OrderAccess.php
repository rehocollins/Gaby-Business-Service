<?php

namespace App\Http;

use App\Domain\Auth\Identity;
use Illuminate\Http\Request;

/** Qui, côté client, peut relire une commande : le compte Google qui l'a passée, ou le navigateur du visiteur. */
final class OrderAccess
{
    public const GUEST_ORDERS = 'invite_commandes';

    public static function belongsToVisitor(Request $request, object $order): bool
    {
        if ($order->user_id === null) {
            return isset(self::guestOrders($request)[$order->number]);
        }

        return $request->user() !== null && $request->session()->get(AccountSession::PROVIDER) === Identity::GOOGLE
            && (int) $order->user_id === $request->user()->id;
    }

    /**
     * Commandes sans compte encore relisibles par ce navigateur (téléphone parfois partagé : durée courte).
     *
     * @return array<string, int> numéro => heure de la commande
     */
    public static function guestOrders(Request $request): array
    {
        $oldest = now()->subHours((int) config('shop.pending_expiry_hours'))->timestamp;

        return array_filter((array) $request->session()->get(self::GUEST_ORDERS, []), fn ($time) => $time > $oldest);
    }
}
