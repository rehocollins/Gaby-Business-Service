<?php

namespace App\Domain\Stock;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Orders\OrderStatus;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lots et péremption (docs/lots-peremption.md). Règle à ne jamais casser : le stock d'une variante
 * suivie est ÉGAL à la somme des quantités de ses lots en vente (ni bloqués, ni sortis pour leur date).
 * Les méthodes « take », « putBack » et « retireDue » supposent la variante déjà verrouillée.
 */
final class Lots
{
    private const OPEN = ['pending', 'confirmed', 'delivering', 'ready'];

    /** Un lot qui n'a plus assez de jours devant lui à cette date n'est plus vendu. */
    private static function limit(int $minDays): string
    {
        return now('Africa/Douala')->addDays($minDays)->format('Y-m-d');
    }

    public static function tracked(int $variantId): bool
    {
        return (bool) DB::table('product_variants')->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.id', $variantId)->value('tracks_lots');
    }

    /**
     * Sort de la vente les lots arrivés à leur limite. Appelée par la tâche quotidienne ET au moment
     * de commander : la date est vérifiée même si la tâche a du retard.
     *
     * @return int unités retirées
     */
    public static function retireDue(int $variantId): int
    {
        $product = DB::table('product_variants')->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.id', $variantId)->first(['tracks_lots', 'min_days_before_expiry']);
        if (! $product?->tracks_lots) {
            return 0;
        }
        $removed = 0;
        $lots = DB::table('stock_lots')->where('variant_id', $variantId)->whereNull('blocked_at')->whereNull('expired_at')
            ->where('expires_on', '<', self::limit((int) $product->min_days_before_expiry))->orderBy('id')->lockForUpdate()->get();
        foreach ($lots as $lot) {
            DB::table('stock_lots')->where('id', $lot->id)->update(['expired_at' => now(), 'updated_at' => now()]);
            self::move($variantId, -(int) $lot->quantity, 'expiry', null);
            $removed += (int) $lot->quantity;
        }

        return $removed;
    }

    /** La tâche quotidienne. La rejouer ne retire rien deux fois. @return int unités retirées */
    public static function expireAll(): int
    {
        $total = 0;
        foreach (DB::table('stock_lots')->whereNull('blocked_at')->whereNull('expired_at')->distinct()->orderBy('variant_id')->pluck('variant_id') as $variantId) {
            $total += DB::transaction(function () use ($variantId) {
                DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->first();

                return self::retireDue((int) $variantId);
            }, 3);
        }

        return $total;
    }

    /** Réserve des unités pour une ligne de commande : le lot qui périme le plus tôt d'abord. */
    public static function take(int $orderItemId, int $variantId, int $quantity): void
    {
        $lots = DB::table('stock_lots')->where('variant_id', $variantId)->whereNull('blocked_at')->whereNull('expired_at')
            ->where('quantity', '>', 0)->orderBy('expires_on')->orderBy('id')->lockForUpdate()->get();
        $left = $quantity;
        foreach ($lots as $lot) {
            $used = min($left, (int) $lot->quantity);
            if ($used === 0) {
                break;
            }
            DB::table('stock_lots')->where('id', $lot->id)->decrement('quantity', $used);
            DB::table('order_item_lots')->insert(['order_item_id' => $orderItemId, 'lot_id' => $lot->id, 'quantity' => $used]);
            $left -= $used;
        }
        if ($left > 0) {
            // Les lots et le stock ne disent plus la même chose : rien n'est vendu.
            throw new CatalogRefused('Les lots de cet article ne couvrent pas la quantité : corrigez le stock par lot.', 'lots');
        }
    }

    /**
     * Annulation ou modification : les unités retournent dans leur lot.
     *
     * @return ?int unités qui reviennent en vente ; null : la ligne n'avait pas de lot
     */
    public static function putBack(int $orderItemId): ?int
    {
        $used = DB::table('order_item_lots')->where('order_item_id', $orderItemId)->orderBy('lot_id')->get();
        if ($used->isEmpty()) {
            return null;
        }
        $sellable = 0;
        foreach ($used as $line) {
            $lot = DB::table('stock_lots')->where('id', $line->lot_id)->lockForUpdate()->first();
            DB::table('stock_lots')->where('id', $lot->id)->increment('quantity', $line->quantity - $line->returned_quantity);
            if ($lot->blocked_at === null && $lot->expired_at === null) {
                $sellable += $line->quantity - $line->returned_quantity;
            }
        }
        DB::table('order_item_lots')->where('order_item_id', $orderItemId)->delete();

        return $sellable;
    }

    /**
     * Retour d'un article revendable : il revient dans son lot d'origine, seulement si ce lot est encore en vente.
     * L'historique des lots de la commande est gardé, pour un rappel.
     *
     * @return ?int unités remises en vente ; null : la ligne n'avait pas de lot
     */
    public static function restore(int $orderItemId, int $quantity): ?int
    {
        $used = DB::table('order_item_lots')->join('stock_lots', 'stock_lots.id', '=', 'order_item_lots.lot_id')
            ->join('product_variants', 'product_variants.id', '=', 'stock_lots.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('order_item_id', $orderItemId)->orderBy('order_item_lots.id')->lockForUpdate()
            ->get(['order_item_lots.*', 'stock_lots.blocked_at', 'stock_lots.expired_at', 'stock_lots.expires_on', 'products.min_days_before_expiry']);
        if ($used->isEmpty()) {
            return null;
        }
        // La boutique ne sait pas de quel lot vient l'article rendu : par prudence, on l'attribue
        // D'ABORD à un lot bloqué ou périmé. Un produit rappelé ne doit jamais revenir en vente.
        $sellable = fn (object $l) => $l->blocked_at === null && $l->expired_at === null && $l->expires_on >= self::limit((int) $l->min_days_before_expiry);
        $left = $quantity;
        $back = 0;
        foreach ($used->sortBy(fn (object $l) => [$sellable($l) ? 1 : 0, $l->id]) as $line) {
            $take = min($left, $line->quantity - $line->returned_quantity);
            if ($take <= 0) {
                continue;
            }
            DB::table('order_item_lots')->where('id', $line->id)->increment('returned_quantity', $take);
            $left -= $take;
            if ($sellable($line)) {
                DB::table('stock_lots')->where('id', $line->lot_id)->increment('quantity', $take);
                $back += $take;
            }
        }

        return $back;
    }

    /** Une commande qui tient un lot bloqué ou périmé ne part pas et n'est pas remise. */
    public static function orderIsHeld(int $orderId): bool
    {
        return DB::table('order_item_lots')->join('order_items', 'order_items.id', '=', 'order_item_lots.order_item_id')
            ->join('stock_lots', 'stock_lots.id', '=', 'order_item_lots.lot_id')->where('order_items.order_id', $orderId)
            ->where(fn ($q) => $q->whereNotNull('stock_lots.blocked_at')->orWhere('stock_lots.expires_on', '<', now('Africa/Douala')->format('Y-m-d')))
            ->exists();
    }

    /** @return Collection<int, Collection> pour la préparation : les lots à prendre, par ligne de commande */
    public static function ofOrder(int $orderId): Collection
    {
        return DB::table('order_item_lots')->join('order_items', 'order_items.id', '=', 'order_item_lots.order_item_id')
            ->join('stock_lots', 'stock_lots.id', '=', 'order_item_lots.lot_id')->where('order_items.order_id', $orderId)->orderBy('order_item_lots.id')
            ->get(['order_item_lots.order_item_id', 'order_item_lots.quantity', 'stock_lots.lot_number', 'stock_lots.expires_on', 'stock_lots.blocked_at'])
            ->groupBy('order_item_id');
    }

    /** Rappel d'un lot : les commandes qui l'ont reçu ou réservé. */
    public function orders(int $lotId): Collection
    {
        return DB::table('order_item_lots')->join('order_items', 'order_items.id', '=', 'order_item_lots.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')->where('lot_id', $lotId)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)->orderByDesc('orders.id')
            ->get(['orders.id', 'orders.number', 'orders.status', 'orders.first_name', 'orders.last_name', 'orders.whatsapp_phone', 'order_item_lots.quantity']);
    }

    /**
     * Active le suivi : TOUTES les unités du stock sont réparties en lots, sans commande en cours.
     *
     * @param  array<int, list<array{lot_number: string, expires_on: string, quantity: ?int}>>  $lots  par variante
     */
    public function enable(int $actorId, int $productId, int $minDays, array $lots): void
    {
        $this->change($actorId, function () use ($actorId, $productId, $minDays, $lots) {
            $product = $this->product($productId);
            if ($product->tracks_lots) {
                throw new CatalogRefused('Le suivi par lot est déjà activé.', 'lots');
            }
            $this->refuseOpenOrders($productId);
            $this->checkDays($minDays);
            DB::table('products')->where('id', $productId)->update(['tracks_lots' => true, 'min_days_before_expiry' => $minDays, 'updated_at' => now()]);
            foreach (DB::table('product_variants')->where('product_id', $productId)->orderBy('id')->lockForUpdate()->get() as $variant) {
                $total = 0;
                foreach ($lots[$variant->id] ?? [] as $lot) {
                    if (($lot['quantity'] ?? 0) === 0 && trim($lot['lot_number']) === '') {
                        continue;
                    }
                    $this->insertLot($variant->id, $lot['lot_number'], $lot['expires_on'], (int) $lot['quantity'], $minDays);
                    $total += (int) $lot['quantity'];
                }
                if ($total !== (int) $variant->stock) {
                    throw new CatalogRefused(__(':nom : répartissez exactement les :n unités en stock entre les lots.', ['nom' => $variant->label, 'n' => $variant->stock]), 'lots');
                }
            }
            AuditLog::record($actorId, 'lots_enabled', 'product', $productId, null, ['min_days' => $minDays]);
        });
    }

    public function setMinDays(int $actorId, int $productId, int $minDays): void
    {
        $this->change($actorId, function () use ($actorId, $productId, $minDays) {
            $product = $this->product($productId);
            $this->checkDays($minDays);
            DB::table('products')->where('id', $productId)->update(['min_days_before_expiry' => $minDays, 'updated_at' => now()]);
            AuditLog::record($actorId, 'lots_settings', 'product', $productId, ['min_days' => (int) $product->min_days_before_expiry], ['min_days' => $minDays]);
        });
    }

    /** Arrête le suivi : le stock en vente reste, les lots ne servent plus. */
    public function disable(int $actorId, int $productId): void
    {
        $this->change($actorId, function () use ($actorId, $productId) {
            $this->product($productId);
            $this->refuseOpenOrders($productId);
            DB::table('products')->where('id', $productId)->update(['tracks_lots' => false, 'updated_at' => now()]);
            AuditLog::record($actorId, 'lots_disabled', 'product', $productId);
        });
    }

    /** Une entrée : nouveau lot, ou unités en plus dans un lot en vente de même date. */
    public function receive(int $actorId, int $variantId, string $number, string $expiresOn, int $quantity): void
    {
        $this->change($actorId, function () use ($actorId, $variantId, $number, $expiresOn, $quantity) {
            $variant = DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->first() ?? throw new CatalogRefused('Cette variante n’existe plus.', 'lots');
            if (! self::tracked($variantId) || $quantity < 1 || $quantity > AdjustStock::MAX_QUANTITY) {
                throw new CatalogRefused('Quantité invalide.', 'lots');
            }
            $minDays = (int) DB::table('products')->where('id', $variant->product_id)->value('min_days_before_expiry');
            $existing = DB::table('stock_lots')->where('variant_id', $variantId)->where('lot_number', trim($number))->lockForUpdate()->first();
            if ($existing === null) {
                $this->insertLot($variantId, $number, $expiresOn, $quantity, $minDays);
            } elseif ($existing->expires_on !== $expiresOn || $existing->blocked_at !== null || $existing->expired_at !== null) {
                throw new CatalogRefused('Ce numéro de lot existe avec une autre date, ou il n’est plus en vente.', 'lots');
            } else {
                DB::table('stock_lots')->where('id', $existing->id)->increment('quantity', $quantity);
            }
            self::move($variantId, $quantity, 'restock', $actorId);
            AuditLog::record($actorId, 'lot_received', 'variant', $variantId, null, ['lot' => trim($number), 'quantity' => $quantity]);
        });
    }

    /** Correction après comptage d'un lot en vente. */
    public function count(int $actorId, int $lotId, int $counted, int $expected): void
    {
        $this->change($actorId, function () use ($actorId, $lotId, $counted, $expected) {
            $lot = $this->lockLot($lotId);
            if ($lot->blocked_at !== null || $lot->expired_at !== null) {
                throw new CatalogRefused('Ce lot n’est plus en vente.', 'lots');
            }
            if ($counted < 0 || $counted > AdjustStock::MAX_QUANTITY || (int) $lot->quantity !== $expected) {
                throw new CatalogRefused('Quantité invalide, ou le lot a changé pendant le comptage.', 'lots');
            }
            DB::table('stock_lots')->where('id', $lotId)->update(['quantity' => $counted, 'updated_at' => now()]);
            if ($counted !== $expected) {
                self::move((int) $lot->variant_id, $counted - $expected, 'correction', $actorId);
            }
            AuditLog::record($actorId, 'lot_counted', 'lot', $lotId, ['quantity' => $expected], ['quantity' => $counted]);
        });
    }

    /** Problème de qualité : les unités sortent tout de suite de la vente. Débloquer les y remet. */
    public function block(int $actorId, int $lotId, bool $blocked, string $reason): void
    {
        $reason = trim($reason);
        $this->change($actorId, function () use ($actorId, $lotId, $blocked, $reason) {
            $lot = $this->lockLot($lotId);
            if (($lot->blocked_at !== null) === $blocked) {
                return;
            }
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw new CatalogRefused('Écrivez le motif.', 'lots');
            }
            DB::table('stock_lots')->where('id', $lotId)->update(['blocked_at' => $blocked ? now() : null, 'block_reason' => $blocked ? $reason : null, 'updated_at' => now()]);
            if ($lot->expired_at === null && $lot->quantity > 0) {
                self::move((int) $lot->variant_id, $blocked ? -(int) $lot->quantity : (int) $lot->quantity, $blocked ? 'lot_blocked' : 'lot_released', $actorId);
            }
            AuditLog::record($actorId, $blocked ? 'lot_blocked' : 'lot_released', 'lot', $lotId, null, ['reason' => $reason]);
        });
    }

    private static function move(int $variantId, int $delta, string $reason, ?int $actorId): void
    {
        if ($delta === 0) {
            return;
        }
        DB::table('product_variants')->where('id', $variantId)->increment('stock', $delta);
        DB::table('stock_movements')->insert([
            'variant_id' => $variantId, 'delta' => $delta, 'reason' => $reason, 'user_id' => $actorId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function change(int $actorId, callable $action): void
    {
        DB::transaction(function () use ($actorId, $action) {
            StaffGuard::authorize($actorId, Ability::AdjustStock);
            $action();
        }, 3);
    }

    private function product(int $productId): object
    {
        return DB::table('products')->where('id', $productId)->whereNull('deleted_at')->lockForUpdate()->first()
            ?? throw new CatalogRefused('Ce produit n’existe plus.', 'lots');
    }

    private function lockLot(int $lotId): object
    {
        $variant = DB::table('stock_lots')->where('id', $lotId)->value('variant_id') ?? abort(404);
        DB::table('product_variants')->where('id', $variant)->lockForUpdate()->first();

        return DB::table('stock_lots')->where('id', $lotId)->lockForUpdate()->first();
    }

    private function refuseOpenOrders(int $productId): void
    {
        $open = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.product_id', $productId)->whereIn('orders.status', self::OPEN)->exists();
        if ($open) {
            throw new CatalogRefused('Impossible tant que des commandes de ce produit sont en cours.', 'lots');
        }
    }

    private function checkDays(int $minDays): void
    {
        if ($minDays < 0 || $minDays > 1000) {
            throw new CatalogRefused('Durée minimale : de 0 à 1000 jours.', 'lots');
        }
    }

    private function insertLot(int $variantId, string $number, string $expiresOn, int $quantity, int $minDays): void
    {
        $number = trim($number);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiresOn);
        if ($number === '' || mb_strlen($number) > 60 || ! $date || $date->format('Y-m-d') !== $expiresOn || $quantity < 0) {
            throw new CatalogRefused('Chaque lot demande un numéro, une date de péremption et une quantité.', 'lots');
        }
        if ($expiresOn < self::limit($minDays)) {
            throw new CatalogRefused('Ce lot est déjà trop proche de sa date pour être mis en vente.', 'lots');
        }
        if (DB::table('stock_lots')->where('variant_id', $variantId)->where('lot_number', $number)->exists()) {
            throw new CatalogRefused('Ce numéro de lot est saisi deux fois.', 'lots');
        }
        DB::table('stock_lots')->insert([
            'variant_id' => $variantId, 'lot_number' => $number, 'expires_on' => $expiresOn, 'quantity' => $quantity, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
