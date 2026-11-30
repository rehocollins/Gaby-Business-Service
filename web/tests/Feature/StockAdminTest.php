<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Catalog\CatalogRefused;
use App\Domain\Stock\AdjustStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesShopData;
use Tests\TestCase;

class StockAdminTest extends TestCase
{
    use ActsAsStaff, MakesShopData, RefreshDatabase;

    private int $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->variant = $this->makeVariant(['stock' => 10, 'low_stock_threshold' => 3]);
    }

    public function test_every_change_leaves_a_movement_and_a_journal_line(): void
    {
        $owner = $this->staffUser('owner');
        $this->signInAs($owner);

        $this->adjust('add', 5)->assertSessionHas('succes');
        $this->adjust('remove', 4)->assertSessionHas('succes');
        $this->adjust('set', 2, expected: 11)->assertSessionHas('succes');

        $this->assertSame(2, $this->stock());
        $this->assertSame([5, -4, -9], DB::table('stock_movements')->orderBy('id')->pluck('delta')->all());
        $this->assertSame(['restock', 'removal', 'correction'], DB::table('stock_movements')->orderBy('id')->pluck('reason')->all());
        $this->assertSame([$owner->id], DB::table('stock_movements')->distinct()->pluck('user_id')->all());
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'stock_adjusted')->count());
        $this->get("/equipe/stock/$this->variant")->assertOk()->assertSee('Entrée de stock')->assertSee('Correction après comptage')
            ->assertSee($owner->name)->assertSee('+5')->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/equipe/stock?alerte=1')->assertSee('Poivre de Penja')->assertSee('Stock bas');
    }

    public function test_impossible_changes_are_refused_and_write_nothing(): void
    {
        $this->signInAs($this->staffUser('manager'));

        $this->adjust('remove', 11)->assertSessionHasErrors('quantity');
        $this->adjust('add', 0)->assertSessionHasErrors('quantity');
        $this->adjust('add', '-3')->assertSessionHasErrors('quantity');
        $this->adjust('add', '1,5')->assertSessionHasErrors('quantity');
        $this->adjust('add', 1000001)->assertSessionHasErrors('quantity');
        $this->adjust('set', 10, expected: 10)->assertSessionHasErrors('quantity');   // rien à changer
        $this->adjust('set', 8, expected: null)->assertSessionHasErrors('quantity');
        $this->adjust('effacer', 1)->assertSessionHasErrors('quantity');
        $this->adjust('add', 1, request: 'court')->assertSessionHasErrors('quantity');

        $this->assertSame(10, $this->stock());
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_a_count_is_refused_if_the_stock_moved_meanwhile(): void
    {
        $this->signInAs($this->staffUser('manager'));
        DB::table('product_variants')->where('id', $this->variant)->update(['stock' => 8]);   // une commande est passée

        $this->adjust('set', 12, expected: 10)->assertSessionHasErrors('quantity');

        $this->assertSame(8, $this->stock());
    }

    public function test_sending_the_same_form_twice_applies_it_once(): void
    {
        $this->signInAs($this->staffUser('manager'));
        $request = (string) Str::uuid();

        $this->adjust('add', 5, request: $request)->assertSessionHas('succes');
        $this->adjust('add', 5, request: $request)->assertSessionHas('succes');
        $this->assertSame(15, $this->stock());
        // Le même identifiant avec un autre contenu, ou sur une autre variante, est refusé.
        $this->adjust('add', 6, request: $request)->assertSessionHasErrors('quantity');
        $this->adjust('remove', 5, request: $request)->assertSessionHasErrors('quantity');
        $other = $this->makeVariant(['stock' => 1]);
        $this->post("/equipe/stock/$other", ['type' => 'add', 'quantity' => '5', 'request_id' => $request])->assertSessionHasErrors('quantity');

        $this->assertSame(15, $this->stock());
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_a_preparer_sees_the_stock_but_cannot_change_it(): void
    {
        $preparer = $this->staffUser('preparer');
        $this->signInAs($preparer);

        $this->get('/equipe/stock')->assertOk()->assertSee('Poivre de Penja');
        $this->get("/equipe/stock/$this->variant")->assertOk()->assertDontSee('Enregistrer le mouvement');
        $this->adjust('add', 5)->assertForbidden();
        $this->get('/equipe/produits')->assertForbidden();
        $this->get('/equipe/categories')->assertForbidden();

        try {
            app(AdjustStock::class)->handle($preparer->id, $this->variant, 'add', 5, (string) Str::uuid());
            $this->fail('Refus attendu.');
        } catch (CatalogRefused $e) {
            $this->assertTrue($e->forbidden);
        }
        $this->assertSame(10, $this->stock());
    }

    public function test_every_admin_address_is_closed_to_the_others(): void
    {
        $pages = ['/equipe/produits', '/equipe/produits/nouveau', '/equipe/produits/1', '/equipe/categories', '/equipe/categories/1', '/equipe/stock', "/equipe/stock/$this->variant"];
        $writes = [
            ['post', '/equipe/produits'], ['put', '/equipe/produits/1'], ['put', '/equipe/produits/1/variantes'],
            ['put', '/equipe/produits/1/caracteristiques'], ['put', '/equipe/produits/1/publication'],
            ['post', '/equipe/categories'], ['put', '/equipe/categories/1'], ['delete', '/equipe/categories/1'], ['post', "/equipe/stock/$this->variant"],
        ];
        $before = $this->snapshot();

        foreach ($pages as $url) {
            $this->get($url)->assertRedirect('/equipe/connexion');
        }
        foreach ($writes as [$method, $url]) {
            $this->{$method}($url)->assertRedirect('/equipe/connexion');
        }

        // Livreur, client, et propriétaire connecté avec Google : rien.
        $others = [
            [$this->staffUser('courier'), Identity::PASSWORD],
            [User::factory()->create()->refresh(), Identity::GOOGLE],
            [$this->staffUser('owner'), Identity::GOOGLE],
        ];
        foreach ($others as [$user, $provider]) {
            $this->signInAs($user, $provider);
            foreach ($pages as $url) {
                $this->get($url)->assertForbidden();
            }
            foreach ($writes as [$method, $url]) {
                $this->{$method}($url, ['confirm' => '1', 'published' => '1', 'name' => 'x', 'type' => 'add', 'quantity' => '1', 'request_id' => (string) Str::uuid()])->assertForbidden();
            }
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_admin_pages_are_hidden_in_production_for_now(): void
    {
        $this->signInAs($this->staffUser('owner'));
        $this->app['env'] = 'production';

        $this->get('/equipe/stock')->assertNotFound();
        $this->get('/equipe/produits')->assertNotFound();
    }

    private function snapshot(): string
    {
        return json_encode(array_map(fn (string $t) => DB::table($t)->orderBy('id')->get()->all(),
            ['categories', 'products', 'product_variants', 'stock_movements', 'audit_logs']));
    }

    private function adjust(string $type, int|string $quantity, ?int $expected = null, ?string $request = null): TestResponse
    {
        return $this->post("/equipe/stock/$this->variant", [
            'type' => $type, 'quantity' => (string) $quantity, 'request_id' => $request ?? (string) Str::uuid(),
            'expected' => $expected === null ? '' : (string) $expected,
        ]);
    }

    private function stock(): int
    {
        return (int) DB::table('product_variants')->where('id', $this->variant)->value('stock');
    }
}
