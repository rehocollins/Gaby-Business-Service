<?php

namespace App\Domain\Cart;

use App\Domain\Catalog\CatalogReader;
use App\Domain\Discounts\Discounts;
use App\Domain\Pricing\PriceCalculator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Devis d'un panier à partir des prix et du stock ACTUELS de la base. Le
 * navigateur n'envoie que des articles et des quantités. Rien n'est réservé :
 * CreateOrder revérifie tout au moment de commander.
 */
final class CartQuote
{
    public function __construct(private CatalogReader $catalog) {}

    /**
     * @param  list<array{p: string, v: int, q: int}>  $items  slug du produit, identifiant de variante, quantité
     * @return array<string, mixed>
     */
    public function for(array $items, ?string $mode = null, ?int $zoneId = null, ?int $pickupId = null, string $code = ''): array
    {
        // Deux entrées identiques sont additionnées avant tout calcul.
        $wanted = [];
        foreach ($items as $item) {
            $key = $item['p'].'#'.$item['v'];
            $wanted[$key] = ['p' => $item['p'], 'v' => (int) $item['v'], 'q' => ($wanted[$key]['q'] ?? 0) + (int) $item['q']];
        }

        $products = [];
        foreach (array_unique(array_column($wanted, 'p')) as $slug) {
            $products[$slug] = $this->catalog->find($slug);
        }

        $lines = [];
        $subtotal = $savings = $count = 0;
        $valid = $wanted !== [];

        foreach ($wanted as $item) {
            $product = $products[$item['p']];
            $variant = $product ? collect($product['variants'])->firstWhere('id', $item['v']) : null;

            if (! $variant) {
                $lines[] = [
                    'p' => $item['p'], 'v' => $item['v'], 'q' => $item['q'], 'name' => __('Article indisponible'), 'variant' => '',
                    'tint' => '#a3a3a3', 'url' => null, 'stock' => 0, 'problem' => __('Cet article n’est plus disponible. Retirez-le pour continuer.'),
                ];
                $valid = false;

                continue;
            }

            $line = [
                'p' => $product['slug'], 'v' => $variant['id'], 'q' => $item['q'],
                'name' => $product['name'], 'variant' => $variant['label'], 'tint' => $product['tint'],
                'image' => $product['images'][0]['thumb'] ?? null,
                'url' => route('product', ['slug' => $product['slug'], 'v' => $variant['id']], false),
                'stock' => $variant['stock'], 'problem' => null,
            ];

            if ($item['q'] > $variant['stock']) {
                // Rien n'est modifié sans l'accord du client.
                $line['problem'] = $variant['stock'] === 0
                    ? __('Rupture de stock. Retirez cet article pour continuer.')
                    : __('Seulement :n en stock. Réduisez la quantité pour continuer.', ['n' => $variant['stock']]);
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
                    ? __('Encore :n pour le prix de gros', ['n' => $variant['min'] - $item['q']])
                    : null,
            ];
        }

        $fee = null;
        $zone = null;
        $pickup = null;
        $deliveryLabel = $mode === 'shipping' ? __('Choisissez une destination') : __('Choisissez une zone');
        if ($mode === 'pickup') {
            $pickup = $pickupId ? DB::table('pickup_locations')->where('id', $pickupId)->where('active', true)->first() : null;
            [$fee, $deliveryLabel] = $pickup ? [0, __('Retrait en boutique : GRATUIT')] : [null, __('Choisissez un point de retrait')];
        } elseif (in_array($mode, ['delivery', 'shipping'], true) && $zoneId) {
            $zone = DB::table('delivery_zones')->where('id', $zoneId)->where('active', true)
                ->where('kind', $mode === 'shipping' ? 'shipping' : 'local')->first();
            if ($zone) {
                $fee = PriceCalculator::deliveryFee((int) $zone->fee, $zone->free_above === null ? null : (int) $zone->free_above, $subtotal);
                $deliveryLabel = $fee === 0 ? __('GRATUIT') : Money::fcfa($fee);
            }
        }

        // Estimation : la limite par client est vérifiée au moment de commander.
        $code = Discounts::normalize($code);
        $discount = 0;
        $codeMessage = null;
        if ($code !== '') {
            $row = DB::table('discount_codes')->where('code', $code)->first();
            $codeMessage = Discounts::refusal($row, $subtotal);
            if ($codeMessage === null) {
                $discount = Discounts::amount(Discounts::terms($row), $subtotal);
                $codeMessage = __('Code appliqué.');
            }
        }
        $total = $subtotal - $discount + ($fee ?? 0);

        return [
            'valid' => $valid,
            'discount' => $discount > 0 ? Money::fcfa($discount) : null,
            'discount_message' => $codeMessage,
            'lines' => $lines,
            'count' => $count,
            'subtotal' => Money::fcfa($subtotal),
            'savings' => $savings > 0 ? Money::fcfa($savings) : null,
            'delivery' => $deliveryLabel,
            'delivery_chosen' => $fee !== null,
            'zone_name' => $zone?->name,
            'pickup_name' => $pickup?->name,
            'total_amount' => $total,
            'total' => Money::fcfa($total),
        ];
    }
}
