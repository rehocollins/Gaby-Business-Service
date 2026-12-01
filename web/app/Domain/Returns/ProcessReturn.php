<?php

namespace App\Domain\Returns;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Orders\OrderGuard;
use App\Domain\Orders\OrderStatus;
use App\Domain\Staff\Role;
use App\Domain\Stock\Lots;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Retours d'une commande livrée ou retirée (docs/retours.md). Chaque article rendu vaut le prix
 * unitaire payé. Le total et les lignes de la commande ne sont jamais réécrits : le montant retiré
 * s'ajoute à « returned_amount ». Rien n'est remboursé automatiquement.
 */
final class ProcessReturn
{
    public const STATUSES = ['requested' => 'Demandé', 'approved' => 'Accepté', 'received' => 'Reçu', 'rejected' => 'Refusé'];

    public const REASON_TYPES = ['shop' => 'Défaut ou erreur de la boutique', 'customer' => 'Choix du client'];

    public const CONDITIONS = ['damaged' => 'Non revendable', 'resellable' => 'Revendable'];

    /**
     * Enregistre une demande. Le préparateur peut aussi la créer.
     *
     * @param  array<int, array{quantity: int, reason_type: string}>  $lines  par ligne de commande ; quantité 0 : ligne non rendue
     */
    public function open(int $actorId, int $orderId, string $requestId, string $reason, array $lines): int
    {
        $reason = trim($reason);

        return DB::transaction(function () use ($actorId, $orderId, $requestId, $reason, $lines) {
            [$role, $order] = $this->lock($actorId, $orderId, [Role::Owner, Role::Manager, Role::Preparer]);

            $existing = DB::table('returns')->where('request_id', $requestId)->first();
            if ($existing !== null) {
                return (int) $existing->id; // double envoi
            }
            if ($order->status !== OrderStatus::Delivered->value) {
                throw new CatalogRefused('Un retour ne concerne qu’une commande livrée ou retirée.', 'retour');
            }
            if ($reason === '' || mb_strlen($reason) > 1000 || preg_match('/\A[A-Za-z0-9_\-]{1,64}\z/', $requestId) !== 1) {
                throw new CatalogRefused('Écrivez le motif du retour (1 000 caractères au plus).', 'retour');
            }
            $items = DB::table('order_items')->where('order_id', $orderId)->get()->keyBy('id');
            $taken = $this->taken($orderId);
            $wanted = [];
            foreach ($lines as $itemId => $line) {
                $quantity = (int) ($line['quantity'] ?? 0);
                if ($quantity === 0) {
                    continue;
                }
                $item = $items->get($itemId);
                // Jamais plus que la quantité livrée, tous retours confondus.
                if (! $item || $quantity < 0 || $quantity > $item->quantity - (int) $taken->get($itemId, 0)
                    || ! array_key_exists((string) ($line['reason_type'] ?? ''), self::REASON_TYPES)) {
                    throw new CatalogRefused('Quantité à rendre impossible : vérifiez ce qui a déjà été rendu.', 'retour');
                }
                $wanted[$itemId] = ['quantity' => $quantity, 'reason_type' => $line['reason_type']];
            }
            if ($wanted === []) {
                throw new CatalogRefused('Indiquez au moins un article à rendre.', 'retour');
            }

            $now = now();
            $id = DB::table('returns')->insertGetId([
                'order_id' => $orderId, 'request_id' => $requestId, 'reason' => $reason, 'created_by' => $actorId, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('returns')->where('id', $id)->update(['number' => sprintf('RET-%06d', $id)]);
            foreach ($wanted as $itemId => $line) {
                DB::table('return_items')->insert($line + ['return_id' => $id, 'order_item_id' => $itemId]);
            }
            OrderGuard::record($orderId, $actorId, 'return_opened', reason: $reason, details: ['return' => $id]);

            return $id;
        }, 5);
    }

    /** Accepter ou refuser, avec un motif. Un retour accepté peut encore être refusé si la marchandise ne vient pas. */
    public function decide(int $actorId, int $returnId, bool $accept, string $note): void
    {
        $note = trim($note);

        DB::transaction(function () use ($actorId, $returnId, $accept, $note) {
            [$return, $order] = $this->lockReturn($actorId, $returnId);
            if ($note === '' || mb_strlen($note) > 1000) {
                throw new CatalogRefused('Écrivez le motif de votre décision.', 'retour');
            }
            if (! in_array($return->status, $accept ? ['requested'] : ['requested', 'approved'], true)) {
                throw new CatalogRefused('Ce retour a déjà changé : rechargez la page.', 'retour');
            }
            $status = $accept ? 'approved' : 'rejected';
            DB::table('returns')->where('id', $returnId)->update([
                'status' => $status, 'decision_note' => $note, 'decided_by' => $actorId, 'decided_at' => now(), 'updated_at' => now(),
            ]);
            OrderGuard::record($order->id, $actorId, 'return', reason: $note, details: [
                'return' => $returnId, 'status' => $status, 'amount' => $accept ? $this->estimate($returnId) : 0,
            ]);
        }, 5);
    }

    /**
     * La marchandise est arrivée : une seule fois, le montant est calculé et le stock ajusté.
     *
     * @param  array<int, string>  $conditions  état de chaque ligne du retour ; par défaut non revendable
     */
    public function receive(int $actorId, int $returnId, array $conditions, int $deliveryRefund = 0, string $deliveryReason = ''): void
    {
        $deliveryReason = trim($deliveryReason);

        DB::transaction(function () use ($actorId, $returnId, $conditions, $deliveryRefund, $deliveryReason) {
            [$return, $order] = $this->lockReturn($actorId, $returnId);
            if ($return->status !== 'approved') {
                throw new CatalogRefused('Seul un retour accepté peut être reçu, une seule fois.', 'retour');
            }
            if ($deliveryRefund !== 0) {
                // Au cas par cas, une seule fois par commande, jamais plus que les frais payés.
                $already = DB::table('returns')->where('order_id', $order->id)->where('delivery_refund', '>', 0)->exists();
                if ($deliveryRefund < 0 || $deliveryRefund > (int) $order->delivery_fee || $already || $deliveryReason === '' || mb_strlen($deliveryReason) > 500) {
                    throw new CatalogRefused('Frais de livraison à rendre : au plus les frais payés, une seule fois, avec un motif.', 'retour');
                }
            }

            $amounts = $this->amounts($order, $returnId);
            $lines = DB::table('return_items')->join('order_items', 'order_items.id', '=', 'return_items.order_item_id')
                ->where('return_id', $returnId)->orderBy('order_items.variant_id')->get(['return_items.*', 'order_items.variant_id']);
            // Variantes verrouillées par identifiant croissant, comme à la création d'une commande.
            DB::table('product_variants')->whereIn('id', $lines->pluck('variant_id'))->orderBy('id')->lockForUpdate()->get();
            $now = now();
            foreach ($lines as $line) {
                $condition = ($conditions[$line->id] ?? '') === 'resellable' ? 'resellable' : 'damaged';
                DB::table('return_items')->where('id', $line->id)->update(['condition' => $condition, 'amount' => $amounts[$line->id]]);
                // Suivi par lot : retour dans le lot d'origine, seulement s'il est encore en vente.
                $back = $condition !== 'resellable' ? 0 : (Lots::restore((int) $line->order_item_id, (int) $line->quantity) ?? (int) $line->quantity);
                if ($back > 0) {
                    DB::table('product_variants')->where('id', $line->variant_id)->increment('stock', $back);
                    DB::table('stock_movements')->insert([
                        'variant_id' => $line->variant_id, 'delta' => $back, 'reason' => 'return', 'order_id' => $order->id,
                        'user_id' => $actorId, 'request_id' => "return-$returnId-{$line->id}", 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            $merchandise = array_sum($amounts);
            $returned = (int) $order->returned_amount + $merchandise + $deliveryRefund;
            if ($returned > (int) $order->total) {
                throw new CatalogRefused('Le montant rendu dépasserait le total de la commande.', 'retour');
            }
            DB::table('orders')->where('id', $order->id)->update(['returned_amount' => $returned, 'updated_at' => $now]);
            DB::table('returns')->where('id', $returnId)->update([
                'status' => 'received', 'merchandise_amount' => $merchandise, 'delivery_refund' => $deliveryRefund,
                'delivery_refund_reason' => $deliveryRefund > 0 ? $deliveryReason : null,
                'received_by' => $actorId, 'received_at' => $now, 'updated_at' => $now,
            ]);
            OrderGuard::record($order->id, $actorId, 'return', details: ['return' => $returnId, 'status' => 'received', 'amount' => $merchandise + $deliveryRefund]);
        }, 5);
    }

    /** Montant des articles d'un retour, à annoncer au client avant qu'il les rende. */
    public function estimate(int $returnId): int
    {
        $order = DB::table('orders')->join('returns', 'returns.order_id', '=', 'orders.id')->where('returns.id', $returnId)->first('orders.*');

        return array_sum($this->amounts($order, $returnId));
    }

    /**
     * Valeur de chaque ligne : quantité × prix unitaire payé. Une réduction est répartie au
     * prorata, et les arrondis sont calculés sur le CUMUL : tout rendre rend exactement ce qui a été payé.
     *
     * @return array<int, int> montant par ligne du retour
     */
    private function amounts(object $order, int $returnId): array
    {
        $subtotal = max(1, (int) $order->subtotal);
        $discount = (int) $order->discount_amount;
        $net = fn (int $gross) => $gross - intdiv($discount * $gross, $subtotal);

        // Ce qui a déjà été reçu avant ce retour.
        $done = DB::table('return_items')->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->join('order_items', 'order_items.id', '=', 'return_items.order_item_id')
            ->where('returns.order_id', $order->id)->where('returns.status', 'received')->where('returns.id', '!=', $returnId);
        $gross = (int) (clone $done)->sum(DB::raw('return_items.quantity * order_items.unit_price'));
        $paid = (int) $done->sum('return_items.amount');

        $amounts = [];
        foreach (DB::table('return_items')->join('order_items', 'order_items.id', '=', 'return_items.order_item_id')
            ->where('return_id', $returnId)->orderBy('return_items.id')->get(['return_items.id', 'return_items.quantity', 'order_items.unit_price']) as $line) {
            $gross += $line->quantity * $line->unit_price;
            $amounts[$line->id] = max(0, $net($gross) - $paid);
            $paid += $amounts[$line->id];
        }

        return $amounts;
    }

    /** @return Collection<int, int> quantités déjà demandées ou rendues, par ligne de commande (refus exclus) */
    public function taken(int $orderId): Collection
    {
        return DB::table('return_items')->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->where('returns.order_id', $orderId)->where('returns.status', '!=', 'rejected')
            ->groupBy('order_item_id')->selectRaw('order_item_id, SUM(quantity) AS total')->pluck('total', 'order_item_id');
    }

    /** @return array{0: Role, 1: object} */
    private function lock(int $actorId, int $orderId, array $roles): array
    {
        $role = OrderGuard::actorRole($actorId);
        if (! in_array($role, $roles, true)) {
            throw new CatalogRefused('Vous n’avez pas le droit de faire cette action.', forbidden: true);
        }

        return [$role, OrderGuard::lockOrder($orderId, $actorId, $role)];
    }

    /** @return array{0: object, 1: object} le retour et la commande, verrouillés dans cet ordre : auteur, commande, retour */
    private function lockReturn(int $actorId, int $returnId): array
    {
        $orderId = DB::table('returns')->where('id', $returnId)->value('order_id') ?? abort(404);
        [, $order] = $this->lock($actorId, (int) $orderId, [Role::Owner, Role::Manager]);

        return [DB::table('returns')->where('id', $returnId)->lockForUpdate()->first(), $order];
    }
}
