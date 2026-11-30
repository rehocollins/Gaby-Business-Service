<?php

namespace Tests\Feature;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Catalog\ManageCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\ActsAsStaff;
use Tests\TestCase;

/** Règles de docs/categories.md. */
class CategoryAdminTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private int $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->staffUser('owner')->id;
    }

    public function test_three_levels_at_most_including_by_a_move(): void
    {
        $a = $this->make('Niveau 1');
        $b = $this->make('Niveau 2', $a);
        $c = $this->make('Niveau 3', $b);
        $this->assertRefused(fn () => $this->make('Niveau 4', $c));

        $other = $this->make('Autre');
        $child = $this->make('Enfant', $other);
        // « Autre » occupe deux niveaux : elle ne tient pas sous un niveau 2.
        $this->assertRefused(fn () => $this->move($other, 'Autre', $b));
        $this->move($other, 'Autre', $a);
        $this->assertSame($a, $this->parentOf($other));
        $this->assertSame($other, $this->parentOf($child));
    }

    public function test_a_category_cannot_go_into_its_own_branch(): void
    {
        $a = $this->make('A');
        $b = $this->make('B', $a);

        $this->assertRefused(fn () => $this->move($a, 'A', $a));
        $this->assertRefused(fn () => $this->move($a, 'A', $b));
        $this->assertNull($this->parentOf($a));
    }

    public function test_names_are_unique_among_neighbours_only_even_with_other_capitals(): void
    {
        $a = $this->make('Femmes');
        $b = $this->make('Hommes');

        $this->assertRefused(fn () => $this->make('femmes'));
        $this->make('Femmes', $b);
        $this->assertRefused(fn () => $this->make('FEMMES', $b));
        $this->assertRefused(fn () => $this->move($a, 'Femmes', $b));
        $this->assertRefused(fn () => $this->make('   '));
    }

    public function test_renaming_keeps_the_page_address(): void
    {
        $id = $this->make('Soins de peau');
        $this->move($id, 'Beauté', null);

        $this->assertDatabaseHas('categories', ['id' => $id, 'name' => 'Beauté', 'slug' => 'soins-de-peau']);
        // Une nouvelle catégorie du même nom reçoit une autre adresse.
        $this->assertSame('soins-de-peau-2', DB::table('categories')->where('id', $this->make('Soins de peau'))->value('slug'));
    }

    public function test_an_empty_category_is_deleted(): void
    {
        $a = $this->make('A');
        $b = $this->make('B', $a);
        $c = $this->make('C', $b);

        foreach ([$c, $b, $a] as $id) {
            app(ManageCategory::class)->delete($this->owner, $id, null, null);
        }

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_deleting_moves_everything_and_loses_nothing(): void
    {
        $parent = $this->make('Maison');
        $doomed = $this->make('Cuisine', $parent);
        $child = $this->make('Casseroles', $doomed);
        $other = $this->make('Cadeaux');
        $main = $this->product($doomed, [$doomed]);                  // principale supprimée
        $second = $this->product($other, [$other, $doomed]);         // secondaire supprimée
        $already = $this->product($doomed, [$doomed, $parent]);      // déjà à destination
        $hidden = $this->product($doomed, [$doomed], ['deleted_at' => now()]);

        app(ManageCategory::class)->delete($this->owner, $doomed, $parent, $parent);

        $this->assertDatabaseMissing('categories', ['id' => $doomed]);
        $this->assertSame($parent, $this->parentOf($child));
        $this->assertSame([$parent], $this->categoriesOf($main));
        $this->assertSame([$parent, $other], $this->categoriesOf($second));
        $this->assertSame([$parent], $this->categoriesOf($already));
        $this->assertSame([$parent], $this->categoriesOf($hidden));
        $this->assertDatabaseHas('products', ['id' => $main, 'primary_category_id' => $parent, 'published' => true]);
        $this->assertDatabaseHas('products', ['id' => $second, 'primary_category_id' => $other]);
        $this->assertDatabaseCount('products', 4);
        $this->assertDatabaseHas('audit_logs', ['action' => 'category_deleted', 'subject_id' => $doomed, 'user_id' => $this->owner]);
    }

    public function test_a_child_may_take_the_place_and_name_of_its_deleted_parent(): void
    {
        $a = $this->make('Savons');
        $child = $this->make('Savons', $a);

        app(ManageCategory::class)->delete($this->owner, $a, null, null);

        $this->assertDatabaseHas('categories', ['id' => $child, 'name' => 'Savons', 'parent_id' => null]);
    }

    public function test_impossible_destinations_and_name_clashes_change_nothing(): void
    {
        $doomed = $this->make('A');
        $child = $this->make('Commun', $doomed);
        $other = $this->make('B');
        $this->make('Commun', $other);
        $product = $this->product($doomed, [$doomed]);

        $delete = fn (?int $productsTo, ?int $childrenTo) => fn () => app(ManageCategory::class)->delete($this->owner, $doomed, $productsTo, $childrenTo);
        $this->assertRefused($delete(null, null));          // des produits, mais pas de destination
        $this->assertRefused($delete($child, null));        // destination dans la branche
        $this->assertRefused($delete($doomed, null));
        $this->assertRefused($delete(999999, null));
        $this->assertRefused($delete($other, $child));
        $this->assertRefused($delete($other, $other));      // nom déjà pris à destination

        $this->assertDatabaseHas('categories', ['id' => $doomed, 'name' => 'A']);
        $this->assertSame($doomed, $this->parentOf($child));
        $this->assertSame([$doomed], $this->categoriesOf($product));
    }

    public function test_a_failure_in_the_middle_of_a_deletion_changes_nothing(): void
    {
        $doomed = $this->make('A');
        $child = $this->make('Enfant', $doomed);
        $other = $this->make('B');
        $product = $this->product($doomed, [$doomed]);
        // Panne provoquée au tout dernier moment, après les déplacements.
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'delete from `categories`')) {
                throw new RuntimeException('panne');
            }
        });

        try {
            app(ManageCategory::class)->delete($this->owner, $doomed, $other, null);
            $this->fail('La panne aurait dû remonter.');
        } catch (RuntimeException $e) {
            $this->assertSame('panne', $e->getMessage());
        }

        $this->assertDatabaseHas('categories', ['id' => $doomed, 'name' => 'A']);
        $this->assertSame($doomed, $this->parentOf($child));
        $this->assertSame([$doomed], $this->categoriesOf($product));
        $this->assertDatabaseHas('products', ['id' => $product, 'primary_category_id' => $doomed]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'category_deleted']);
    }

    public function test_only_owner_and_manager_can_change_categories_even_by_direct_call(): void
    {
        foreach (['preparer', 'courier', 'customer'] as $role) {
            $actor = $this->staffUser($role)->id;
            $this->assertRefused(fn () => app(ManageCategory::class)->create($actor, "Essai $role", null), forbidden: true);
        }
        $disabled = $this->staffUser('manager');
        $disabled->forceFill(['disabled_at' => now()])->save();
        $this->assertRefused(fn () => app(ManageCategory::class)->create($disabled->id, 'Essai', null), forbidden: true);

        app(ManageCategory::class)->create($this->staffUser('manager')->id, 'Permise', null);
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_the_screens_create_edit_and_delete_with_a_confirmation(): void
    {
        $this->signInAs($this->staffUser('manager'));

        $this->post('/equipe/categories', ['name' => 'Épices', 'parent_id' => ''])->assertRedirect(route('staff.categories'));
        $id = (int) DB::table('categories')->value('id');
        $this->get('/equipe/categories')->assertOk()->assertSee('Épices')->assertSee('0 produit(s)');
        $this->get("/equipe/categories/$id")->assertOk()->assertSee('Je confirme');
        $this->put("/equipe/categories/$id", ['name' => 'Épices fines', 'parent_id' => '', 'position' => '3'])->assertSessionHas('succes');
        $this->post('/equipe/categories', ['name' => 'épices FINES'])->assertSessionHasErrors('name');
        $this->delete("/equipe/categories/$id")->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('categories', 1);
        $this->delete("/equipe/categories/$id", ['confirm' => '1'])->assertRedirect(route('staff.categories'));
        $this->assertDatabaseCount('categories', 0);
        $this->get("/equipe/categories/$id")->assertNotFound();
    }

    private function make(string $name, ?int $parent = null): int
    {
        return app(ManageCategory::class)->create($this->owner, $name, $parent);
    }

    private function move(int $id, string $name, ?int $parent): void
    {
        app(ManageCategory::class)->update($this->owner, $id, $name, $parent, 1);
    }

    private function parentOf(int $id): ?int
    {
        $parent = DB::table('categories')->where('id', $id)->value('parent_id');

        return $parent === null ? null : (int) $parent;
    }

    private function product(int $primary, array $categories, array $extra = []): int
    {
        static $n = 0;
        $id = DB::table('products')->insertGetId($extra + ['primary_category_id' => $primary, 'name' => 'P', 'slug' => 'p-'.++$n, 'published' => true]);
        foreach ($categories as $category) {
            DB::table('category_product')->insert(['category_id' => $category, 'product_id' => $id]);
        }

        return $id;
    }

    /** @return list<int> */
    private function categoriesOf(int $product): array
    {
        return DB::table('category_product')->where('product_id', $product)->orderBy('category_id')->pluck('category_id')->map(fn ($c) => (int) $c)->all();
    }

    private function assertRefused(callable $action, bool $forbidden = false): void
    {
        try {
            $action();
            $this->fail('L’action aurait dû être refusée.');
        } catch (CatalogRefused $e) {
            $this->assertSame($forbidden, $e->forbidden, $e->getMessage());
        }
    }
}
