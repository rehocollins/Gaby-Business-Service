<?php

namespace App\Domain\Stock;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Seul moyen pour l'équipe de changer la réserve en ligne. Chaque changement
 * laisse un mouvement ; une même demande n'est appliquée qu'une fois.
 */
final class AdjustStock
{
    public const ADD = 'add';

    public const REMOVE = 'remove';

    /** Correction après comptage : on saisit la quantité comptée. */
    public const SET = 'set';

    public const REASONS = [self::ADD => 'restock', self::REMOVE => 'removal', self::SET => 'correction'];

    public const MAX_QUANTITY = 1000000;

    private const MAX_STOCK = 10000000;

    private const REUSED = 'Ce formulaire a déjà servi. Rechargez la page.';

    /**
     * @param  int|null  $expected  stock affiché au moment du comptage, obligatoire pour une correction
     * @return bool faux si cette demande avait déjà été appliquée
     */
    public function handle(int $actorId, int $variantId, string $type, int $quantity, string $requestId, ?int $expected = null): bool
    {
        if (! isset(self::REASONS[$type]) || preg_match('/\A[A-Za-z0-9-]{16,60}\z/', $requestId) !== 1) {
            throw new CatalogRefused('Demande invalide. Rechargez la page.', 'quantity');
        }
        if ($quantity < ($type === self::SET ? 0 : 1) || $quantity > self::MAX_QUANTITY) {
            throw new CatalogRefused('Quantité invalide.', 'quantity');
        }
        $reason = self::REASONS[$type];
        $key = "adj-$requestId";

        try {
            return DB::transaction(function () use ($actorId, $variantId, $type, $quantity, $expected, $reason, $key) {
                StaffGuard::authorize($actorId, Ability::AdjustStock);
                $variant = DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->first()
                    ?? throw new CatalogRefused('Cette variante n’existe plus.');

                // Lu après le verrou : un double envoi simultané voit le premier mouvement.
                $done = DB::table('stock_movements')->where('request_id', $key)->first();
                if ($done) {
                    $same = (int) $done->variant_id === $variantId && $done->reason === $reason
                        && ($type === self::SET || (int) $done->delta === ($type === self::ADD ? $quantity : -$quantity));

                    return $same ? false : throw new CatalogRefused(self::REUSED, 'quantity');
                }

                if (Lots::tracked($variantId)) {
                    throw new CatalogRefused('Ce produit est suivi par lot : changez le stock depuis ses lots.', 'quantity');
                }

                $stock = (int) $variant->stock;
                if ($type === self::SET && $expected !== $stock) {
                    throw new CatalogRefused(__('Le stock a changé pendant votre comptage : il est maintenant de :n. Vérifiez, puis recommencez.', ['n' => $stock]), 'quantity');
                }
                $new = match ($type) {
                    self::ADD => $stock + $quantity,
                    self::REMOVE => $stock - $quantity,
                    self::SET => $quantity,
                };
                if ($new < 0) {
                    throw new CatalogRefused(__('Il n’y a que :n en stock.', ['n' => $stock]), 'quantity');
                }
                if ($new > self::MAX_STOCK) {
                    throw new CatalogRefused('Quantité trop grande.', 'quantity');
                }
                if ($new === $stock) {
                    throw new CatalogRefused('Le stock est déjà à cette quantité.', 'quantity');
                }

                DB::table('product_variants')->where('id', $variantId)->update(['stock' => $new, 'updated_at' => now()]);
                DB::table('stock_movements')->insert([
                    'variant_id' => $variantId, 'delta' => $new - $stock, 'reason' => $reason, 'user_id' => $actorId,
                    'request_id' => $key, 'created_at' => now(), 'updated_at' => now(),
                ]);
                AuditLog::record($actorId, 'stock_adjusted', 'variant', $variantId, ['stock' => $stock], ['stock' => $new, 'reason' => $reason]);

                return true;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new CatalogRefused(self::REUSED, 'quantity');   // même identifiant sur une autre variante
        }
    }
}
