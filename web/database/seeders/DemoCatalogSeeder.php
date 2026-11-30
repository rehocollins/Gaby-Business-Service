<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Produits, zones et point de retrait D'ESSAI. Tout est inventé : noms, prix,
 * stocks, quartiers et caractéristiques. Réservé au développement et aux tests.
 *
 * php artisan db:seed --class=DemoCatalogSeeder
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Les données d\'essai sont interdites hors développement.');
        }
        // Ne jamais mélanger les essais à un catalogue déjà saisi.
        foreach (['categories', 'products', 'delivery_zones', 'pickup_locations'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException("La table « $table » contient déjà des données : rien n'a été ajouté.");
            }
        }

        DB::transaction(function () {
            $categories = $this->categories();
            foreach ($this->products() as $product) {
                $this->product($categories, ...$product);
            }
            $this->delivery();
        });
    }

    /** @return array<string, int> slug => identifiant */
    private function categories(): array
    {
        // slug => [nom, slug de la parente] ; une parente précède toujours ses enfants.
        $tree = [
            'epices' => ['Épices', null],                                    // sans sous-catégorie
            'soins-de-peau' => ['Soins de peau', null],
            'savons' => ['Savons', 'soins-de-peau'],
            'beurres-et-huiles' => ['Beurres et huiles', 'soins-de-peau'],
            'sous-vetements' => ['Sous-vêtements', null],
            'femmes' => ['Femmes', 'sous-vetements'],
            'brassieres' => ['Brassières', 'femmes'],
            'hommes' => ['Hommes', 'sous-vetements'],
            'enfants' => ['Enfants', 'sous-vetements'],
            'maison' => ['Maison', null],
            'cuisine' => ['Cuisine', 'maison'],
            'rangement' => ['Rangement', 'maison'],
        ];

        $ids = [];
        $position = 0;
        foreach ($tree as $slug => [$name, $parent]) {
            $ids[$slug] = DB::table('categories')->insertGetId([
                'slug' => $slug, 'name' => $name, 'parent_id' => $parent ? $ids[$parent] : null,
                'position' => ++$position, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $categoryIds
     * @param  list<string>  $categories  la première est la principale
     * @param  array<string, list<string>>  $options  nom d'option => valeurs
     * @param  list<array{0: int, 1: int|null, 2: int|null, 3: int}>  $rows  prix, gros, seuil, stock,
     *                                                                       dans l'ordre des combinaisons
     * @param  array<string, string>  $attributes
     */
    private function product(array $categoryIds, string $slug, string $name, array $categories, array $options, array $rows, array $attributes, string $keywords, bool $featured = false): void
    {
        $productId = DB::table('products')->insertGetId([
            'primary_category_id' => $categoryIds[$categories[0]], 'slug' => $slug, 'name' => $name,
            'description' => 'Description fictive utilisée pour présenter la mise en page. La vraie description sera saisie dans l’administration.',
            'keywords' => $keywords, 'featured' => $featured, 'published' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($categories as $category) {
            DB::table('category_product')->insert(['category_id' => $categoryIds[$category], 'product_id' => $productId]);
        }

        $position = 0;
        foreach ($attributes as $attribute => $value) {
            DB::table('product_attributes')->insert([
                'product_id' => $productId, 'name' => $attribute, 'value' => $value,
                'highlighted' => $position < 6, 'position' => ++$position,
            ]);
        }

        // Toutes les combinaisons de valeurs, dans l'ordre des options.
        $combinations = [[]];
        $optionPosition = 0;
        foreach ($options as $option => $values) {
            $optionId = DB::table('product_options')->insertGetId([
                'product_id' => $productId, 'name' => $option, 'position' => ++$optionPosition,
            ]);
            $stored = [];
            foreach ($values as $i => $label) {
                $stored[] = ['label' => $label, 'id' => DB::table('product_option_values')->insertGetId([
                    'option_id' => $optionId, 'label' => $label, 'position' => $i + 1,
                ])];
            }
            $combinations = array_merge(...array_map(
                fn (array $c) => array_map(fn (array $v) => [...$c, $v], $stored),
                $combinations,
            ));
        }

        foreach ($combinations as $i => $values) {
            [$price, $wholesale, $min, $stock] = $rows[$i];
            $variantId = DB::table('product_variants')->insertGetId([
                'product_id' => $productId, 'label' => implode(' / ', array_column($values, 'label')) ?: 'Standard',
                'price' => $price, 'wholesale_price' => $wholesale, 'min_wholesale_qty' => $min, 'stock' => $stock,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($values as $value) {
                DB::table('variant_option_values')->insert(['variant_id' => $variantId, 'option_value_id' => $value['id']]);
            }
            // Le stock initial est tracé comme tout autre mouvement.
            if ($stock > 0) {
                DB::table('stock_movements')->insert([
                    'variant_id' => $variantId, 'delta' => $stock, 'reason' => 'demo_initial',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function delivery(): void
    {
        $zones = [
            ['Yaoundé — Zone A (exemple)', 'Quartier fictif A1, quartier fictif A2, quartier fictif A3', 1000, 50000, '24 à 48 h'],
            ['Yaoundé — Zone B (exemple)', 'Quartier fictif B1, quartier fictif B2', 1500, null, '48 h'],
            ['Yaoundé — Zone C (exemple)', 'Quartier fictif C1, quartier fictif C2, quartier fictif C3, quartier fictif C4', 2000, null, '48 à 72 h'],
        ];
        foreach ($zones as $i => [$name, $neighborhoods, $fee, $freeAbove, $delay]) {
            DB::table('delivery_zones')->insert([
                'name' => $name, 'neighborhoods' => $neighborhoods, 'fee' => $fee, 'free_above' => $freeAbove,
                'delay_text' => $delay, 'position' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('pickup_locations')->insert([
            'name' => 'Boutique (exemple)', 'address' => 'Adresse fictive, avec un point de repère, Yaoundé',
            'preparation_delay' => 'Prête en général sous 24 h', 'position' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<array<int, mixed>> */
    private function products(): array
    {
        return [
            ['poivre-de-penja', 'Poivre de Penja (exemple)', ['epices'], ['Poids' => ['100 g', '250 g', '500 g']],
                [[2500, 2000, 12, 60], [5500, 4800, 6, 25], [10000, 9000, 4, 0]],
                ['Forme' => 'Grains entiers', 'Conditionnement' => 'Sachet', 'Univers' => 'Gaby Spices', 'Usage' => 'Cuisine'],
                'poivre, épice, penja', true],
            ['melange-epices-grillades', 'Mélange d’épices pour grillades (exemple)', ['epices', 'cuisine'], ['Poids' => ['80 g', '200 g']],
                [[1500, 1200, 10, 40], [3200, 2700, 10, 18]],
                ['Forme' => 'Poudre', 'Conditionnement' => 'Pot', 'Univers' => 'Gaby Spices'],
                'mélange, grillade, épice', true],
            ['djansang', 'Djansang (exemple)', ['epices'], [], [[2000, 1700, 10, 35]],
                ['Forme' => 'Graines', 'Conditionnement' => 'Sachet'], 'djansang, épice'],
            ['savon-karite', 'Savon au karité (exemple)', ['savons'], ['Parfum' => ['Nature', 'Miel']],
                [[1500, 1200, 12, 80], [1700, 1400, 12, 0]],
                ['Poids' => '150 g', 'Type de peau' => 'À préciser'], 'savon, karité, soin', true],
            ['beurre-de-karite', 'Beurre de karité (exemple)', ['beurres-et-huiles'], ['Contenance' => ['100 ml', '250 ml']],
                [[2500, null, null, 30], [5000, 4400, 6, 14]],
                ['Conditionnement' => 'Pot'], 'beurre, karité, soin'],
            ['brassiere-coton', 'Brassière en coton (exemple)', ['brassieres'], ['Couleur' => ['Noir', 'Beige'], 'Taille' => ['S', 'M', 'L']],
                [[3500, 2900, 6, 9], [3500, 2900, 6, 12], [3500, 2900, 6, 0], [3500, 2900, 6, 4], [3500, 2900, 6, 7], [3800, 3200, 6, 5]],
                ['Matière' => 'Coton (exemple)', 'Public' => 'Femmes'], 'brassière, sous-vêtement', true],
            ['boxer-homme', 'Boxer homme, lot de 3 (exemple)', ['hommes'], ['Taille' => ['M', 'L', 'XL']],
                [[5000, 4200, 6, 20], [5000, 4200, 6, 16], [5500, 4700, 6, 3]],
                ['Contenu' => '3 pièces', 'Public' => 'Hommes'], 'boxer, sous-vêtement'],
            ['ensemble-enfant', 'Sous-vêtements enfant (exemple)', ['enfants'], ['Âge' => ['4-6 ans', '7-9 ans']],
                [[3000, 2500, 10, 22], [3200, 2700, 10, 15]],
                ['Public' => 'Enfants'], 'enfant, sous-vêtement'],
            ['marmite-inox', 'Marmite en inox (exemple)', ['cuisine'], ['Capacité' => ['5 L', '10 L']],
                [[12000, 10500, 4, 8], [19000, 17000, 4, 5]],
                ['Matière' => 'Inox (exemple)', 'Couvercle' => 'Inclus'], 'marmite, casserole, maison', true],
            ['boites-rangement', 'Boîtes de rangement (exemple)', ['rangement', 'cuisine'], ['Lot' => ['3 boîtes']],
                [[4500, 3900, 8, 0]],
                ['Matière' => 'Plastique (exemple)'], 'boîte, rangement, maison'],
        ];
    }
}
