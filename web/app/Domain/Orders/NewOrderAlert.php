<?php

namespace App\Domain\Orders;

use App\Domain\Settings\OrderAlertEmail;
use App\Mail\ShopMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Prévient la boutique par e-mail d'une nouvelle commande. La commande ne dépend jamais de cet envoi. */
final class NewOrderAlert
{
    /** « log » et « array » n'envoient rien : y écrire des coordonnées de clients ne servirait à rien. */
    public static function canSend(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    public static function send(int $orderId): void
    {
        try {
            $to = OrderAlertEmail::current();
            if ($to === null || ! self::canSend()) {
                return;
            }
            $order = DB::table('orders')->where('id', $orderId)->first();
            $items = DB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get();
            // Adresse tirée des réglages, jamais de la requête : un visiteur ne peut pas glisser un faux lien.
            $link = rtrim((string) config('app.url'), '/').route('staff.order', $orderId, false);

            Mail::to($to)->send(new ShopMail("Nouvelle commande $order->number", OrderMessage::toShop($order, $items, $link)));
        } catch (Throwable $e) {
            report($e); // panne d'envoi : la commande reste enregistrée et visible dans l'espace équipe
        }
    }
}
