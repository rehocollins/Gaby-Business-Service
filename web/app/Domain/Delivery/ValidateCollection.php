<?php

namespace App\Domain\Delivery;

use App\Domain\Orders\OrderActionRefused;
use App\Domain\Orders\OrderGuard;
use App\Domain\Payments\RecordPayment;
use App\Domain\Staff\Role;
use Illuminate\Support\Facades\DB;

/**
 * Le propriétaire ou le gérant vérifie ce que le livreur a déclaré. Seul le montant
 * réellement reçu devient un paiement, une seule fois ; un écart doit être expliqué.
 */
final class ValidateCollection
{
    public function __construct(private readonly RecordPayment $payments) {}

    /** @return bool faux si la déclaration était déjà validée (double appui) */
    public function handle(int $actorId, int $collectionId, int $received, string $method, string $reference, string $note): bool
    {
        $note = trim($note);

        return DB::transaction(function () use ($actorId, $collectionId, $received, $method, $reference, $note) {
            $role = OrderGuard::actorRole($actorId);
            if (! in_array($role, [Role::Owner, Role::Manager], true)) {
                throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
            }
            // Ordre des verrous : auteur, commande, puis déclaration.
            $orderId = DB::table('courier_collections')->where('id', $collectionId)->value('order_id')
                ?? throw new OrderActionRefused(OrderActionRefused::NOT_FOUND);
            OrderGuard::lockOrder((int) $orderId, $actorId, $role);
            $collection = DB::table('courier_collections')->where('id', $collectionId)->lockForUpdate()->first();

            if ($collection->validated_at !== null) {
                return false;
            }
            if ($received < 0 || $received > (int) config('shop.max_payment_amount')) {
                throw new OrderActionRefused(OrderActionRefused::COLLECTION_REQUIRED);
            }
            if (mb_strlen($note) > 500 || ($received !== (int) $collection->declared_amount && $note === '')) {
                throw new OrderActionRefused(OrderActionRefused::DIFFERENCE_NOTE_REQUIRED);
            }

            $paymentId = null;
            if ($received > 0) {
                // RecordPayment revérifie le moyen et la référence (obligatoire pour Mobile Money).
                $paymentId = $this->payments->handle($actorId, (int) $orderId, [
                    'request_id' => "collecte-$collectionId", 'amount' => $received, 'method' => $method, 'reference' => trim($reference),
                ])['payment_id'];
            }
            DB::table('courier_collections')->where('id', $collectionId)->update([
                'validated_by' => $actorId, 'validated_at' => now(), 'received_amount' => $received,
                'note' => $note === '' ? null : $note, 'payment_id' => $paymentId,
            ]);

            return true;
        }, 5);
    }
}
