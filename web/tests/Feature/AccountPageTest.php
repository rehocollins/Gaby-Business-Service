<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Orders\CreateOrder;
use App\Http\AccountSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\MakesShopData;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

class AccountPageTest extends TestCase
{
    use MakesShopData, RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_a_new_customer_sees_empty_states(): void
    {
        $this->visit($this->customer())->assertSee('Aucune commande pour l’instant')
            ->assertSee('Ajoutez un article à vos favoris')->assertViewHas('suggestions', []);
    }

    public function test_orders_show_number_status_items_and_balance_for_their_owner_only(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $number = $this->orderFor($owner);
        $otherNumber = $this->orderFor($other);

        $this->visit($owner)->assertSee($number)->assertDontSee($otherNumber)
            ->assertSee('En attente de confirmation')->assertSee('12 × Poivre de Penja')
            ->assertSee("Reste à payer : <strong>25\u{202F}000", false);

        DB::table('orders')->where('number', $number)->update(['status' => 'delivered', 'amount_paid' => 25000]);
        $this->visit($owner)->assertSee('Livrée')->assertSee('Rien à payer')->assertDontSee('Reste à payer');

        DB::table('orders')->where('number', $number)->update(['status' => 'cancelled']);
        $this->visit($owner)->assertSee('Annulée')->assertSee('À vous rembourser');
    }

    public function test_orders_are_paginated(): void
    {
        $user = $this->customer();
        $number = $this->orderFor($user);
        $row = (array) DB::table('orders')->where('number', $number)->first();
        foreach (range(1, 11) as $i) {
            DB::table('orders')->insert(array_merge($row, ['id' => null, 'number' => "ESSAI-$i", 'request_id' => "essai-$i"]));
        }

        $this->visit($user)->assertViewHas('orders', fn ($page) => $page->total() === 12 && count($page->items()) === 10);
        $this->visit($user, '/compte?commandes=2')->assertViewHas('orders', fn ($page) => count($page->items()) === 2);
    }

    public function test_suggestions_come_from_the_categories_of_the_favorites(): void
    {
        $user = $this->customer();
        $favorite = $this->productId('poivre-de-penja');
        DB::table('favorites')->insert(['user_id' => $user->id, 'product_id' => $favorite]);

        $slugs = $this->suggested($user);

        $this->assertContains('djansang', $slugs);                      // même catégorie
        $this->assertNotContains('poivre-de-penja', $slugs);            // jamais le favori lui-même
        $this->assertNotContains('savon-karite', $slugs);               // autre univers

        // Retiré de la vente ou en rupture : plus proposé.
        DB::table('products')->where('slug', 'djansang')->update(['published' => false]);
        $this->assertNotContains('djansang', $this->suggested($user));
        DB::table('products')->where('slug', 'djansang')->update(['published' => true]);
        DB::table('product_variants')->where('product_id', $this->productId('djansang'))->update(['stock' => 0]);
        $this->assertNotContains('djansang', $this->suggested($user));
    }

    public function test_suggestions_ignore_the_favorites_of_others(): void
    {
        DB::table('favorites')->insert(['user_id' => $this->customer()->id, 'product_id' => $this->productId('poivre-de-penja')]);

        $this->assertSame([], $this->suggested($this->customer()));
    }

    public function test_a_staff_session_sees_neither_orders_nor_suggestions(): void
    {
        $user = $this->customer();
        $user->forceFill(['role' => 'manager'])->save();

        $this->visit($user, provider: Identity::PASSWORD)->assertDontSee('Mes commandes')
            ->assertDontSee('Proposés d’après vos favoris')->assertViewHas('orders', null);
    }

    /** @return list<string> */
    private function suggested(User $user): array
    {
        return array_column($this->visit($user)->viewData('suggestions'), 'slug');
    }

    private function customer(): User
    {
        return User::factory()->create()->refresh();
    }

    private function orderFor(User $user): string
    {
        $input = $this->orderInput($this->variantId('poivre-de-penja', '100 g'), 12, $this->zoneId('A'), 25000);
        $id = app(CreateOrder::class)->handle($user->id, $input)['order_id'];

        return DB::table('orders')->where('id', $id)->value('number');
    }

    private function visit(User $user, string $url = '/compte', string $provider = Identity::GOOGLE): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user)->withSession([
            AccountSession::PROVIDER => $provider,
            AccountSession::ROLE => $user->role,
            AccountSession::STARTED_AT => now()->timestamp,
            AccountSession::SEEN_AT => now()->timestamp,
        ])->get($url)->assertOk();
    }
}
