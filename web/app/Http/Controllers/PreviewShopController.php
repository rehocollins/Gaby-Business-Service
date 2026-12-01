<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\CatalogReader;
use App\Domain\Content\Banners;
use App\Domain\Reviews\Reviews;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Boutique en APERÇU : le catalogue vient de la base, aucune commande n'est possible. */
class PreviewShopController extends Controller
{
    public function __construct(private CatalogReader $catalog) {}

    public function home(): View
    {
        return view('shop.home', [
            'banners' => app(Banners::class)->visible(),
            'categories' => $this->catalog->categoryTree(),
            'selection' => $this->catalog->featured(8),
            'products' => $this->catalog->latest(20),
        ]);
    }

    public function category(Request $request, string $slug): View
    {
        $path = $this->catalog->path($slug, $this->catalog->categoryTree());
        abort_if($path === [], 404);
        $node = end($path);

        return $this->listing($request, $node['name'], $path, $node);
    }

    public function search(Request $request): View
    {
        $query = $this->text($request, 'q');
        $title = $query === '' ? __('Tous les produits') : __('Résultats pour « :q »', ['q' => $query]);

        return $this->listing($request, $title, [], null, $query);
    }

    public function product(Request $request, string $slug): View
    {
        $product = $this->catalog->find($slug);
        abort_if($product === null, 404);

        $variants = collect($product['variants']);
        $selected = $variants->firstWhere('id', $request->integer('v'))
            ?? $variants->first(fn ($v) => $v['stock'] > 0)
            ?? $variants->first();

        return view('shop.product', [
            'product' => $product,
            'reviews' => app(Reviews::class)->published($product['id']),
            'selected' => $selected,
            'path' => $this->pathToId($product['primary_category_id'], $this->catalog->categoryTree()),
            'sameCategory' => $this->catalog->inCategory($product['primary_category_id'], $product['id']),
            // « Notre sélection » : pas de « populaires » tant qu'il n'y a pas de ventes.
            'selection' => $this->catalog->featured(5, $product['id']),
        ]);
    }

    /** La vidéo d'un produit en vente. Servie par la boutique : le lecteur peut ainsi avancer et reculer. */
    public function video(string $slug): BinaryFileResponse
    {
        $product = $this->catalog->find($slug);
        $disk = Storage::disk((string) config('shop.photos.disk'));
        abort_if($product === null || $product['video'] === null || ! $disk->exists($product['video']['path']), 404);

        return response()->file($disk->path($product['video']['path']), ['Content-Type' => 'video/mp4', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Jusqu'à 4 produits publiés, côte à côte. Un produit retiré de la vente disparaît sans rien révéler. */
    public function compare(Request $request): View
    {
        $slugs = array_slice(array_unique(array_filter(explode(',', $this->text($request, 'produits', 800)))), 0, 4);
        $products = array_values(array_filter(array_map($this->catalog->find(...), $slugs)));
        $notes = [];
        foreach ($products as $product) {
            $reviews = app(Reviews::class)->published($product['id']);
            if ($reviews['count'] > 0) {
                $notes[$product['id']] = __(':note sur 5 (:n avis)', ['note' => number_format($reviews['average'], 1, ',', ''), 'n' => $reviews['count']]);
            }
        }

        return view('shop.comparer', ['produits' => $products, 'notes' => $notes]);
    }

    private function listing(Request $request, string $title, array $path, ?array $node, string $query = ''): View
    {
        $availableOnly = $request->boolean('dispo');
        $sort = in_array($request->query('tri'), ['prix-asc', 'prix-desc'], true) ? $request->query('tri') : '';

        $products = $this->catalog->paginate($node ? $this->catalog->branchIds($node) : null, $query, $availableOnly, $sort)
            ->withPath($request->url())
            ->appends(array_filter(['q' => $query, 'dispo' => $availableOnly ? '1' : '', 'tri' => $sort]));

        return view('shop.listing', compact('products', 'title', 'path', 'node', 'query', 'availableOnly', 'sort'));
    }

    /** Texte simple de l'adresse ; un tableau envoyé à la place est ignoré. */
    private function text(Request $request, string $name, int $max = 80): string
    {
        $value = $request->query($name);

        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    private function pathToId(int $id, array $tree, array $trail = []): array
    {
        foreach ($tree as $node) {
            $here = [...$trail, $node];
            if ($node['id'] === $id) {
                return $here;
            }
            if ($found = $this->pathToId($id, $node['children'], $here)) {
                return $found;
            }
        }

        return [];
    }
}
