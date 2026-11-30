<?php

namespace App\Http\Controllers;

use App\Preview\DemoCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** APERÇU des écrans avec un catalogue fictif. Aucune commande n'est possible. */
class PreviewShopController extends Controller
{
    public function home(): View
    {
        $products = collect(DemoCatalog::products());

        return view('shop.home', [
            'selection' => $products->where('featured', true)->values()->all(),
            'products' => $products->all(),
        ]);
    }

    public function category(Request $request, string $slug): View
    {
        $path = DemoCatalog::path($slug);
        abort_if($path === [], 404);
        $node = end($path);

        return $this->listing($request, DemoCatalog::inCategory($node), $node['name'], $path, $node);
    }

    public function search(Request $request): View
    {
        $query = mb_substr($request->string('q')->trim()->toString(), 0, 80);
        $title = $query === '' ? 'Tous les produits' : "Résultats pour « $query »";

        return $this->listing($request, DemoCatalog::search($query), $title, [], null, $query);
    }

    public function product(Request $request, string $slug): View
    {
        $product = DemoCatalog::find($slug);
        abort_if($product === null, 404);

        $variants = collect($product['variants']);
        $selected = $variants->firstWhere('id', $request->integer('v'))
            ?? $variants->first(fn ($v) => $v['stock'] > 0)
            ?? $variants->first();

        $primary = DemoCatalog::path($product['categories'][0]);
        $others = collect(DemoCatalog::products())->where('slug', '!=', $slug);

        return view('shop.product', [
            'product' => $product,
            'selected' => $selected,
            'path' => $primary,
            'sameCategory' => $others->filter(fn ($p) => in_array($product['categories'][0], $p['categories'], true))->values()->all(),
            // « Notre sélection » : pas de « populaires » tant qu'il n'y a pas de ventes.
            'selection' => $others->where('featured', true)->take(5)->values()->all(),
        ]);
    }

    private function listing(Request $request, array $products, string $title, array $path, ?array $node, string $query = ''): View
    {
        $availableOnly = $request->boolean('dispo');
        $sort = in_array($request->query('tri'), ['prix-asc', 'prix-desc'], true) ? $request->query('tri') : '';

        $list = collect($products);
        if ($availableOnly) {
            $list = $list->filter(fn ($p) => collect($p['variants'])->sum('stock') > 0);
        }
        if ($sort !== '') {
            $list = $list->sortBy(fn ($p) => min(array_column($p['variants'], 'price')), descending: $sort === 'prix-desc');
        }

        return view('shop.listing', [
            'products' => $list->values()->all(),
            'title' => $title, 'path' => $path, 'node' => $node,
            'query' => $query, 'availableOnly' => $availableOnly, 'sort' => $sort,
        ]);
    }
}
