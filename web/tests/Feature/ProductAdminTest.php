<?php

namespace Tests\Feature;

use App\Domain\Catalog\ManageCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\ActsAsStaff;
use Tests\TestCase;

class ProductAdminTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private User $manager;

    private int $spices;

    private int $kitchen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->manager = $this->staffUser('manager');
        $this->spices = app(ManageCategory::class)->create($this->manager->id, 'Épices', null);
        $this->kitchen = app(ManageCategory::class)->create($this->manager->id, 'Cuisine', null);
        $this->signInAs($this->manager);
    }

    public function test_a_new_product_is_unpublished_with_every_combination_and_no_stock(): void
    {
        $this->create(['options' => [
            ['name' => 'Poids', 'values' => '100 g, 250 g'],
            ['name' => 'Couleur', 'values' => 'Noir, Blanc, Rouge'],
            ['name' => '', 'values' => ''],
        ]])->assertSessionHasNoErrors()->assertRedirect(route('staff.product', $this->lastProduct()->id));

        $product = $this->lastProduct();
        $this->assertSame(0, (int) $product->published);
        $this->assertSame($this->spices, (int) $product->primary_category_id);
        $variants = DB::table('product_variants')->where('product_id', $product->id)->orderBy('id')->get();
        $this->assertCount(6, $variants);
        $this->assertSame('100 g / Noir', $variants[0]->label);
        $this->assertSame([0], $variants->pluck('stock')->unique()->values()->all());
        $this->assertSame([2500], $variants->pluck('price')->unique()->values()->all());
        $this->assertSame(12, DB::table('variant_option_values')->count());
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product_created', 'user_id' => $this->manager->id]);
        $this->get("/produit/$product->slug")->assertNotFound();
        $this->get("/equipe/produits/$product->id")->assertOk()->assertSee('100 g / Noir')->assertSee('Non publié');
        $this->get('/equipe/produits')->assertSee($product->name)->assertSee('6 variante(s)');
        $this->get('/equipe/produits?etat=publie')->assertSee('0 produit(s)');
    }

    public function test_prices_accept_spaces_and_a_product_without_choices_gets_one_variant(): void
    {
        $this->create(['price' => '12 500', 'wholesale_price' => "10\u{202F}000", 'min_wholesale_qty' => '6'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('product_variants', ['label' => 'Standard', 'price' => 12500, 'wholesale_price' => 10000, 'min_wholesale_qty' => 6]);
    }

    public function test_invalid_input_creates_nothing(): void
    {
        $cases = [
            'name' => ['name' => '  '],
            'categories' => ['categories' => []],
            'categories ' => ['categories' => [999999]],
            'primary' => ['primary' => $this->kitchen],
            'price' => ['price' => '2,5'],
            'price ' => ['price' => '0'],
            'price  ' => ['price' => '-5'],
            'price   ' => ['wholesale_price' => '3000', 'min_wholesale_qty' => '5'],   // gros plus cher
            'price    ' => ['wholesale_price' => '2000'],                              // sans quantité
            'price     ' => ['wholesale_price' => '2000', 'min_wholesale_qty' => '1'],
            'options' => ['options' => [['name' => 'Taille', 'values' => 'S, s']]],
            'options ' => ['options' => [['name' => 'Taille', 'values' => '']]],
            'options  ' => ['options' => [['name' => 'A', 'values' => implode(',', range(1, 11))], ['name' => 'B', 'values' => implode(',', range(1, 11))]]],
        ];
        foreach ($cases as $field => $override) {
            $this->create($override)->assertSessionHasErrors(trim($field));
        }

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_variants', 0);
        $this->assertDatabaseCount('product_options', 0);
    }

    public function test_editing_the_sheet_keeps_the_address_and_updates_categories(): void
    {
        $this->create()->assertSessionHasNoErrors();
        $product = $this->lastProduct();

        $this->put("/equipe/produits/$product->id", [
            'name' => 'Poivre blanc', 'description' => 'Texte', 'keywords' => 'poivre', 'featured' => '1',
            'categories' => [$this->spices, $this->kitchen], 'primary' => $this->kitchen, 'published' => '1',
        ])->assertSessionHas('succes');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Poivre blanc', 'slug' => $product->slug,
            'primary_category_id' => $this->kitchen, 'featured' => true, 'published' => false]);
        $this->assertSame(2, DB::table('category_product')->where('product_id', $product->id)->count());
    }

    public function test_variant_prices_change_with_a_journal_and_stock_is_never_taken_from_the_form(): void
    {
        $this->create(['options' => [['name' => 'Poids', 'values' => '100 g, 250 g']]]);
        $product = $this->lastProduct();
        [$first, $second] = $this->variantIds($product->id);

        $this->saveVariants($product->id, [
            $first => ['price' => '3000', 'sku' => 'PV-100', 'low_stock_threshold' => '4', 'stock' => '999', 'active' => '1'],
            $second => ['active' => '1'],
        ])->assertSessionHas('succes');

        $this->assertDatabaseHas('product_variants', ['id' => $first, 'price' => 3000, 'sku' => 'PV-100', 'low_stock_threshold' => 4, 'stock' => 0]);
        $logs = DB::table('audit_logs')->where('action', 'variant_updated')->get();
        $this->assertCount(1, $logs);                                   // la variante inchangée n'est pas journalisée
        $this->assertSame(2500, json_decode($logs[0]->before, true)['price']);
        $this->assertSame(3000, json_decode($logs[0]->after, true)['price']);
    }

    public function test_bad_variant_input_changes_nothing(): void
    {
        $this->create(['options' => [['name' => 'Poids', 'values' => '100 g, 250 g']]]);
        $product = $this->lastProduct();
        [$first, $second] = $this->variantIds($product->id);
        $this->create(['name' => 'Autre']);
        $foreign = $this->variantIds($this->lastProduct()->id)[0];

        $this->saveVariants($product->id, [$first => ['price' => '9000'], $foreign => ['price' => '1']])->assertSessionHasErrors('variants');
        $this->saveVariants($product->id, [$first => ['price' => '9000', 'sku' => 'MEME'], $second => ['sku' => 'MEME']])->assertSessionHasErrors("variants.$second");
        $this->saveVariants($product->id, [$first => ['price' => '9000'], $second => ['wholesale_price' => '10', 'min_wholesale_qty' => '']])->assertSessionHasErrors("variants.$second");

        $this->assertSame([2500, 2500], DB::table('product_variants')->where('product_id', $product->id)->orderBy('id')->pluck('price')->all());
        $this->assertDatabaseHas('product_variants', ['id' => $foreign, 'price' => 2500]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'variant_updated']);
    }

    public function test_publishing_shows_the_product_and_needs_an_active_variant(): void
    {
        $this->create();
        $product = $this->lastProduct();
        [$variant] = $this->variantIds($product->id);

        $this->saveVariants($product->id, [$variant => []])->assertSessionHas('succes');   // désactivée
        $this->put("/equipe/produits/$product->id/publication", ['published' => '1'])->assertSessionHasErrors('published');

        $this->saveVariants($product->id, [$variant => ['active' => '1']]);
        $this->put("/equipe/produits/$product->id/publication", ['published' => '1'])->assertSessionHas('succes');
        $this->get("/produit/$product->slug")->assertOk()->assertSee($product->name);
        // Publié : on ne peut pas retirer la dernière variante active.
        $this->saveVariants($product->id, [$variant => []])->assertSessionHasErrors('variants');

        $this->put("/equipe/produits/$product->id/publication", ['published' => '0'])->assertSessionHas('succes');
        $this->get("/produit/$product->slug")->assertNotFound();
        $this->assertNull($this->lastProduct()->notified_at);
        $this->assertSame(['product_published', 'product_unpublished'], DB::table('audit_logs')->where('action', 'like', 'product_%publish%')->orderBy('id')->pluck('action')->all());
    }

    public function test_deleting_hides_the_product_everywhere_and_frees_its_references(): void
    {
        $this->create();
        $product = $this->lastProduct();
        [$variant] = $this->variantIds($product->id);
        DB::table('products')->where('id', $product->id)->update(['reference' => 'AIL']);
        DB::table('product_variants')->where('id', $variant)->update(['sku' => 'AIL-1']);
        $this->put("/equipe/produits/$product->id/publication", ['published' => '1'])->assertSessionHas('succes');

        $this->delete("/equipe/produits/$product->id")->assertSessionHasErrors('confirm');
        $this->assertNull($this->lastProduct()->deleted_at);

        $this->signInAs($this->staffUser('preparer'));
        $this->delete("/equipe/produits/$product->id", ['confirm' => '1'])->assertForbidden();

        $this->signInAs($this->manager);
        $this->delete("/equipe/produits/$product->id", ['confirm' => '1'])->assertRedirect(route('staff.products'))->assertSessionHas('succes');
        $gone = $this->lastProduct();
        $this->assertNotNull($gone->deleted_at);
        $this->assertSame(0, (int) $gone->published);
        $this->assertNull($gone->reference);
        $this->assertNull(DB::table('product_variants')->where('id', $variant)->value('sku'));
        $this->get("/produit/$product->slug")->assertNotFound();
        $this->get("/equipe/produits/$product->id")->assertNotFound();
        $this->get('/equipe/produits')->assertDontSee($product->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product_deleted', 'user_id' => $this->manager->id, 'subject_id' => $product->id]);
    }

    public function test_characteristics_are_replaced_and_limited_to_six_key_ones(): void
    {
        $this->create();
        $id = $this->lastProduct()->id;
        $rows = fn (int $count) => array_map(fn (int $i) => ['name' => "Nom $i", 'value' => "Valeur $i", 'highlighted' => '1'], range(1, $count));
        $url = "/equipe/produits/$id/caracteristiques";

        $this->put($url, ['attributes' => $rows(7)])->assertSessionHasErrors('attributes');
        $this->put($url, ['attributes' => [['name' => 'Origine', 'value' => ''], ['name' => '', 'value' => '']]])->assertSessionHasErrors('attributes');
        $this->put($url, ['attributes' => [['name' => 'Origine', 'value' => 'A'], ['name' => 'origine', 'value' => 'B']]])->assertSessionHasErrors('attributes');
        $this->put($url, ['attributes' => [...$rows(6), ['name' => '', 'value' => '']]])->assertSessionHas('succes');
        $this->assertDatabaseCount('product_attributes', 6);
        $this->put($url, ['attributes' => $rows(1)])->assertSessionHas('succes');
        $this->assertDatabaseCount('product_attributes', 1);
    }

    public function test_typed_text_is_displayed_safely(): void
    {
        $this->create(['name' => '<script>alert(1)</script>']);

        $this->get('/equipe/produits')->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_arrays_sent_in_place_of_text_do_not_break_the_server(): void
    {
        $this->create(['name' => ['x'], 'price' => ['y'], 'options' => 'zzz', 'categories' => 'abc'])->assertSessionHasErrors();

        $this->assertDatabaseCount('products', 0);
    }

    private function create(array $override = []): TestResponse
    {
        return $this->post('/equipe/produits', array_merge([
            'form' => 'fiche', 'name' => 'Poivre de Penja', 'description' => '', 'keywords' => '',
            'categories' => [$this->spices], 'price' => '2500', 'wholesale_price' => '', 'min_wholesale_qty' => '',
        ], $override));
    }

    /** Envoie les variantes comme le formulaire : une case décochée n'est pas envoyée. */
    private function saveVariants(int $productId, array $rows): TestResponse
    {
        $sent = [];
        foreach ($rows as $id => $row) {
            $current = (array) DB::table('product_variants')->find($id);
            $sent[$id] = $row + [
                'price' => (string) $current['price'], 'wholesale_price' => (string) $current['wholesale_price'],
                'min_wholesale_qty' => (string) $current['min_wholesale_qty'], 'sku' => (string) $current['sku'],
                'low_stock_threshold' => (string) $current['low_stock_threshold'],
            ];
        }

        return $this->put("/equipe/produits/$productId/variantes", ['form' => 'variantes', 'variants' => $sent]);
    }

    private function lastProduct(): object
    {
        return DB::table('products')->orderByDesc('id')->first();
    }

    /** @return list<int> */
    private function variantIds(int $productId): array
    {
        return DB::table('product_variants')->where('product_id', $productId)->orderBy('id')->pluck('id')->all();
    }
}
