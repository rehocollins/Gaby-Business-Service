<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Http\AccountSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

class FavoritesTest extends TestCase
{
    use RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_a_visitor_is_asked_to_sign_in_and_nothing_is_saved(): void
    {
        $id = $this->productId('djansang');

        $this->post("/favoris/$id")->assertRedirect('/connexion');
        $this->delete("/favoris/$id")->assertRedirect('/connexion');
        $this->get('/favoris')->assertRedirect('/connexion');
        $this->get('/produit/djansang')->assertSee(route('favorites.signin', 'djansang'), false);
        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_the_heart_brings_the_visitor_back_to_the_product_after_sign_in(): void
    {
        $this->get('/favoris/connexion/djansang')->assertRedirect('/connexion')
            ->assertSessionHas('url.intended', route('product', 'djansang'));
        $this->get('/favoris/connexion/inconnu')->assertNotFound();
    }

    public function test_a_customer_adds_once_sees_and_removes_a_favorite(): void
    {
        $user = $this->customer();
        $id = $this->productId('djansang');

        $this->from('/produit/djansang')->post("/favoris/$id")->assertRedirect('/produit/djansang');
        $this->post("/favoris/$id")->assertRedirect();
        $this->assertDatabaseCount('favorites', 1);
        $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'product_id' => $id]);

        $this->get('/produit/djansang')->assertSee('aria-pressed="true"', false)->assertSee('Retirer des favoris');
        $this->get('/favoris')->assertOk()->assertSee('Djansang')->assertHeader('Cache-Control', 'no-store, private');

        $this->delete("/favoris/$id")->assertRedirect();
        $this->assertDatabaseCount('favorites', 0);
        $this->get('/favoris')->assertSee('Aucun favori');
        $this->get('/produit/djansang')->assertSee('aria-pressed="false"', false);
    }

    public function test_each_customer_only_sees_and_changes_their_own_favorites(): void
    {
        $other = User::factory()->create();
        $id = $this->productId('djansang');
        DB::table('favorites')->insert(['user_id' => $other->id, 'product_id' => $id]);
        $this->customer();

        $this->get('/favoris')->assertSee('Aucun favori');
        $this->get('/produit/djansang')->assertSee('aria-pressed="false"', false);
        // Un identifiant envoyé par le navigateur est ignoré : seul celui de la session compte.
        $this->delete("/favoris/$id", ['user_id' => $other->id])->assertRedirect();

        $this->assertDatabaseHas('favorites', ['user_id' => $other->id, 'product_id' => $id]);
    }

    public function test_a_withdrawn_product_shows_as_unavailable_without_details_and_can_be_removed(): void
    {
        $this->customer();
        $id = $this->productId('djansang');
        $this->post("/favoris/$id");
        DB::table('products')->where('id', $id)->update(['published' => false, 'name' => 'Nom secret']);

        $this->get('/favoris')->assertSee('Produit indisponible')->assertDontSee('Nom secret')->assertDontSee('djansang');
        $this->delete("/favoris/$id")->assertRedirect();
        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_hidden_or_unknown_products_cannot_be_added(): void
    {
        $this->customer();
        $hidden = $this->productId('djansang');
        DB::table('products')->where('id', $hidden)->update(['published' => false]);

        $this->post("/favoris/$hidden")->assertNotFound();
        $this->post('/favoris/999999')->assertNotFound();
        $this->post('/favoris/abc')->assertNotFound();
        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_a_staff_session_has_no_favorites(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'owner'])->save();
        $this->signedIn($user, Identity::PASSWORD);

        $this->get('/favoris')->assertForbidden();
        $this->post('/favoris/'.$this->productId('djansang'))->assertForbidden();
        $this->get('/produit/djansang')->assertDontSee('data-coeur', false)->assertDontSee('Mes favoris');
        $this->assertDatabaseCount('favorites', 0);
    }

    public function test_favorites_are_hidden_in_production_for_now(): void
    {
        $this->customer();
        $this->app['env'] = 'production';

        $this->get('/favoris')->assertNotFound();
    }

    private function customer(): User
    {
        $user = User::factory()->create();
        $this->signedIn($user->refresh(), Identity::GOOGLE);

        return $user;
    }

    /** Session telle que l'ouvre la connexion. */
    private function signedIn(User $user, string $provider): void
    {
        $this->actingAs($user)->withSession([
            AccountSession::PROVIDER => $provider,
            AccountSession::ROLE => $user->role,
            AccountSession::STARTED_AT => now()->timestamp,
            AccountSession::SEEN_AT => now()->timestamp,
        ]);
    }
}
