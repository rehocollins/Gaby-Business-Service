<?php

namespace App\Domain\Returns;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Orders\OrderGuard;
use App\Domain\Orders\OrderStatus;
use App\Domain\Payments\Balance;
use App\Domain\Staff\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reporte une somme à rembourser sur une autre commande du MÊME client : une écriture négative
 * sur l'ancienne, positive sur la nouvelle, avec la même référence. Ce n'est pas de l'argent
 * encaissé, et la boutique ne garde aucun porte-monnaie du client.
 */
final class TransferCredit
{
    public const METHOD = 'transfer';

    /** @return bool faux si ce report était déjà enregistré (double envoi) */
    public function handle(int $actorId, int $fromId, int $toId, int $amount, string $requestId): bool
    {
        return DB::transaction(function () use ($actorId, $fromId, $toId, $amount, $requestId) {
            $role = OrderGuard::actorRole($actorId);
            if (! in_array($role, [Role::Owner, Role::Manager], true)) {
                throw new CatalogRefused('Vous n’avez pas le droit de faire cette action.', forbidden: true);
            }
            if ($fromId === $toId || preg_match('/\A[A-Za-z0-9_\-]{1,60}\z/', $requestId) !== 1) {
                throw new CatalogRefused('Report impossible : rechargez la page.', 'report');
            }
            // Commandes verrouillées par identifiant croissant, pour éviter les interblocages.
            $orders = [];
            foreach ([min($fromId, $toId), max($fromId, $toId)] as $id) {
                $orders[$id] = OrderGuard::lockOrder($id, $actorId, $role);
            }
            [$from, $to] = [$orders[$fromId], $orders[$toId]];

            if (DB::table('payments')->where('order_id', $fromId)->where('request_id', "$requestId-out")->exists()) {
                return false;
            }
            if (! self::sameCustomer($from, $to) || $to->status === OrderStatus::Cancelled->value) {
                throw new CatalogRefused('Le report ne va que vers une autre commande en cours du même client.', 'report');
            }
            $available = -Balance::of($from);
            $owed = Balance::of($to);
            if ($amount < 1 || $amount > $available || $amount > $owed) {
                throw new CatalogRefused('Montant du report : au plus la somme à rembourser, et au plus le reste à payer de l’autre commande.', 'report');
            }

            $reference = "REPORT $from->number > $to->number";
            $now = now();
            foreach ([[$from, -$amount, "$requestId-out"], [$to, $amount, "$requestId-in"]] as [$order, $delta, $request]) {
                $order->amount_paid = (int) $order->amount_paid + $delta;
                DB::table('payments')->insert([
                    'order_id' => $order->id, 'request_id' => $request, 'amount' => $delta, 'method' => self::METHOD,
                    'reference' => $reference, 'balance_after_paid' => $order->amount_paid,
                    'balance_after_due' => Balance::of($order), 'user_id' => $actorId, 'created_at' => $now,
                ]);
                DB::table('orders')->where('id', $order->id)->update(['amount_paid' => $order->amount_paid, 'updated_at' => $now]);
            }

            return true;
        }, 5);
    }

    /** Les commandes du même client qui ont encore quelque chose à payer. */
    public function targets(object $order): Collection
    {
        return DB::table('orders')->where('id', '!=', $order->id)->where('status', '!=', OrderStatus::Cancelled->value)
            ->where(fn ($q) => $order->user_id !== null ? $q->where('user_id', $order->user_id) : $q->where('guest_phone', $order->guest_phone))
            ->orderByDesc('id')->limit(30)->get()->filter(fn (object $other) => Balance::of($other) > 0)->values();
    }

    /** Même compte ; sans compte, même numéro WhatsApp (non vérifié : la personne qui reporte confirme). */
    private static function sameCustomer(object $a, object $b): bool
    {
        if ($a->user_id !== null || $b->user_id !== null) {
            return $a->user_id !== null && (int) $a->user_id === (int) $b->user_id;
        }

        return $a->guest_phone !== null && $a->guest_phone === $b->guest_phone;
    }
}
