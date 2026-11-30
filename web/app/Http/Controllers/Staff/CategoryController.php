<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalog\AdminCatalog;
use App\Domain\Catalog\CatalogRefused;
use App\Domain\Catalog\CategoryImage;
use App\Domain\Catalog\ManageCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

class CategoryController extends StaffController
{
    public function __construct(private AdminCatalog $catalog, private ManageCategory $categories) {}

    public function index(): Response
    {
        return $this->page('equipe.categories', ['tree' => $this->catalog->tree(), 'counts' => $this->catalog->productCounts()]);
    }

    public function edit(int $category): Response
    {
        $tree = $this->catalog->tree();
        abort_if($tree->get($category) === null, 404);

        return $this->page('equipe.categorie', [
            'tree' => $tree,
            'category' => $tree->get($category),
            'productsToMove' => $this->catalog->productsToMove($category),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->categories->create($request->user()->id, $this->string($request->input('name')), $this->parent($request->input('parent_id'))),
            'Catégorie créée.',
            fn () => redirect()->route('staff.categories'),
        );
    }

    public function update(Request $request, int $category): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->categories->update($request->user()->id, $category, $this->string($request->input('name')),
                $this->parent($request->input('parent_id')), $this->integer($request->input('position')) ?? 0),
            'Catégorie enregistrée.',
        );
    }

    public function image(Request $request, int $category, CategoryImage $images): RedirectResponse
    {
        $file = $request->file('image');

        return $this->attempt(
            fn () => $file instanceof UploadedFile
                ? $images->set($request->user()->id, $category, $file)
                : throw new CatalogRefused('Choisissez une image.', 'image'),
            'Image de la catégorie enregistrée.',
        );
    }

    public function removeImage(Request $request, int $category, CategoryImage $images): RedirectResponse
    {
        return $this->attempt(fn () => $images->remove($request->user()->id, $category), 'Image retirée.');
    }

    public function destroy(Request $request, int $category): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Cochez la confirmation : la suppression est définitive.']);

        return $this->attempt(
            fn () => $this->categories->delete($request->user()->id, $category,
                $this->parent($request->input('products_to')), $this->parent($request->input('children_to'))),
            'Catégorie supprimée. Aucun produit n’a été supprimé.',
            fn () => redirect()->route('staff.categories'),
        );
    }

    /** Liste déroulante : vide signifie « aucune ». */
    private function parent(mixed $value): ?int
    {
        return $this->integer($value);
    }
}
