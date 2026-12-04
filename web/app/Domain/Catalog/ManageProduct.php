<?php

namespace App\Domain\Catalog;

use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saisie des produits. Le stock n'est JAMAIS écrit ici : une variante naît à 0
 * et ne change ensuite que par AdjustStock et les commandes.
 *
 * Ordre des verrous : auteur, catégories, produit, puis variantes.
 */
final class ManageProduct
{
    public const MAX_OPTIONS = 3;

    public const MAX_VALUES = 30;

    public const MAX_VARIANTS = 100;

    public const MAX_ATTRIBUTES = 30;

    public const MAX_HIGHLIGHTS = 6;

    public const MAX_PRICE = 100000000;

    /**
     * Crée le produit, NON publié, avec toutes les combinaisons de ses choix.
     *
     * @param  array{name: string, description: string, keywords: string, featured: bool, categories: list<int>, primary: int}  $info
     * @param  list<array{name: string, values: list<string>}>  $options
     * @param  array{price: int, wholesale_price: int|null, min_wholesale_qty: int|null}  $prices  appliqués à chaque variante
     */
    public function create(int $actorId, array $info, array $options, array $prices): int
    {
        return $this->transaction($actorId, function () use ($actorId, $info, $options, $prices) {
            $info = $this->info($info);
            $options = $this->options($options);
            $this->checkPrices($prices);

            $id = DB::table('products')->insertGetId($info['columns'] + [
                'slug' => $this->slug($info['columns']['name']), 'published' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->syncCategories($id, $info['categories']);

            $combinations = [[]];
            foreach ($options as $position => $option) {
                $optionId = DB::table('product_options')->insertGetId(['product_id' => $id, 'name' => $option['name'], 'position' => $position + 1]);
                $values = [];
                foreach ($option['values'] as $i => $label) {
                    $values[] = ['label' => $label, 'id' => DB::table('product_option_values')->insertGetId(['option_id' => $optionId, 'label' => $label, 'position' => $i + 1])];
                }
                $combinations = array_merge(...array_map(
                    fn (array $c) => array_map(fn (array $v) => [...$c, $v], $values),
                    $combinations,
                ));
            }
            foreach ($combinations as $values) {
                $variantId = DB::table('product_variants')->insertGetId($prices + [
                    'product_id' => $id, 'label' => implode(' / ', array_column($values, 'label')) ?: 'Standard',
                    'stock' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach ($values as $value) {
                    DB::table('variant_option_values')->insert(['variant_id' => $variantId, 'option_value_id' => $value['id']]);
                }
            }

            AuditLog::record($actorId, 'product_created', 'product', $id, null,
                $info['columns'] + ['categories' => $info['categories'], 'variants' => count($combinations)] + $prices);

            return $id;
        });
    }

    /**
     * Copie la fiche, les choix, les variantes et les prix — ni le stock, ni les références, ni les photos.
     * La copie n'est pas publiée.
     */
    public function duplicate(int $actorId, int $productId): int
    {
        return $this->transaction($actorId, function () use ($actorId, $productId) {
            $source = $this->lockProduct($productId);
            $name = mb_substr($source->name, 0, 245).' (copie)';
            $id = DB::table('products')->insertGetId([
                'primary_category_id' => $source->primary_category_id, 'name' => $name, 'slug' => $this->slug($name),
                'description' => $source->description, 'keywords' => $source->keywords, 'featured' => false,
                'published' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->syncCategories($id, DB::table('category_product')->where('product_id', $productId)->pluck('category_id')->all());
            foreach (DB::table('product_attributes')->where('product_id', $productId)->orderBy('position')->get() as $a) {
                DB::table('product_attributes')->insert(['product_id' => $id, 'name' => $a->name, 'value' => $a->value, 'highlighted' => $a->highlighted, 'position' => $a->position]);
            }
            $values = [];
            foreach (DB::table('product_options')->where('product_id', $productId)->orderBy('position')->get() as $option) {
                $optionId = DB::table('product_options')->insertGetId(['product_id' => $id, 'name' => $option->name, 'position' => $option->position]);
                foreach (DB::table('product_option_values')->where('option_id', $option->id)->orderBy('position')->get() as $value) {
                    $values[$value->id] = DB::table('product_option_values')->insertGetId(['option_id' => $optionId, 'label' => $value->label, 'position' => $value->position]);
                }
            }
            foreach (DB::table('product_variants')->where('product_id', $productId)->orderBy('id')->get() as $variant) {
                $copy = DB::table('product_variants')->insertGetId([
                    'product_id' => $id, 'label' => $variant->label, 'price' => $variant->price, 'wholesale_price' => $variant->wholesale_price,
                    'min_wholesale_qty' => $variant->min_wholesale_qty, 'low_stock_threshold' => $variant->low_stock_threshold,
                    'active' => $variant->active, 'stock' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach (DB::table('variant_option_values')->where('variant_id', $variant->id)->pluck('option_value_id') as $old) {
                    DB::table('variant_option_values')->insert(['variant_id' => $copy, 'option_value_id' => $values[$old]]);
                }
            }
            AuditLog::record($actorId, 'product_duplicated', 'product', $id, ['source' => $productId], ['name' => $name]);

            return $id;
        });
    }

    /** @param array{name: string, description: string, keywords: string, featured: bool, categories: list<int>, primary: int} $info */
    public function updateInfo(int $actorId, int $productId, array $info): void
    {
        $this->transaction($actorId, function () use ($actorId, $productId, $info) {
            $info = $this->info($info);
            $product = $this->lockProduct($productId);

            $before = collect((array) $product)->only(array_keys($info['columns']))->all();
            $before['categories'] = DB::table('category_product')->where('product_id', $productId)->orderBy('category_id')
                ->pluck('category_id')->map(fn ($c) => (int) $c)->all();

            // L'adresse de la page ne change pas : les liens partagés continuent de fonctionner.
            DB::table('products')->where('id', $productId)->update($info['columns'] + ['updated_at' => now()]);
            $this->syncCategories($productId, $info['categories']);

            AuditLog::record($actorId, 'product_updated', 'product', $productId, $before, $info['columns'] + ['categories' => $info['categories']]);
        });
    }

    /**
     * Prix, référence, seuil d'alerte et activation de chaque variante.
     *
     * @param  array<int, array{price: int, wholesale_price: int|null, min_wholesale_qty: int|null, low_stock_threshold: int, sku: string|null, active: bool}>  $rows
     */
    public function updateVariants(int $actorId, int $productId, array $rows): void
    {
        $this->transaction($actorId, function () use ($actorId, $productId, $rows) {
            $product = $this->lockProduct($productId);
            $variants = DB::table('product_variants')->where('product_id', $productId)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $active = $variants->map(fn ($v) => (bool) $v->active)->all();
            $changes = [];

            foreach ($rows as $variantId => $row) {
                $variant = $variants->get($variantId) ?? throw new CatalogRefused('Une variante n’appartient pas à ce produit.', 'variants');
                $field = "variants.$variantId";
                $this->checkPrices($row, "$variant->label : ", $field);
                if ($row['low_stock_threshold'] < 0 || $row['low_stock_threshold'] > 1000000) {
                    throw new CatalogRefused(__(':nom : seuil d’alerte invalide.', ['nom' => $variant->label]), $field);
                }
                $sku = trim((string) $row['sku']) ?: null;
                if ($sku !== null && mb_strlen($sku) > 64) {
                    throw new CatalogRefused(__(':nom : référence trop longue.', ['nom' => $variant->label]), $field);
                }
                $new = [
                    'price' => $row['price'], 'wholesale_price' => $row['wholesale_price'], 'min_wholesale_qty' => $row['min_wholesale_qty'],
                    'low_stock_threshold' => $row['low_stock_threshold'], 'sku' => $sku, 'active' => $row['active'],
                ];
                $old = [];
                foreach ($new as $column => $value) {
                    $current = $variant->{$column};
                    $current = match (true) {
                        $column === 'active' => (bool) $current,
                        $column === 'sku' || $current === null => $current,
                        default => (int) $current,
                    };
                    $old[$column] = $current;
                }
                $active[$variantId] = $new['active'];
                if ($old !== $new) {
                    $changes[$variantId] = [$old, $new, $field, $variant->label];
                }
            }

            if ($product->published && ! in_array(true, $active, true)) {
                throw new CatalogRefused('Un produit publié garde au moins une variante active : dépubliez-le d’abord.', 'variants');
            }

            foreach ($changes as $variantId => [$old, $new, $field, $label]) {
                try {
                    DB::table('product_variants')->where('id', $variantId)->update($new + ['updated_at' => now()]);
                } catch (UniqueConstraintViolationException) {
                    throw new CatalogRefused(__(':nom : cette référence est déjà utilisée.', ['nom' => $label]), $field);
                }
                AuditLog::record($actorId, 'variant_updated', 'variant', $variantId, $old, $new);
            }
        });
    }

    /** @param list<array{name: string, value: string, highlighted: bool}> $attributes */
    public function updateAttributes(int $actorId, int $productId, array $attributes): void
    {
        $this->transaction($actorId, function () use ($actorId, $productId, $attributes) {
            $this->lockProduct($productId);
            $rows = [];
            foreach ($attributes as $attribute) {
                $name = trim($attribute['name']);
                $value = trim($attribute['value']);
                if ($name === '' && $value === '') {
                    continue;   // ligne laissée vide
                }
                if ($name === '' || $value === '' || mb_strlen($name) > 80 || mb_strlen($value) > 255) {
                    throw new CatalogRefused('Chaque caractéristique demande un nom (80 caractères au plus) et une valeur (255 au plus).', 'attributes');
                }
                $key = mb_strtolower($name);
                if (isset($rows[$key])) {
                    throw new CatalogRefused(__('La caractéristique « :nom » est saisie deux fois.', ['nom' => $name]), 'attributes');
                }
                $rows[$key] = ['product_id' => $productId, 'name' => $name, 'value' => $value, 'highlighted' => $attribute['highlighted'], 'position' => count($rows) + 1];
            }
            if (count($rows) > self::MAX_ATTRIBUTES || count(array_filter($rows, fn (array $r) => $r['highlighted'])) > self::MAX_HIGHLIGHTS) {
                throw new CatalogRefused(__(':n caractéristiques au plus, dont :c caractéristiques clés.', ['n' => self::MAX_ATTRIBUTES, 'c' => self::MAX_HIGHLIGHTS]), 'attributes');
            }

            $before = DB::table('product_attributes')->where('product_id', $productId)->orderBy('position')->get(['name', 'value', 'highlighted'])->map(fn ($a) => (array) $a)->all();
            DB::table('product_attributes')->where('product_id', $productId)->delete();
            DB::table('product_attributes')->insert(array_values($rows));
            AuditLog::record($actorId, 'product_attributes_updated', 'product', $productId, ['attributes' => $before],
                ['attributes' => array_values(array_map(fn (array $r) => array_intersect_key($r, ['name' => 1, 'value' => 1, 'highlighted' => 1]), $rows))]);
        });
    }

    /** « notified_at » reste vide : les notifications de nouveauté ne sont pas encore codées. */
    public function setPublished(int $actorId, int $productId, bool $published): void
    {
        $this->transaction($actorId, function () use ($actorId, $productId, $published) {
            $product = $this->lockProduct($productId);
            if ((bool) $product->published === $published) {
                return;
            }
            if ($published && ! DB::table('product_variants')->where('product_id', $productId)->where('active', true)->where('price', '>', 0)->exists()) {
                throw new CatalogRefused('Pour publier, il faut au moins une variante active avec un prix.', 'published');
            }
            DB::table('products')->where('id', $productId)->update(['published' => $published, 'updated_at' => now()]);
            AuditLog::record($actorId, $published ? 'product_published' : 'product_unpublished', 'product', $productId,
                ['published' => ! $published], ['published' => $published]);
        });
    }

    /**
     * Masque le produit (deleted_at) : les commandes gardent leur copie du nom et de la variante.
     * Les références produit et SKU, uniques, sont libérées pour pouvoir les réutiliser (import).
     */
    public function delete(int $actorId, int $productId): void
    {
        $this->transaction($actorId, function () use ($actorId, $productId) {
            $product = $this->lockProduct($productId);
            $skus = DB::table('product_variants')->where('product_id', $productId)->whereNotNull('sku')->pluck('sku')->all();
            DB::table('product_variants')->where('product_id', $productId)->update(['sku' => null, 'updated_at' => now()]);
            DB::table('products')->where('id', $productId)->update(['deleted_at' => now(), 'published' => false, 'reference' => null, 'updated_at' => now()]);
            AuditLog::record($actorId, 'product_deleted', 'product', $productId,
                ['name' => $product->name, 'reference' => $product->reference, 'skus' => $skus, 'published' => (bool) $product->published], null);
        });
    }

    private function transaction(int $actorId, callable $action): mixed
    {
        return DB::transaction(function () use ($actorId, $action) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);

            return $action();
        }, 3);
    }

    private function lockProduct(int $productId): object
    {
        return DB::table('products')->where('id', $productId)->whereNull('deleted_at')->lockForUpdate()->first()
            ?? throw new CatalogRefused('Ce produit n’existe plus.');
    }

    /**
     * Contrôle la fiche et verrouille en lecture partagée les catégories choisies :
     * aucune ne peut être supprimée pendant l'enregistrement.
     *
     * @return array{columns: array<string, mixed>, categories: list<int>}
     */
    public function info(array $info): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $info['name']));
        if ($name === '' || mb_strlen($name) > 255) {
            throw new CatalogRefused('Le nom est obligatoire (255 caractères au maximum).', 'name');
        }
        if (mb_strlen($info['description']) > 5000 || mb_strlen($info['keywords']) > 500) {
            throw new CatalogRefused('Description (5000 caractères) ou mots-clés (500) trop longs.', 'description');
        }
        $categories = array_values(array_unique(array_map('intval', $info['categories'])));
        sort($categories);
        if ($categories === []) {
            throw new CatalogRefused('Choisissez au moins une catégorie.', 'categories');
        }
        if (DB::table('categories')->whereIn('id', $categories)->orderBy('id')->sharedLock()->get()->count() !== count($categories)) {
            throw new CatalogRefused('Une catégorie choisie n’existe plus.', 'categories');
        }
        if (! in_array($info['primary'], $categories, true)) {
            throw new CatalogRefused('La catégorie principale doit faire partie des catégories cochées.', 'primary');
        }

        return [
            'columns' => [
                'name' => $name, 'description' => trim($info['description']) ?: null, 'keywords' => trim($info['keywords']) ?: null,
                'featured' => $info['featured'], 'primary_category_id' => $info['primary'],
            ],
            'categories' => $categories,
        ];
    }

    /** @return list<array{name: string, values: list<string>}> */
    private function options(array $options): array
    {
        $clean = [];
        $names = [];
        $combinations = 1;
        foreach ($options as $option) {
            $name = trim($option['name']);
            $values = array_values(array_filter(array_map('trim', $option['values']), fn (string $v) => $v !== ''));
            if ($name === '' && $values === []) {
                continue;
            }
            // 36 caractères : trois valeurs et leurs séparateurs tiennent dans le libellé d'une variante.
            if ($name === '' || mb_strlen($name) > 60 || $values === [] || count($values) > self::MAX_VALUES
                || max(array_map('mb_strlen', $values)) > 36) {
                throw new CatalogRefused(__('Chaque choix demande un nom et 1 à :n valeurs de 36 caractères au plus.', ['n' => self::MAX_VALUES]), 'options');
            }
            if (isset($names[mb_strtolower($name)]) || count(array_unique(array_map('mb_strtolower', $values))) !== count($values)) {
                throw new CatalogRefused('Un nom de choix ou une valeur est saisi deux fois.', 'options');
            }
            $names[mb_strtolower($name)] = true;
            $combinations *= count($values);
            $clean[] = ['name' => $name, 'values' => $values];
        }
        if (count($clean) > self::MAX_OPTIONS || $combinations > self::MAX_VARIANTS) {
            throw new CatalogRefused(__(':c choix au plus, et :v variantes au plus.', ['c' => self::MAX_OPTIONS, 'v' => self::MAX_VARIANTS]), 'options');
        }

        return $clean;
    }

    public function checkPrices(array $row, string $prefix = '', string $field = 'price'): void
    {
        $price = $row['price'];
        $wholesale = $row['wholesale_price'];
        $min = $row['min_wholesale_qty'];

        if ($price < 1 || $price > self::MAX_PRICE) {
            throw new CatalogRefused($prefix.__('le prix de détail est obligatoire, en francs CFA entiers.'), $field);
        }
        if (($wholesale === null) !== ($min === null)) {
            throw new CatalogRefused($prefix.__('indiquez à la fois le prix de gros et la quantité, ou aucun des deux.'), $field);
        }
        if ($wholesale !== null && ($wholesale < 1 || $wholesale > $price || $min < 2 || $min > 1000000)) {
            throw new CatalogRefused($prefix.__('le prix de gros ne dépasse pas le prix de détail, à partir de 2 unités au moins.'), $field);
        }
    }

    public function syncCategories(int $productId, array $categories): void
    {
        DB::table('category_product')->where('product_id', $productId)->delete();
        DB::table('category_product')->insert(array_map(fn (int $c) => ['category_id' => $c, 'product_id' => $productId], $categories));
    }

    public function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 170, '') ?: 'produit';
        $slug = $base;
        for ($i = 2; DB::table('products')->where('slug', $slug)->exists(); $i++) {
            $slug = "$base-$i";
        }

        return $slug;
    }
}
