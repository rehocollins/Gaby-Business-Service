<?php

namespace Tests\Feature;

use App\Domain\Orders\CreateOrder;
use App\Models\User;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\MakesShopData;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

class DemoCatalogSeederTest extends TestCase
{
    use MakesShopData, RefreshDatabase, UsesDemoCatalog;

    public function test_the_data_is_coherent(): void
    {
        $this->seedDemoCatalog();

        $this->assertDatabaseCount('products', 10);
        // La catégorie principale fait toujours partie des catégories du produit.
        $this->assertSame(0, DB::table('products')->whereNotExists(fn ($q) => $q->from('category_product')
            ->whereColumn('category_product.product_id', 'products.id')
            ->whereColumn('category_product.category_id', 'products.primary_category_id'))->count());
        // Chaque variante a une valeur pour chaque option de son produit.
        foreach (DB::table('product_variants')->get() as $variant) {
            $this->assertSame(
                DB::table('product_options')->where('product_id', $variant->product_id)->count(),
                DB::table('variant_option_values')->where('variant_id', $variant->id)->count(),
            );
        }
        // Le stock s'explique par les mouvements.
        $this->assertSame((int) DB::table('product_variants')->sum('stock'), (int) DB::table('stock_movements')->sum('delta'));
    }

    public function test_seeded_products_can_really_be_ordered(): void
    {
        $this->seedDemoCatalog();
        $variant = $this->variantId('poivre-de-penja', '100 g');

        $result = app(CreateOrder::class)->handle(User::factory()->create()->id, $this->orderInput($variant, 12, $this->zoneId('A'), 25000));

        $this->assertTrue($result['created']);
        $this->assertSame(48, (int) DB::table('product_variants')->where('id', $variant)->value('stock'));
    }

    public function test_it_refuses_to_run_twice_or_over_an_existing_catalogue(): void
    {
        DB::table('delivery_zones')->insert(['name' => 'Zone réelle', 'neighborhoods' => 'x', 'fee' => 1]);

        try {
            $this->seedDemoCatalog();
            $this->fail('Le chargement aurait dû être refusé.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('delivery_zones', $e->getMessage());
        }
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('categories', 0);
    }

    public function test_it_is_forbidden_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        (new DemoCatalogSeeder)->run();
    }
}
