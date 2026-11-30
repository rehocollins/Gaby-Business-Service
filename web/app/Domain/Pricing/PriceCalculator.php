<?php

namespace App\Domain\Pricing;

use InvalidArgumentException;

/** Calculs en FCFA, nombres entiers uniquement. */
final class PriceCalculator
{
    /**
     * Prix d'une ligne. Le prix de gros s'applique par variante, sans mélange.
     *
     * @return array{unit_price: int, total: int, savings: int}
     */
    public static function line(int $retailPrice, ?int $wholesalePrice, ?int $minWholesaleQty, int $quantity): array
    {
        if ($quantity < 1 || $retailPrice < 0) {
            throw new InvalidArgumentException('Quantité ou prix invalide.');
        }

        $wholesale = $wholesalePrice !== null && $minWholesaleQty !== null && $quantity >= $minWholesaleQty;
        // Garde-fou : un prix de gros mal saisi ne doit jamais augmenter le prix.
        $unit = $wholesale ? min($wholesalePrice, $retailPrice) : $retailPrice;

        return [
            'unit_price' => $unit,
            'total' => $unit * $quantity,
            'savings' => ($retailPrice - $unit) * $quantity,
        ];
    }

    /**
     * Frais de livraison à domicile. Gratuite si le sous-total AVANT réduction
     * atteint le seuil ; jamais gratuite sans seuil.
     */
    public static function deliveryFee(int $baseFee, ?int $freeAbove, int $subtotalBeforeDiscount): int
    {
        return $freeAbove !== null && $subtotalBeforeDiscount >= $freeAbove ? 0 : $baseFee;
    }
}
