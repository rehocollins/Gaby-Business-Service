<?php

namespace App\Domain\Catalog;

use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Règles de docs/categories.md. Les modifications de l'arbre sont traitées une à
 * la fois : toutes les catégories sont verrouillées avant toute décision.
 */
final class ManageCategory
{
    private const NAME_TAKEN = 'Ce nom est déjà utilisé au même endroit.';

    private const TOO_DEEP = 'Trois niveaux au maximum.';

    public function create(int $actorId, string $name, ?int $parentId): int
    {
        return $this->transaction($actorId, function (CategoryTree $tree) use ($actorId, $name, $parentId) {
            $name = $this->name($name);
            $this->checkParent($tree, $parentId, 1);
            $this->checkNameFree($tree, $name, $parentId);

            $position = 1 + (int) DB::table('categories')->where('parent_id', $parentId)->max('position');
            $id = DB::table('categories')->insertGetId([
                'name' => $name, 'parent_id' => $parentId, 'slug' => $this->slug($name), 'position' => $position,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            AuditLog::record($actorId, 'category_created', 'category', $id, null, ['name' => $name, 'parent_id' => $parentId]);

            return $id;
        });
    }

    /** Renommer garde l'adresse de la page ; les sous-catégories suivent un déplacement. */
    public function update(int $actorId, int $id, string $name, ?int $parentId, int $position): void
    {
        $this->transaction($actorId, function (CategoryTree $tree) use ($actorId, $id, $name, $parentId, $position) {
            $category = $this->existing($tree, $id);
            $name = $this->name($name);
            if ($parentId !== null && in_array($parentId, $tree->branch($id), true)) {
                throw new CatalogRefused('Une catégorie ne peut pas être placée dans sa propre branche.', 'parent_id');
            }
            $this->checkParent($tree, $parentId, $tree->height($id));
            $this->checkNameFree($tree, $name, $parentId, except: $id);

            $after = ['name' => $name, 'parent_id' => $parentId, 'position' => max(0, min($position, 100000))];
            DB::table('categories')->where('id', $id)->update($after + ['updated_at' => now()]);
            AuditLog::record($actorId, 'category_updated', 'category', $id, [
                'name' => $category->name, 'parent_id' => $category->parent_id, 'position' => (int) $category->position,
            ], $after);
        });
    }

    /**
     * Supprime une catégorie après avoir déplacé son contenu. Aucun produit ni
     * aucune sous-catégorie n'est supprimé.
     *
     * @param  int|null  $productsTo  catégorie qui reçoit les produits (obligatoire s'il y en a)
     * @param  int|null  $childrenTo  nouvelle parente des sous-catégories ; vide : niveau 1
     */
    public function delete(int $actorId, int $id, ?int $productsTo, ?int $childrenTo): void
    {
        $image = $this->transaction($actorId, function (CategoryTree $tree) use ($actorId, $id, $productsTo, $childrenTo) {
            $category = $this->existing($tree, $id);
            $branch = $tree->branch($id);
            $children = $tree->childrenOf($id);
            // Produits masqués compris.
            $products = DB::table('category_product')->where('category_id', $id)->orderBy('product_id')
                ->pluck('product_id')->map(fn ($p) => (int) $p)->all();

            if ($children !== []) {
                if ($childrenTo !== null && in_array($childrenTo, $branch, true)) {
                    throw new CatalogRefused('Destination impossible pour les sous-catégories.', 'children_to');
                }
                foreach ($children as $child) {
                    $this->checkParent($tree, $childrenTo, $tree->height($child), 'children_to');
                }
                // La catégorie supprimée ne compte plus parmi les voisines.
                foreach ($children as $child) {
                    $this->checkNameFree($tree, $tree->get($child)->name, $childrenTo, except: $id, field: 'children_to');
                }
            }
            if ($products !== []) {
                if ($productsTo === null || $tree->get($productsTo) === null || in_array($productsTo, $branch, true)) {
                    throw new CatalogRefused('Choisissez une autre catégorie pour recevoir les produits.', 'products_to');
                }
                DB::table('category_product')->insertOrIgnore(
                    array_map(fn (int $p) => ['category_id' => $productsTo, 'product_id' => $p], $products),
                );
                DB::table('products')->where('primary_category_id', $id)->update(['primary_category_id' => $productsTo, 'updated_at' => now()]);
                DB::table('category_product')->where('category_id', $id)->delete();
            }

            // D'abord sortir les sous-catégories : leur nom doit se comparer à leurs NOUVELLES voisines.
            try {
                if ($children !== []) {
                    // Le nom de la catégorie supprimée se libère avant que ses enfants prennent sa place.
                    DB::table('categories')->where('id', $id)->update(['name' => 'supprimee-'.Str::uuid()]);
                    DB::table('categories')->whereIn('id', $children)->update(['parent_id' => $childrenTo, 'updated_at' => now()]);
                }
                DB::table('categories')->where('id', $id)->delete();
            } catch (UniqueConstraintViolationException) {
                throw new CatalogRefused(self::NAME_TAKEN, 'children_to');
            }

            AuditLog::record($actorId, 'category_deleted', 'category', $id,
                ['name' => $category->name, 'parent_id' => $category->parent_id],
                ['products_moved_to' => $products === [] ? null : $productsTo, 'products' => $products,
                    'children_moved_to' => $children === [] ? null : $childrenTo, 'children' => $children]);

            return $category->image_path;
        });
        // Les fichiers ne sont effacés qu'une fois la suppression validée.
        app(CategoryImage::class)->delete($image);
    }

    private function transaction(int $actorId, callable $action): mixed
    {
        return DB::transaction(function () use ($actorId, $action) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            // Verrou de tout l'arbre : deux actions simultanées ne créent ni boucle ni quatrième niveau.
            $rows = DB::table('categories')->orderBy('id')->lockForUpdate()->get();

            return $action(new CategoryTree($rows));
        }, 3);
    }

    private function existing(CategoryTree $tree, int $id): object
    {
        return $tree->get($id) ?? throw new CatalogRefused('Cette catégorie n’existe plus.');
    }

    private function name(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new CatalogRefused('Le nom est obligatoire (120 caractères au maximum).', 'name');
        }

        return $name;
    }

    private function checkParent(CategoryTree $tree, ?int $parentId, int $height, string $field = 'parent_id'): void
    {
        if ($parentId !== null && $tree->get($parentId) === null) {
            throw new CatalogRefused('La catégorie parente n’existe plus.', $field);
        }
        if (! $tree->fits($height, $parentId)) {
            throw new CatalogRefused(self::TOO_DEEP, $field);
        }
    }

    /** Comparaison sans tenir compte des majuscules ; l'index unique de MySQL reste le dernier rempart. */
    private function checkNameFree(CategoryTree $tree, string $name, ?int $parentId, ?int $except = null, string $field = 'name'): void
    {
        foreach ($tree->childrenOf($parentId) as $sibling) {
            if ($sibling !== $except && mb_strtolower($tree->get($sibling)->name) === mb_strtolower($name)) {
                throw new CatalogRefused(self::NAME_TAKEN, $field);
            }
        }
    }

    private function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 140, '') ?: 'categorie';
        $slug = $base;
        for ($i = 2; DB::table('categories')->where('slug', $slug)->exists(); $i++) {
            $slug = "$base-$i";
        }

        return $slug;
    }
}
