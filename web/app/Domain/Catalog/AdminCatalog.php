<?php

namespace App\Domain\Catalog;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Lectures de l'administration : tout le catalogue, publié ou non. */
final class AdminCatalog
{
    public const PER_PAGE = 30;

    public function tree(): CategoryTree
    {
        return new CategoryTree(DB::table('categories')->get());
    }

    /** @return array<int, int> catégorie => nombre de produits placés directement (hors produits supprimés) */
    public function productCounts(): array
    {
        return DB::table('category_product')->join('products', 'products.id', '=', 'category_product.product_id')
            ->whereNull('products.deleted_at')->groupBy('category_id')
            ->selectRaw('category_id, count(*) as total')->pluck('total', 'category_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Produits placés directement, produits supprimés compris : tous devront être déplacés. */
    public function productsToMove(int $categoryId): int
    {
        return DB::table('category_product')->where('category_id', $categoryId)->count();
    }

    public function products(string $search, string $state): LengthAwarePaginator
    {
        $variants = fn () => DB::table('product_variants')->whereColumn('product_id', 'products.id');

        return DB::table('products')->whereNull('deleted_at')
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', $this->like($search)))
            ->when($state === 'publie', fn (Builder $q) => $q->where('published', true))
            ->when($state === 'brouillon', fn (Builder $q) => $q->where('published', false))
            ->select(['id', 'name', 'slug', 'published', 'primary_category_id'])
            ->selectSub($variants()->selectRaw('count(*)')->where('active', true), 'active_variants')
            ->selectSub($variants()->selectRaw('coalesce(sum(stock), 0)')->where('active', true), 'stock')
            ->selectSub(DB::table('product_images')->select('path')->whereColumn('product_id', 'products.id')->orderBy('position')->orderBy('id')->limit(1), 'photo')
            ->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();
    }

    /** @return array{product: object, categories: list<int>, options: array<string, list<string>>, variants: list<object>, attributes: list<object>}|null */
    public function product(int $id): ?array
    {
        $product = DB::table('products')->where('id', $id)->whereNull('deleted_at')->first();
        if (! $product) {
            return null;
        }
        $options = DB::table('product_options')->join('product_option_values', 'option_id', '=', 'product_options.id')
            ->where('product_id', $id)->orderBy('product_options.position')->orderBy('product_option_values.position')
            ->get(['product_options.name', 'product_option_values.label']);

        return [
            'product' => $product,
            'categories' => DB::table('category_product')->where('product_id', $id)->pluck('category_id')->map(fn ($c) => (int) $c)->all(),
            'options' => $options->groupBy('name')->map(fn ($rows) => $rows->pluck('label')->all())->all(),
            'variants' => DB::table('product_variants')->where('product_id', $id)->orderBy('id')->get()->all(),
            'attributes' => DB::table('product_attributes')->where('product_id', $id)->orderBy('position')->get()->all(),
            'photos' => DB::table('product_images')->where('product_id', $id)->orderBy('position')->orderBy('id')->get()->all(),
        ];
    }

    /** @param bool $lowOnly seulement les variantes au seuil d'alerte ou en dessous */
    public function stock(string $search, bool $lowOnly): LengthAwarePaginator
    {
        return $this->variantRows()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('products.name', 'like', $this->like($search))->orWhere('product_variants.sku', 'like', $this->like($search))))
            ->when($lowOnly, fn (Builder $q) => $q->where('product_variants.active', true)
                ->whereColumn('product_variants.stock', '<=', 'product_variants.low_stock_threshold'))
            ->orderBy('products.name')->orderBy('product_variants.id')
            ->paginate(self::PER_PAGE)->withQueryString();
    }

    public function variant(int $id): ?object
    {
        return $this->variantRows()->where('product_variants.id', $id)->first();
    }

    /** Les derniers mouvements, du plus récent au plus ancien. @return list<object> */
    public function movements(int $variantId, int $limit = 50): array
    {
        return DB::table('stock_movements')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.user_id')
            ->leftJoin('orders', 'orders.id', '=', 'stock_movements.order_id')
            ->where('variant_id', $variantId)->orderByDesc('stock_movements.id')->limit($limit)
            ->get(['stock_movements.delta', 'stock_movements.reason', 'stock_movements.created_at', 'users.name as author', 'users.role as author_role', 'orders.number as order_number'])
            ->all();
    }

    private function variantRows(): Builder
    {
        return DB::table('product_variants')->join('products', 'products.id', '=', 'product_variants.product_id')
            ->whereNull('products.deleted_at')
            ->select(['product_variants.id', 'product_variants.label', 'product_variants.sku', 'product_variants.stock',
                'product_variants.low_stock_threshold', 'product_variants.active', 'products.id as product_id', 'products.name as product_name']);
    }

    private function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }
}
