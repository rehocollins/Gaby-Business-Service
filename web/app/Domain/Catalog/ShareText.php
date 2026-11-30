<?php

namespace App\Domain\Catalog;

/** Le texte d'une publication sur les réseaux sociaux, préparé à partir de la fiche d'un produit. */
final class ShareText
{
    /** Ce que l'équipe peut mettre ou retirer. Le nom est toujours présent. */
    public const PARTS = [
        'description' => 'Description',
        'details' => 'Caractéristiques',
        'prix' => 'Prix à l’unité',
        'gros' => 'Prix de gros',
        'quantite' => 'Quantité disponible (stock)',
    ];

    /**
     * @param  array{product: object, options: array<string, list<string>>, variants: list<object>, attributes: list<object>}  $data  voir AdminCatalog::product()
     * @param  list<string>  $parts  clés de PARTS
     */
    public static function build(array $data, array $parts): string
    {
        $has = fn (string $part) => in_array($part, $parts, true);
        $blocks = [$data['product']->name];

        if ($has('description') && trim((string) $data['product']->description) !== '') {
            $blocks[] = trim(str_replace("\r\n", "\n", $data['product']->description));
        }
        if ($has('details') && $data['attributes'] !== []) {
            $blocks[] = implode("\n", array_map(fn (object $a) => "• $a->name : $a->value", $data['attributes']));
        }
        foreach (self::variants($data, $has) as $block) {
            $blocks[] = $block;
        }
        $blocks[] = 'Livraison à '.config('shop.city').'.';

        return implode("\n\n", $blocks);
    }

    /** Seules les variantes proposées à la vente sont annoncées. @return list<string> */
    private static function variants(array $data, callable $has): array
    {
        $variants = array_values(array_filter($data['variants'], fn (object $v) => (bool) $v->active));
        $named = $data['options'] !== [] || count($variants) > 1;

        $blocks = [];
        foreach ($variants as $v) {
            $lines = [];
            if ($has('prix')) {
                $lines[] = 'Prix à l’unité : '.self::amount((int) $v->price);
            }
            if ($has('gros') && $v->wholesale_price !== null && $v->min_wholesale_qty !== null) {
                $lines[] = 'Prix de gros : '.self::amount((int) $v->wholesale_price)." l’unité, à partir de $v->min_wholesale_qty";
            }
            if ($has('quantite')) {
                $lines[] = (int) $v->stock > 0 ? "Quantité disponible : $v->stock" : 'En rupture de stock pour le moment';
            }
            if ($lines !== []) {
                $blocks[] = implode("\n", $named ? ["▸ $v->label", ...$lines] : $lines);
            }
        }

        return $blocks;
    }

    /** Espaces ordinaires : certaines applications affichent mal les espaces spéciales. */
    private static function amount(int $amount): string
    {
        return number_format($amount, 0, ',', ' ').' FCFA';
    }
}
