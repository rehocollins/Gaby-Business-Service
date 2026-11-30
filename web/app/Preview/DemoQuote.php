<?php

namespace App\Preview;

use App\Domain\Pricing\PriceCalculator;

/**
 * Devis d'un panier d'aperçu. Comme dans la vraie commande, le serveur fixe les
 * prix : le navigateur n'envoie que des articles et des quantités.
 */
final class DemoQuote
{
    /**
     * @param  list<array{p: string, v: int, q: int}>  $items
     * @return array<string, mixed>
     */
    public static function for(array $items, ?string $mode = null, ?int $zoneId = null, ?int $pickupId = null): array
    {
        // Deux entrées identiques sont additionnées avant tout calcul.
        $wanted = [];
        foreach ($items as $item) {
            $key = $item['p'].'#'.$item['v'];
            $wanted[$key] = ['p' => $item['p'], 'v' => (int) $item['v'], 'q' => ($wanted[$key]['q'] ?? 0) + (int) $item['q']];
        }

        $lines = [];
        $subtotal = $savings = $count = 0;
        $valid = $wanted !== [];

        foreach ($wanted as $item) {
            $product = DemoCatalog::find($item['p']);
            $variant = $product ? collect($product['variants'])->firstWhere('id', $item['v']) : null;

            if (! $variant) {
                $lines[] = ['p' => $item['p'], 'v' => $item['v'], 'q' => $item['q'], 'name' => 'Article indisponible', 'variant' => '', 'tint' => '#a3a3a3', 'url' => null, 'stock' => 0, 'problem' => 'Cet article n’est plus disponible. Retirez-le pour continuer.'];
                $valid = false;

                continue;
            }

            $line = [
                'p' => $product['slug'], 'v' => $variant['id'], 'q' => $item['q'],
                'name' => $product['name'], 'variant' => $variant['label'], 'tint' => $product['tint'],
                'url' => route('product', ['slug' => $product['slug'], 'v' => $variant['id']], false),
                'stock' => $variant['stock'], 'problem' => null,
            ];

            if ($item['q'] > $variant['stock']) {
                // Rien n'est modifié sans l'accord du client.
                $line['problem'] = $variant['stock'] === 0
                    ? 'Rupture de stock. Retirez cet article pour continuer.'
                    : "Seulement {$variant['stock']} en stock. Réduisez la quantité pour continuer.";
                $valid = false;
                $lines[] = $line;

                continue;
            }

            $price = PriceCalculator::line($variant['price'], $variant['wholesale'], $variant['min'], $item['q']);
            $subtotal += $price['total'];
            $savings += $price['savings'];
            $count += $item['q'];
            $lines[] = $line + [
                'unit' => Money::fcfa($price['unit_price']),
                'total' => Money::fcfa($price['total']),
                'wholesale' => $price['savings'] > 0,
                'hint' => $variant['wholesale'] !== null && $item['q'] < $variant['min'] && $variant['min'] <= $variant['stock']
                    ? 'Encore '.($variant['min'] - $item['q']).' pour le prix de gros'
                    : null,
            ];
        }

        $fee = null;
        $deliveryLabel = 'Choisissez une zone';
        if ($mode === 'pickup' && isset(DemoCatalog::pickups()[$pickupId])) {
            $fee = 0;
            $deliveryLabel = 'Retrait en boutique : GRATUIT';
        } elseif ($mode === 'pickup') {
            $deliveryLabel = 'Choisissez un point de retrait';
        } elseif ($mode === 'delivery' && isset(DemoCatalog::zones()[$zoneId])) {
            $zone = DemoCatalog::zones()[$zoneId];
            $fee = PriceCalculator::deliveryFee($zone['fee'], $zone['free_above'], $subtotal);
            $deliveryLabel = $fee === 0 ? 'GRATUIT' : Money::fcfa($fee);
        }

        return [
            'valid' => $valid,
            'lines' => $lines,
            'count' => $count,
            'subtotal' => Money::fcfa($subtotal),
            'savings' => $savings > 0 ? Money::fcfa($savings) : null,
            'delivery' => $deliveryLabel,
            'delivery_chosen' => $fee !== null,
            'total_amount' => $subtotal + ($fee ?? 0),
            'total' => Money::fcfa($subtotal + ($fee ?? 0)),
        ];
    }
}
