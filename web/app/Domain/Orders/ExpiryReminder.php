<?php

namespace App\Domain\Orders;

use App\Domain\Settings\OrderAlertEmail;
use App\Mail\ShopMail;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Rappelle à la boutique, une seule fois, une commande en attente et sans paiement qui sera
 * bientôt annulée. L'e-mail ne contient ni nom, ni numéro, ni adresse du client.
 */
final class ExpiryReminder
{
    /** @return array{sent: int, failed: int} */
    public function handle(): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        $to = OrderAlertEmail::current();
        // Sans adresse ou sans envoi réel, rien n'est marqué : le rappel partira une fois l'envoi réglé.
        if ($to === null || ! NewOrderAlert::canSend()) {
            return $result;
        }

        $due = DB::table('orders')->where('status', OrderStatus::Pending->value)->where('amount_paid', 0)
            ->whereNull('reminded_at')->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addHours((int) config('shop.reminder_hours')))
            ->orderBy('expires_at')->limit(100)->get(['id', 'number', 'total', 'expires_at']);

        foreach ($due as $order) {
            // La commande est réservée avant l'envoi : deux tâches simultanées n'écrivent qu'une fois.
            if (DB::table('orders')->where('id', $order->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) !== 1) {
                continue;
            }
            try {
                $link = rtrim((string) config('app.url'), '/').route('staff.order', $order->id, false);
                $deadline = OrderExport::localTime($order->expires_at)->format('d/m/Y à H:i');
                Mail::to($to)->send(new ShopMail(
                    "À confirmer : commande $order->number",
                    "La commande n° $order->number (".Money::fcfa((int) $order->total).") attend toujours.\n"
                    ."Sans confirmation ni paiement, elle sera annulée le $deadline (heure du Cameroun).\n\n"
                    ."Dans l’espace équipe : $link",
                ));
                $result['sent']++;
            } catch (Throwable $e) {
                DB::table('orders')->where('id', $order->id)->update(['reminded_at' => null]); // réessayé au prochain passage
                report($e);
                $result['failed']++;
            }
        }

        return $result;
    }
}
