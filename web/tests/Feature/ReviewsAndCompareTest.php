<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Reviews\Reviews;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Avis des acheteurs et comparateur (docs/page-produit.md). */
class ReviewsAndCompareTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_only_a_customer_who_received_the_product_reviews_it_once_and_nothing_shows_before_moderation(): void
    {
        [$customer, $product, $slug, $order] = $this->purchase('delivered');
        $url = "/avis/$product";
        $review = ['note' => '2', 'commentaire' => 'Avis inventé <script>alert(1)</script>'];

        $this->post($url, $review)->assertRedirect(); // visiteur : renvoyé à la connexion
        $this->signInAs($this->makeCustomer(), Identity::GOOGLE);
        $this->post($url, $review)->assertForbidden();

        $this->signInAs($customer, Identity::GOOGLE);
        $this->post($url, ['note' => '6'])->assertSessionHasErrors(['review']);
        $this->post($url, $review)->assertSessionHas('succes');
        $this->post($url, ['note' => '4', 'commentaire' => 'Avis corrigé'])->assertSessionHas('succes');
        $this->assertDatabaseCount('reviews', 1);
        $this->assertSame('Awa D.', DB::table('reviews')->value('author'));
        $this->get("/produit/$slug")->assertSee('Aucun avis pour l’instant')->assertDontSee('Avis corrigé');
        $number = $this->order($order)->number;
        $this->get("/compte/commandes/$number")->assertSee('Mes avis')->assertSee('En attente');

        $row = DB::table('reviews')->first();
        $this->signInAs($this->staffUser('preparer'));
        $this->get('/equipe/avis')->assertForbidden();
        $this->signInAs($this->staffUser('manager'));
        $this->post("/equipe/avis/$row->id", ['decision' => 'rejected', 'motif' => '', 'vu' => $row->updated_at])->assertSessionHasErrors(['review']);
        $this->post("/equipe/avis/$row->id", ['decision' => 'published', 'vu' => '2020-01-01 00:00:00'])->assertSessionHasErrors(['review']);
        $this->post("/equipe/avis/$row->id", ['decision' => 'published', 'vu' => $row->updated_at])->assertSessionHas('succes');

        $this->get("/produit/$slug")->assertSee('Avis corrigé')->assertSee('Achat vérifié')->assertSee('4,0 sur 5')->assertDontSee('Dupont');
        $this->assertDatabaseHas('audit_logs', ['action' => 'review_moderated']);

        // Réécrit : il repasse en modération et disparaît de la boutique.
        $this->signInAs($customer, Identity::GOOGLE);
        $this->post($url, $review);
        $this->get("/produit/$slug")->assertDontSee('Avis corrigé')->assertDontSee('<script>alert', false);
    }

    public function test_an_order_still_on_the_way_gives_no_right_to_review(): void
    {
        [$customer, $product] = $this->purchase('delivering');
        $this->signInAs($customer, Identity::GOOGLE);

        $this->post("/avis/$product", ['note' => '5'])->assertForbidden();
    }

    public function test_the_public_name_never_shows_the_full_last_name(): void
    {
        $this->assertSame(['Marie-Claire É.', 'Paul', 'Client'], [Reviews::publicName('  Marie-Claire  de Éboa '), Reviews::publicName('Paul'), Reviews::publicName(' ')]);
    }

    public function test_the_comparison_keeps_four_published_products_and_reveals_nothing_of_the_others(): void
    {
        $slugs = [];
        foreach (range(1, 6) as $i) {
            $variant = $this->makeVariant(['price' => 1000 * $i], ['name' => "Produit inventé $i", 'published' => $i !== 2]);
            $slugs[] = DB::table('products')->join('product_variants', 'product_id', '=', 'products.id')->where('product_variants.id', $variant)->value('slug');
        }

        $response = $this->get('/comparer?produits='.implode(',', $slugs))->assertOk()->assertDontSee('Produit inventé 2');
        // Les 4 premiers demandés, moins le dépublié.
        $response->assertSee('Produit inventé 1')->assertSee('Produit inventé 4')->assertDontSee('Produit inventé 5')
            ->assertSee('catégories différentes')->assertSee('différent');
        $this->get('/comparer?produits='.$slugs[0])->assertSee('au moins deux produits');
        $this->get('/comparer?produits[]=x')->assertOk();
        $this->get('/produit/'.$slugs[0])->assertSee('data-comparer="'.$slugs[0].'"', false);
    }

    /** @return array{0: User, 1: int, 2: string, 3: int} */
    private function purchase(string $status): array
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $order = $this->makeOrder(2, $variant);
        DB::table('orders')->where('id', $order)->update(['status' => $status]);
        $customer = User::find($this->order($order)->user_id);
        $customer->forceFill(['name' => 'Awa Dupont'])->save();
        $product = DB::table('products')->join('product_variants', 'product_id', '=', 'products.id')->where('product_variants.id', $variant)->first(['products.id', 'slug']);

        return [$customer->refresh(), (int) $product->id, $product->slug, $order];
    }
}
