<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Données fictives réservées aux tests. */
trait MakesShopData
{
    protected function makeCustomer(): User
    {
        return User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $variant
     * @param  array<string, mixed>  $product
     */
    protected function makeVariant(array $variant = [], array $product = []): int
    {
        $suffix = Str::lower(Str::random(10));
        $category = DB::table('categories')->insertGetId(['name' => "Catégorie $suffix", 'slug' => "cat-$suffix"]);
        $productId = DB::table('products')->insertGetId($product + [
            'primary_category_id' => $category, 'name' => 'Poivre de Penja', 'slug' => "poivre-$suffix", 'published' => true,
        ]);
        DB::table('category_product')->insert(['category_id' => $category, 'product_id' => $productId]);

        return DB::table('product_variants')->insertGetId($variant + [
            'product_id' => $productId, 'label' => '100 g', 'price' => 2500,
            'wholesale_price' => 2000, 'min_wholesale_qty' => 12, 'stock' => 50,
        ]);
    }

    /**
     * @param  array<string, mixed>  $zone
     */
    protected function makeZone(array $zone = []): int
    {
        return DB::table('delivery_zones')->insertGetId($zone + [
            'name' => 'Zone '.Str::random(6), 'neighborhoods' => 'Quartier fictif', 'fee' => 1000,
        ]);
    }

    /**
     * Demande de livraison valide ; le total attendu doit correspondre au calcul du serveur.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function orderInput(int $variantId, int $quantity, int $zoneId, int $expectedTotal, array $overrides = []): array
    {
        return array_merge([
            'request_id' => (string) Str::uuid(),
            'fulfillment_method' => 'delivery',
            'items' => [['variant_id' => $variantId, 'quantity' => $quantity]],
            'expected_total' => $expectedTotal,
            'contact' => 'client@example.test',
            'first_name' => 'Client',
            'last_name' => 'Essai',
            'whatsapp_phone' => '+000 000 000 000',
            'city' => 'Yaoundé',
            'neighborhood' => 'Quartier fictif',
            'landmark' => 'Repère fictif',
            'delivery_zone_id' => $zoneId,
            'payment_choice' => 'on_delivery',
        ], $overrides);
    }
}
