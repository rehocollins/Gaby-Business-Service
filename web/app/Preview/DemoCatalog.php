<?php

namespace App\Preview;

use Illuminate\Support\Str;

/**
 * Catalogue FICTIF servant uniquement à l'aperçu des écrans.
 * Noms, prix, stocks et caractéristiques sont inventés. Rien n'est lu en base.
 */
final class DemoCatalog
{
    /** @return list<array{slug: string, name: string, children: array<mixed>}> */
    public static function categoryTree(): array
    {
        $c = fn (string $slug, string $name, array $children = []) => compact('slug', 'name', 'children');

        return [
            $c('epices', 'Épices'),                                   // sans sous-catégorie
            $c('soins-de-peau', 'Soins de peau', [$c('savons', 'Savons'), $c('beurres-et-huiles', 'Beurres et huiles')]),
            $c('sous-vetements', 'Sous-vêtements', [
                $c('femmes', 'Femmes', [$c('brassieres', 'Brassières')]),
                $c('hommes', 'Hommes'),
                $c('enfants', 'Enfants'),
            ]),
            $c('maison', 'Maison', [$c('cuisine', 'Cuisine'), $c('rangement', 'Rangement')]),
        ];
    }

    /** Chemin depuis la racine jusqu'à la catégorie, ou liste vide si inconnue. */
    public static function path(string $slug, ?array $nodes = null, array $trail = []): array
    {
        foreach ($nodes ?? self::categoryTree() as $node) {
            $here = [...$trail, $node];
            if ($node['slug'] === $slug) {
                return $here;
            }
            if ($found = self::path($slug, $node['children'], $here)) {
                return $found;
            }
        }

        return [];
    }

    /** La catégorie et toutes ses sous-catégories. @return list<string> */
    public static function branch(array $node): array
    {
        return [$node['slug'], ...array_merge([], ...array_map(self::branch(...), $node['children']))];
    }

    /** Produits de toute la branche, chacun une seule fois. @return list<array<string, mixed>> */
    public static function inCategory(array $node): array
    {
        $branch = self::branch($node);

        return array_values(array_filter(self::products(), fn ($p) => array_intersect($p['categories'], $branch) !== []));
    }

    /** Recherche insensible aux majuscules et aux accents. @return list<array<string, mixed>> */
    public static function search(string $query): array
    {
        $needle = Str::lower(Str::ascii(trim($query)));

        return array_values(array_filter(
            self::products(),
            fn ($p) => $needle === '' || str_contains(Str::lower(Str::ascii($p['name'].' '.implode(' ', $p['keywords']))), $needle),
        ));
    }

    public static function find(string $slug): ?array
    {
        return collect(self::products())->firstWhere('slug', $slug);
    }

    /** Zones FICTIVES : ni les vrais quartiers, ni les vrais tarifs. @return array<int, array<string, mixed>> */
    public static function zones(): array
    {
        return [
            1 => ['name' => 'Yaoundé — Zone A (exemple)', 'neighborhoods' => 'Quartier fictif A1, quartier fictif A2, quartier fictif A3', 'fee' => 1000, 'free_above' => 50000, 'delay' => '24 à 48 h'],
            2 => ['name' => 'Yaoundé — Zone B (exemple)', 'neighborhoods' => 'Quartier fictif B1, quartier fictif B2', 'fee' => 1500, 'free_above' => null, 'delay' => '48 h'],
            3 => ['name' => 'Yaoundé — Zone C (exemple)', 'neighborhoods' => 'Quartier fictif C1, quartier fictif C2, quartier fictif C3, quartier fictif C4', 'fee' => 2000, 'free_above' => null, 'delay' => '48 à 72 h'],
        ];
    }

    /** Points de retrait FICTIFS. @return array<int, array<string, string>> */
    public static function pickups(): array
    {
        return [
            1 => ['name' => 'Boutique (exemple)', 'address' => 'Adresse fictive, avec un point de repère, Yaoundé', 'delay' => 'Prête en général sous 24 h'],
        ];
    }

    /** @return list<array<string, mixed>> la première catégorie d'un produit est la principale */
    public static function products(): array
    {
        static $products = null;

        return $products ??= [
            self::product('poivre-de-penja', 'Poivre de Penja (exemple)', ['epices'], '#7A2416', [
                'Poids' => ['100 g', '250 g', '500 g'],
            ], [[2500, 2000, 12, 60], [5500, 4800, 6, 25], [10000, 9000, 4, 0]], [
                'Forme' => 'Grains entiers', 'Conditionnement' => 'Sachet', 'Univers' => 'Gaby Spices', 'Usage' => 'Cuisine',
            ], ['poivre', 'épice', 'penja'], featured: true),
            self::product('melange-epices-grillades', 'Mélange d’épices pour grillades (exemple)', ['epices', 'cuisine'], '#9A3412', [
                'Poids' => ['80 g', '200 g'],
            ], [[1500, 1200, 10, 40], [3200, 2700, 10, 18]], [
                'Forme' => 'Poudre', 'Conditionnement' => 'Pot', 'Univers' => 'Gaby Spices',
            ], ['mélange', 'grillade', 'épice'], featured: true),
            self::product('djansang', 'Djansang (exemple)', ['epices'], '#A16207', [], [[2000, 1700, 10, 35]], [
                'Forme' => 'Graines', 'Conditionnement' => 'Sachet',
            ], ['djansang', 'épice']),
            self::product('savon-karite', 'Savon au karité (exemple)', ['savons'], '#B08968', [
                'Parfum' => ['Nature', 'Miel'],
            ], [[1500, 1200, 12, 80], [1700, 1400, 12, 0]], [
                'Poids' => '150 g', 'Type de peau' => 'À préciser',
            ], ['savon', 'karité', 'soin'], featured: true),
            self::product('beurre-de-karite', 'Beurre de karité (exemple)', ['beurres-et-huiles'], '#CA8A04', [
                'Contenance' => ['100 ml', '250 ml'],
            ], [[2500, null, null, 30], [5000, 4400, 6, 14]], [
                'Conditionnement' => 'Pot',
            ], ['beurre', 'karité', 'soin']),
            self::product('brassiere-coton', 'Brassière en coton (exemple)', ['brassieres'], '#9D174D', [
                'Couleur' => ['Noir', 'Beige'], 'Taille' => ['S', 'M', 'L'],
            ], [[3500, 2900, 6, 9], [3500, 2900, 6, 12], [3500, 2900, 6, 0], [3500, 2900, 6, 4], [3500, 2900, 6, 7], [3800, 3200, 6, 5]], [
                'Matière' => 'Coton (exemple)', 'Public' => 'Femmes',
            ], ['brassière', 'sous-vêtement'], featured: true),
            self::product('boxer-homme', 'Boxer homme, lot de 3 (exemple)', ['hommes'], '#1E3A5F', [
                'Taille' => ['M', 'L', 'XL'],
            ], [[5000, 4200, 6, 20], [5000, 4200, 6, 16], [5500, 4700, 6, 3]], [
                'Contenu' => '3 pièces', 'Public' => 'Hommes',
            ], ['boxer', 'sous-vêtement']),
            self::product('ensemble-enfant', 'Sous-vêtements enfant (exemple)', ['enfants'], '#0F766E', [
                'Âge' => ['4-6 ans', '7-9 ans'],
            ], [[3000, 2500, 10, 22], [3200, 2700, 10, 15]], [
                'Public' => 'Enfants',
            ], ['enfant', 'sous-vêtement']),
            self::product('marmite-inox', 'Marmite en inox (exemple)', ['cuisine'], '#475569', [
                'Capacité' => ['5 L', '10 L'],
            ], [[12000, 10500, 4, 8], [19000, 17000, 4, 5]], [
                'Matière' => 'Inox (exemple)', 'Couvercle' => 'Inclus',
            ], ['marmite', 'casserole', 'maison'], featured: true),
            self::product('boites-rangement', 'Boîtes de rangement (exemple)', ['rangement', 'cuisine'], '#4338CA', [
                'Lot' => ['3 boîtes'],
            ], [[4500, 3900, 8, 0]], [
                'Matière' => 'Plastique (exemple)',
            ], ['boîte', 'rangement', 'maison']),
        ];
    }

    /**
     * @param  array<string, list<string>>  $options  nom d'option => valeurs
     * @param  list<array{0: int, 1: int|null, 2: int|null, 3: int}>  $rows  prix, gros, seuil, stock,
     *                                                                       dans l'ordre des combinaisons
     */
    private static function product(string $slug, string $name, array $categories, string $tint, array $options, array $rows, array $attributes, array $keywords, bool $featured = false): array
    {
        $combinations = [[]];
        foreach ($options as $values) {
            $combinations = array_merge(...array_map(
                fn (array $c) => array_map(fn (string $v) => [...$c, $v], $values),
                $combinations,
            ));
        }

        $variants = [];
        foreach ($combinations as $i => $values) {
            [$price, $wholesale, $min, $stock] = $rows[$i];
            $variants[] = [
                'id' => $i + 1, 'values' => $values, 'label' => implode(' / ', $values) ?: 'Standard',
                'price' => $price, 'wholesale' => $wholesale, 'min' => $min, 'stock' => $stock,
            ];
        }
        $description = 'Description fictive utilisée pour présenter la mise en page. La vraie description sera saisie dans l’administration.';

        return compact('slug', 'name', 'categories', 'tint', 'options', 'variants', 'attributes', 'keywords', 'featured', 'description');
    }
}
