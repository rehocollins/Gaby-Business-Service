<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Orders\CreateOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesShopData;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

class ProductDemandTest extends TestCase
{
    use ActsAsStaff, MakesShopData, RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
        $this->signInAs($this->staffUser('manager'));
    }

    public function test_without_orders_the_favorites_rank_the_products(): void
    {
        $this->favorite('djansang', 3);
        $this->favorite('savon-karite', 1);

        $rows = $this->rows();

        $this->assertSame([['Djansang (exemple)', 0, 0, 3], ['Savon au karité (exemple)', 0, 0, 1]], array_slice($rows, 0, 2));
        $this->assertCount(10, $rows);
        $this->get('/equipe/demande')->assertOk()->assertSee('Pas encore de commandes')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_ordered_and_delivered_units_ignore_cancelled_orders(): void
    {
        $this->order('poivre-de-penja', '100 g', 12, 25000, 'delivered');
        $this->order('poivre-de-penja', '100 g', 12, 25000, 'pending');
        $this->order('poivre-de-penja', '100 g', 12, 25000, 'cancelled');
        $this->favorite('djansang', 9);

        $rows = $this->rows();

        // Dès qu'il y a des commandes, le classement par défaut est celui des unités livrées.
        $this->assertSame(['Poivre de Penja (exemple)', 12, 24, 0], $rows[0]);
        $this->assertSame('Djansang (exemple)', $rows[1][0]);
        $this->assertSame('Djansang (exemple)', $this->rows('?tri=favoris')[0][0]);
        $this->get('/equipe/demande')->assertDontSee('Pas encore de commandes');
    }

    public function test_the_period_leaves_out_older_orders_and_favorites(): void
    {
        $this->order('poivre-de-penja', '100 g', 12, 25000, 'delivered');
        DB::table('orders')->update(['created_at' => now()->subDays(45)]);
        $this->favorite('djansang', 1);
        DB::table('favorites')->update(['created_at' => now()->subDays(120)]);

        $find = fn (string $query, string $name) => collect($this->rows($query))->firstWhere(0, $name);

        $this->assertSame([0, 0], array_slice($find('?periode=30', 'Poivre de Penja (exemple)'), 1, 2));
        $this->assertSame([12, 12], array_slice($find('?periode=90', 'Poivre de Penja (exemple)'), 1, 2));
        $this->assertSame(0, $find('?periode=90', 'Djansang (exemple)')[3]);
        $this->assertSame(1, $find('?periode=tout', 'Djansang (exemple)')[3]);
    }

    public function test_an_unpublished_product_appears_only_if_it_was_asked_for(): void
    {
        DB::table('products')->whereIn('slug', ['djansang', 'savon-karite'])->update(['published' => false]);
        $this->favorite('djansang', 1);

        $names = array_column($this->rows(), 0);

        $this->assertContains('Djansang (exemple)', $names);
        $this->assertNotContains('Savon au karité (exemple)', $names);
        $this->get('/equipe/demande')->assertSee('Non publié');
    }

    public function test_no_customer_is_named_and_odd_parameters_are_ignored(): void
    {
        $customer = User::factory()->create(['name' => 'Cliente Reconnaissable', 'email' => 'reconnaissable@example.test']);
        DB::table('favorites')->insert(['user_id' => $customer->id, 'product_id' => $this->productId('djansang')]);

        $this->get('/equipe/demande')->assertDontSee('Cliente Reconnaissable')->assertDontSee('reconnaissable@');
        $this->get('/equipe/demande?tri[]=x&periode=9999&page=abc')->assertOk();
        $this->get('/equipe/demande?tri=password&periode=-1')->assertOk()->assertSee('30 derniers jours');
    }

    public function test_only_owner_and_manager_can_open_it(): void
    {
        $this->signInAs($this->staffUser('owner'))->get('/equipe/demande')->assertOk();
        $others = [
            [$this->staffUser('preparer'), Identity::PASSWORD], [$this->staffUser('courier'), Identity::PASSWORD],
            [User::factory()->create()->refresh(), Identity::GOOGLE], [$this->staffUser('owner'), Identity::GOOGLE],
        ];
        foreach ($others as [$user, $provider]) {
            $this->signInAs($user, $provider)->get('/equipe/demande')->assertForbidden();
        }
        $this->signInAs($this->staffUser('preparer'))->get('/equipe')->assertDontSee('/equipe/demande');

        $this->signInAs($this->staffUser('owner'));
        $this->app['env'] = 'production';
        $this->get('/equipe/demande')->assertNotFound();
    }

    public function test_a_visitor_is_sent_to_the_team_sign_in(): void
    {
        auth()->logout();
        $this->flushSession();

        $this->get('/equipe/demande')->assertRedirect('/equipe/connexion');
    }

    /** @return list<array{string, int, int, int}> nom, livrées, commandées, favoris */
    private function rows(string $query = ''): array
    {
        return $this->get('/equipe/demande'.$query)->assertOk()->viewData('products')->getCollection()
            ->map(fn ($p) => [$p->name, (int) $p->delivered, (int) $p->ordered, (int) $p->favorites])->all();
    }

    private function favorite(string $slug, int $customers): void
    {
        for ($i = 0; $i < $customers; $i++) {
            DB::table('favorites')->insert(['user_id' => User::factory()->create()->id, 'product_id' => $this->productId($slug)]);
        }
    }

    private function order(string $slug, string $label, int $quantity, int $total, string $status): void
    {
        $id = app(CreateOrder::class)->handle(User::factory()->create()->id,
            $this->orderInput($this->variantId($slug, $label), $quantity, $this->zoneId('A'), $total))['order_id'];
        DB::table('orders')->where('id', $id)->update(['status' => $status]);
    }
}
