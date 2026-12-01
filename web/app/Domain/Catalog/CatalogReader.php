<?php

namespace App\Domain\Catalog;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Lecture du catalogue pour la boutique. Ne renvoie que ce qu'un client a le
 * droit de voir : produits publiés, non supprimés, avec une variante active.
 */
final class CatalogReader
{
    public const PER_PAGE = 24;

    /** Couleurs des images neutres, tant que les photos ne sont pas gérées. */
    private const TINTS = ['#7a2416', '#9a3412', '#a16207', '#b08968', '#0f766e', '#9d174d', '#1e3a5f', '#475569', '#4338ca'];

    /**
     * Arbre des catégories visibles : une branche sans produit visible est masquée.
     *
     * @return list<array{id: int, slug: string, name: string, children: array<mixed>}>
     */
    public function categoryTree(): array
    {
        $all = DB::table('categories')->orderBy('position')->orderBy('name')->get(['id', 'parent_id', 'slug', 'name', 'image_path'])->keyBy('id');
        $used = DB::table('category_product')
            ->whereIn('product_id', $this->visibleProducts()->select('products.id'))
            ->distinct()->pluck('category_id');

        // Une catégorie est visible si elle, ou une de ses descendantes, a un produit.
        $visible = [];
        foreach ($used as $id) {
            for ($depth = 0; $id !== null && isset($all[$id]) && $depth < 10; $depth++) {
                $visible[$id] = true;
                $id = $all[$id]->parent_id;
            }
        }
        $children = $all->only(array_keys($visible))->groupBy(fn ($c) => $c->parent_id ?? 0);
        $build = function (int $parent) use (&$build, $children): array {
            return $children->get($parent, collect())->map(fn ($c) => [
                'id' => (int) $c->id, 'slug' => $c->slug, 'name' => $c->name, 'children' => $build((int) $c->id),
                'image' => $c->image_path === null ? null : ProductPhotos::urls($c->image_path),
            ])->values()->all();
        };

        return $build(0);
    }

    /** Chemin depuis la racine jusqu'à la catégorie ; vide si inconnue ou masquée. */
    public function path(string $slug, array $tree, array $trail = []): array
    {
        foreach ($tree as $node) {
            $here = [...$trail, $node];
            if ($node['slug'] === $slug) {
                return $here;
            }
            if ($found = $this->path($slug, $node['children'], $here)) {
                return $found;
            }
        }

        return [];
    }

    /** La catégorie et toutes ses sous-catégories. @return list<int> */
    public function branchIds(array $node): array
    {
        return [$node['id'], ...array_merge([], ...array_map($this->branchIds(...), $node['children']))];
    }

    /**
     * Recherche et filtres faits par MySQL. Son classement de caractères ignore
     * les majuscules et les accents.
     *
     * @param  list<int>|null  $categoryIds
     * @param  string  $sort  « prix-asc », « prix-desc » ou vide
     */
    public function paginate(?array $categoryIds = null, string $search = '', bool $availableOnly = false, string $sort = ''): LengthAwarePaginator
    {
        $query = $this->visibleProducts();

        if ($categoryIds !== null) {
            // « exists » : un produit rangé deux fois dans la branche n'apparaît qu'une fois.
            $query->whereExists(fn (Builder $q) => $q->from('category_product')
                ->whereColumn('category_product.product_id', 'products.id')->whereIn('category_id', $categoryIds));
        }
        if ($search !== '') {
            // Les caractères spéciaux de LIKE sont cherchés tels quels.
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('keywords', 'like', $like));
        }
        if ($availableOnly) {
            $query->whereExists(fn (Builder $q) => $this->activeVariants($q)->where('stock', '>', 0));
        }
        if ($sort === 'prix-asc' || $sort === 'prix-desc') {
            $query->orderBy(
                DB::table('product_variants')->selectRaw('min(price)')->whereColumn('product_id', 'products.id')->where('active', true),
                $sort === 'prix-asc' ? 'asc' : 'desc',
            );
        }

        $page = $query->orderBy('products.id')->paginate(self::PER_PAGE, ['products.*']);

        return $page->setCollection(collect($this->present($page->items())));
    }

    /** @return list<array<string, mixed>> */
    public function latest(int $limit): array
    {
        return $this->present($this->visibleProducts()->orderBy('id')->limit($limit)->get()->all());
    }

    /** @return list<array<string, mixed>> */
    public function featured(int $limit, ?int $except = null): array
    {
        return $this->present($this->visibleProducts()->where('featured', true)
            ->when($except, fn (Builder $q) => $q->where('products.id', '!=', $except))
            ->orderBy('id')->limit($limit)->get()->all());
    }

    /** @return list<array<string, mixed>> */
    public function inCategory(int $categoryId, int $except, int $limit = 12): array
    {
        return $this->present($this->visibleProducts()
            ->where('products.id', '!=', $except)
            ->whereExists(fn (Builder $q) => $q->from('category_product')
                ->whereColumn('category_product.product_id', 'products.id')->where('category_id', $categoryId))
            ->orderBy('id')->limit($limit)->get()->all());
    }

    /** @return array<string, mixed>|null */
    public function find(string $slug): ?array
    {
        $product = $this->visibleProducts()->where('slug', $slug)->first();

        return $product ? $this->present([$product])[0] : null;
    }

    public function isVisible(int $productId): bool
    {
        return $this->visibleProducts()->where('products.id', $productId)->exists();
    }

    /**
     * Les produits visibles parmi ceux demandés, sans ordre garanti.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    public function byIds(array $ids): array
    {
        return $ids === [] ? [] : $this->present($this->visibleProducts()->whereIn('products.id', $ids)->get()->all());
    }

    /**
     * Articles disponibles proches de ceux donnés : d'abord ceux qui partagent le
     * plus de catégories, puis ceux de la même grande catégorie.
     *
     * @param  list<int>  $productIds  les articles de départ, jamais reproposés
     * @return list<array<string, mixed>>
     */
    public function related(array $productIds, int $limit = 8): array
    {
        if ($productIds === []) {
            return [];
        }
        $direct = DB::table('category_product')->whereIn('product_id', $productIds)
            ->distinct()->pluck('category_id')->map(fn ($id) => (int) $id)->all();
        $parents = DB::table('categories')->pluck('parent_id', 'id');
        $root = function (int $id) use ($parents): int {
            for ($depth = 0; ($parents[$id] ?? null) !== null && $depth < 10; $depth++) {
                $id = (int) $parents[$id];
            }

            return $id;
        };
        $roots = array_flip(array_map($root, $direct));
        $branch = $parents->keys()->map(fn ($id) => (int) $id)->filter(fn (int $id) => isset($roots[$root($id)]))->values()->all();

        return $this->present($this->visibleProducts()
            ->whereNotIn('products.id', $productIds)
            ->whereExists(fn (Builder $q) => $q->from('category_product')
                ->whereColumn('category_product.product_id', 'products.id')->whereIn('category_id', $branch))
            ->whereExists(fn (Builder $q) => $this->activeVariants($q)->where('stock', '>', 0))
            ->orderByDesc(DB::table('category_product')->selectRaw('count(*)')
                ->whereColumn('product_id', 'products.id')->whereIn('category_id', $direct))
            ->orderBy('products.id')->limit($limit)->get(['products.*'])->all());
    }

    private function visibleProducts(): Builder
    {
        return DB::table('products')->where('published', true)->whereNull('deleted_at')
            ->whereExists(fn (Builder $q) => $this->activeVariants($q));
    }

    private function activeVariants(Builder $query): Builder
    {
        return $query->from('product_variants')->whereColumn('product_variants.product_id', 'products.id')->where('active', true);
    }

    /**
     * Complète les produits en un nombre FIXE de requêtes, quel que soit leur nombre.
     *
     * @param  list<object>  $products
     * @return list<array<string, mixed>>
     */
    private function present(array $products): array
    {
        if ($products === []) {
            return [];
        }
        $ids = array_column($products, 'id');

        $variants = DB::table('product_variants')->whereIn('product_id', $ids)->where('active', true)->orderBy('id')->get();
        $values = DB::table('variant_option_values')
            ->join('product_option_values', 'product_option_values.id', '=', 'variant_option_values.option_value_id')
            ->join('product_options', 'product_options.id', '=', 'product_option_values.option_id')
            ->whereIn('variant_id', $variants->pluck('id'))
            ->orderBy('product_options.position')->orderBy('product_options.id')
            ->orderBy('product_option_values.position')->orderBy('product_option_values.id')
            ->get([
                'variant_id', 'product_options.product_id', 'product_options.name as option_name', 'product_option_values.label',
                'product_options.position as option_position', 'product_option_values.position as value_position',
            ]);
        $attributes = DB::table('product_attributes')->whereIn('product_id', $ids)->orderBy('position')->get()->groupBy('product_id');
        $images = DB::table('product_images')->whereIn('product_id', $ids)->orderBy('position')->orderBy('id')->get(['product_id', 'path'])->groupBy('product_id');

        $valuesByVariant = $values->groupBy('variant_id');
        $variantsByProduct = $variants->groupBy('product_id');
        $valuesByProduct = $values->groupBy('product_id');

        return array_map(function (object $p) use ($variantsByProduct, $valuesByVariant, $valuesByProduct, $attributes, $images) {
            $options = [];
            // Seules les valeurs portées par une variante active sont proposées.
            foreach ($valuesByProduct->get($p->id, collect()) as $value) {
                $options[$value->option_name][$value->label] = true;
            }

            return [
                'id' => (int) $p->id,
                'slug' => $p->slug,
                'name' => $p->name,
                'description' => (string) $p->description,
                'primary_category_id' => (int) $p->primary_category_id,
                'video' => ($p->video_path ?? null) === null ? null : ['path' => $p->video_path, 'size' => (int) $p->video_size, 'poster' => Storage::disk((string) config('shop.photos.disk'))->url($p->video_poster_path)],
                'tint' => self::TINTS[$p->id % count(self::TINTS)],
                // La première est la photo principale ; sans photo, une image neutre est dessinée.
                'images' => $images->get($p->id, collect())->map(fn ($i) => ProductPhotos::urls($i->path))->values()->all(),
                'keywords' => array_values(array_filter(array_map('trim', explode(',', (string) $p->keywords)))),
                'options' => array_map('array_keys', $options),
                'attributes' => $attributes->get($p->id, collect())->pluck('value', 'name')->all(),
                'highlights' => $attributes->get($p->id, collect())->where('highlighted', 1)->take(6)->pluck('value', 'name')->all(),
                'variants' => $variantsByProduct->get($p->id, collect())->map(fn ($v) => [
                    'id' => (int) $v->id,
                    'label' => $v->label,
                    'values' => $valuesByVariant->get($v->id, collect())->pluck('label')->all(),
                    'price' => (int) $v->price,
                    'wholesale' => $v->wholesale_price === null ? null : (int) $v->wholesale_price,
                    'min' => $v->min_wholesale_qty === null ? null : (int) $v->min_wholesale_qty,
                    'stock' => (int) $v->stock,
                ])->values()->all(),
            ];
        }, $products);
    }
}
