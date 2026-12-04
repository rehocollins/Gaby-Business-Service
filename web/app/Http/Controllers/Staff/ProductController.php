<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalog\AdminCatalog;
use App\Domain\Catalog\ManageProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProductController extends StaffController
{
    public function __construct(private AdminCatalog $catalog, private ManageProduct $products) {}

    public function index(Request $request): Response
    {
        $state = in_array($request->query('etat'), ['publie', 'brouillon'], true) ? $request->query('etat') : '';
        $search = $this->search($request);

        return $this->page('equipe.produits', [
            'products' => $this->catalog->products($search, $state), 'tree' => $this->catalog->tree(),
            'search' => $search, 'state' => $state,
        ]);
    }

    public function create(): Response
    {
        return $this->page('equipe.produit-nouveau', ['tree' => $this->catalog->tree()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $options = [];
        foreach (array_slice((array) $request->input('options'), 0, ManageProduct::MAX_OPTIONS) as $option) {
            $options[] = [
                'name' => $this->string($option['name'] ?? ''),
                'values' => explode(',', $this->string($option['values'] ?? '')),   // « Noir, Beige »
            ];
        }

        return $this->attempt(
            fn () => $this->products->create($request->user()->id, $this->info($request), $options, $this->prices($request->all())),
            'Produit créé, non publié, avec un stock à 0. Vérifiez ses prix, ajoutez le stock, puis publiez-le.',
            fn (int $id) => redirect()->route('staff.product', $id),
        );
    }

    public function edit(int $product): Response
    {
        $data = $this->catalog->product($product);
        abort_if($data === null, 404);

        return $this->page('equipe.produit', $data + ['tree' => $this->catalog->tree()]);
    }

    public function update(Request $request, int $product): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->products->updateInfo($request->user()->id, $product, $this->info($request)),
            'Fiche enregistrée.',
        );
    }

    public function variants(Request $request, int $product): RedirectResponse
    {
        $rows = [];
        foreach (array_slice((array) $request->input('variants'), 0, ManageProduct::MAX_VARIANTS, true) as $id => $row) {
            $row = (array) $row;
            $rows[(int) $id] = $this->prices($row) + [
                'low_stock_threshold' => $this->integer($row['low_stock_threshold'] ?? null) ?? 0,
                'sku' => $this->string($row['sku'] ?? ''),
                'active' => ! empty($row['active']),
            ];
        }

        return $this->attempt(
            fn () => $this->products->updateVariants($request->user()->id, $product, $rows),
            'Prix et variantes enregistrés.',
        );
    }

    public function attributes(Request $request, int $product): RedirectResponse
    {
        $attributes = [];
        foreach (array_slice((array) $request->input('attributes'), 0, ManageProduct::MAX_ATTRIBUTES + 5) as $row) {
            $row = (array) $row;
            $attributes[] = [
                'name' => $this->string($row['name'] ?? ''),
                'value' => $this->string($row['value'] ?? ''),
                'highlighted' => ! empty($row['highlighted']),
            ];
        }

        return $this->attempt(
            fn () => $this->products->updateAttributes($request->user()->id, $product, $attributes),
            'Caractéristiques enregistrées.',
        );
    }

    public function duplicate(Request $request, int $product): RedirectResponse
    {
        return $this->attempt(
            fn () => app(ManageProduct::class)->duplicate($request->user()->id, $product),
            'Copie créée, non publiée. Ajustez son nom et ses informations.',
            fn (int $id) => redirect()->route('staff.product', $id),
        );
    }

    public function destroy(Request $request, int $product): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Cochez la confirmation pour supprimer le produit.']);

        return $this->attempt(
            fn () => $this->products->delete($request->user()->id, $product),
            'Produit supprimé : il n’apparaît plus nulle part. Les commandes passées le gardent.',
            fn () => redirect()->route('staff.products'),
        );
    }

    public function publish(Request $request, int $product): RedirectResponse
    {
        $published = $request->boolean('published');

        return $this->attempt(
            fn () => $this->products->setPublished($request->user()->id, $product, $published),
            $published ? 'Produit publié : il est visible dans la boutique.' : 'Produit dépublié : il n’est plus visible dans la boutique.',
        );
    }

    private function info(Request $request): array
    {
        $categories = array_values(array_filter(array_map(fn ($c) => $this->integer($c), (array) $request->input('categories'))));

        return [
            'name' => $this->string($request->input('name')),
            'description' => $this->string($request->input('description')),
            'keywords' => $this->string($request->input('keywords')),
            'featured' => $request->boolean('featured'),
            'categories' => $categories,
            'primary' => $this->integer($request->input('primary')) ?? ($categories[0] ?? 0),
        ];
    }

    /** @return array{price: int, wholesale_price: int|null, min_wholesale_qty: int|null} */
    private function prices(array $row): array
    {
        return [
            'price' => $this->integer($row['price'] ?? null) ?? 0,
            'wholesale_price' => $this->integer($row['wholesale_price'] ?? null),
            'min_wholesale_qty' => $this->integer($row['min_wholesale_qty'] ?? null),
        ];
    }
}
