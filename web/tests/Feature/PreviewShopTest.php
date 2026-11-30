<?php

namespace Tests\Feature;

use App\Domain\Catalog\CatalogReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** Écrans de la boutique, alimentés par la base de test. */
class PreviewShopTest extends TestCase
{
    use RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_every_page_renders_and_is_flagged_as_a_preview(): void
    {
        $urls = ['/', '/recherche'];
        $variants = DB::table('product_variants')->join('products', 'products.id', '=', 'product_id')
            ->get(['products.slug', 'product_variants.id']);
        foreach ($variants as $variant) {
            $urls[] = "/produit/$variant->slug?v=$variant->id";
        }
        foreach (DB::table('categories')->pluck('slug') as $slug) {
            $urls[] = "/categorie/$slug";
        }

        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertSee('APERÇU');
        }
    }

    public function test_preview_pages_are_hidden_in_production(): void
    {
        $this->app['env'] = 'production';

        foreach (['/', '/recherche', '/categorie/epices', '/produit/djansang'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_unknown_category_or_product_is_not_found(): void
    {
        $this->get('/categorie/inconnue')->assertNotFound();
        $this->get('/produit/inconnu')->assertNotFound();
    }

    public function test_changes_in_the_database_show_on_the_next_page_load(): void
    {
        $variant = $this->variantId('djansang', 'Standard');
        $this->get('/produit/djansang')->assertSee("2\u{202F}000", false)->assertSee('35 disponible(s)');

        DB::table('product_variants')->where('id', $variant)->update(['price' => 2750, 'stock' => 7]);
        DB::table('products')->where('slug', 'djansang')->update(['name' => 'Djansang renommé']);

        $this->get('/produit/djansang')->assertSee('Djansang renommé')->assertSee("2\u{202F}750", false)->assertSee('7 disponible(s)');
    }

    public function test_unpublished_deleted_or_variantless_products_never_appear(): void
    {
        DB::table('products')->where('slug', 'djansang')->update(['published' => false]);
        DB::table('products')->where('slug', 'savon-karite')->update(['deleted_at' => now()]);
        DB::table('product_variants')->where('product_id', $this->productId('marmite-inox'))->update(['active' => false]);

        foreach (['djansang', 'savon-karite', 'marmite-inox'] as $slug) {
            $this->get("/produit/$slug")->assertNotFound();
        }
        $this->get('/recherche')->assertSee('7 produits')
            ->assertDontSee('Djansang')->assertDontSee('Savon au karité')->assertDontSee('Marmite');
        $this->get('/')->assertDontSee('Marmite');
    }

    public function test_inactive_variants_and_their_options_are_hidden(): void
    {
        DB::table('product_variants')->where('product_id', $this->productId('poivre-de-penja'))->where('label', '250 g')->update(['active' => false]);

        $product = app(CatalogReader::class)->find('poivre-de-penja');

        $this->assertSame(['100 g', '500 g'], array_column($product['variants'], 'label'));
        $this->assertSame(['Poids' => ['100 g', '500 g']], $product['options']);
    }

    public function test_options_keep_their_order_and_every_combination_is_linked(): void
    {
        $product = app(CatalogReader::class)->find('brassiere-coton');

        $this->assertSame(['Couleur' => ['Noir', 'Beige'], 'Taille' => ['S', 'M', 'L']], $product['options']);
        $this->assertSame(['Noir', 'S'], $product['variants'][0]['values']);
        $this->assertSame(['Beige', 'L'], $product['variants'][5]['values']);
    }

    public function test_a_branch_without_visible_products_is_hidden(): void
    {
        $this->get('/')->assertSee('Savons');
        DB::table('products')->where('slug', 'savon-karite')->update(['published' => false]);

        $this->get('/')->assertDontSee('Savons')->assertSee('Soins de peau');
        $this->get('/categorie/savons')->assertNotFound();

        DB::table('products')->where('slug', 'beurre-de-karite')->update(['published' => false]);
        $this->get('/')->assertDontSee('Soins de peau');
        $this->get('/categorie/soins-de-peau')->assertNotFound();
    }

    public function test_a_parent_category_lists_its_whole_branch_without_duplicates(): void
    {
        $this->get('/categorie/sous-vetements')->assertOk()
            ->assertSee('Brassière en coton')->assertSee('Boxer homme')->assertSee('3 produits');
        // « Boîtes de rangement » est dans deux sous-catégories de « Maison » : affiché une fois.
        $this->get('/categorie/maison')->assertSee('3 produits');
    }

    public function test_the_breadcrumb_follows_the_main_category(): void
    {
        // Le mélange est dans « Épices » (principale) et « Cuisine ».
        $this->get('/produit/melange-epices-grillades')->assertSee('Dans la même catégorie : Épices');
        $this->get('/categorie/cuisine')->assertSee('Mélange d’épices');
    }

    public function test_search_ignores_accents_and_case_and_escapes_input(): void
    {
        $this->get('/recherche?q=KARITE')->assertSee('Savon au karité')->assertSee('2 produits');
        $this->get('/recherche?q=sous-vetement')->assertSee('3 produits');                 // mot-clé
        $this->get('/recherche?q='.urlencode('<script>alert(1)</script>'))
            ->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('Aucun produit trouvé');
    }

    public function test_like_wildcards_and_sql_fragments_are_searched_literally(): void
    {
        foreach (['%', '_', '\\', "' OR '1'='1", '%%%'] as $query) {
            $this->get('/recherche?q='.urlencode($query))->assertOk()->assertSee('0 produit');
        }
        $this->get('/recherche?q[]=x&tri[]=y')->assertOk()->assertSee('10 produits');
        $this->assertSame(10, DB::table('products')->count());
    }

    public function test_filters_hide_sold_out_products_and_sort_by_price(): void
    {
        $this->get('/recherche')->assertSee('Boîtes de rangement');
        $this->get('/recherche?dispo=1')->assertDontSee('Boîtes de rangement')->assertSee('9 produits');
        $this->get('/recherche?tri=prix-desc')->assertSeeInOrder(['Marmite en inox', 'Savon au karité']);
        $this->get('/recherche?tri=prix-asc')->assertSeeInOrder(['Savon au karité', 'Marmite en inox']);
    }

    public function test_results_are_paginated_and_keep_the_filters(): void
    {
        $this->addProducts(30);

        $this->get('/recherche?q=lot-essai&tri=prix-asc')->assertSee('30 produits')->assertSee('Page 1 sur 2')
            ->assertSee('q=lot-essai&amp;tri=prix-asc&amp;page=2', false);
        $this->get('/recherche?q=lot-essai&page=2')->assertSee('Page 2 sur 2');
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_products(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/recherche')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $before = $count();
        $this->addProducts(14);

        $this->assertSame($before, $count());
        $this->assertLessThan(15, $before);
    }

    public function test_the_product_page_shows_the_selected_variant(): void
    {
        $this->get('/produit/poivre-de-penja')->assertSee('dès 12 unités')->assertSee('60 disponible(s)');
        $this->get('/produit/poivre-de-penja?v='.$this->variantId('poivre-de-penja', '500 g'))->assertSee('Rupture de stock pour ce choix');
        // Une variante d'un autre produit est ignorée.
        $this->get('/produit/poivre-de-penja?v='.$this->variantId('djansang', 'Standard'))->assertOk()->assertSee('60 disponible(s)');
        $this->get('/produit/beurre-de-karite?v='.$this->variantId('beurre-de-karite', '100 ml'))->assertSee('Pas de prix de gros');
    }

    public function test_no_fake_reviews_are_shown_and_a_sold_out_choice_cannot_be_added(): void
    {
        $this->get('/produit/savon-karite')->assertSee('Aucun avis pour l’instant');
        $html = $this->get('/produit/savon-karite?v='.$this->variantId('savon-karite', 'Miel'))->getContent();
        preg_match_all('/<button[^>]*data-ajouter [^>]*>/', $html, $buttons);
        $this->assertCount(2, $buttons[0]);
        foreach ($buttons[0] as $button) {
            $this->assertStringContainsString(' disabled ', $button);
        }
    }

    public function test_a_product_page_hides_the_sections_that_have_nothing_to_show(): void
    {
        $this->get('/produit/djansang')->assertSee('Caractéristiques clés')->assertSee('data-onglet="caracteristiques"', false)
            ->assertSee('data-onglet="description"', false)->assertSee('Recherches similaires');

        $id = $this->productId('djansang');
        DB::table('product_attributes')->where('product_id', $id)->delete();
        DB::table('products')->where('id', $id)->update(['description' => null, 'keywords' => null]);
        DB::table('products')->update(['featured' => false]);

        $this->get('/produit/djansang')->assertOk()->assertDontSee('Caractéristiques')->assertDontSee('data-onglet="description"', false)
            ->assertDontSee('data-panneau="description"', false)->assertDontSee('Recherches similaires')->assertDontSee('Notre sélection')
            ->assertSee('data-onglet="avis"', false);
    }

    public function test_an_empty_catalogue_still_renders(): void
    {
        DB::table('products')->update(['published' => false]);

        $this->get('/')->assertOk();
        $this->get('/recherche')->assertOk()->assertSee('Aucun produit trouvé');
    }

    private function addProducts(int $count): void
    {
        $category = (int) DB::table('categories')->where('slug', 'epices')->value('id');
        for ($i = 1; $i <= $count; $i++) {
            $id = DB::table('products')->insertGetId([
                'primary_category_id' => $category, 'name' => "Article $i", 'slug' => "article-$i",
                'keywords' => 'lot-essai', 'published' => true,
            ]);
            DB::table('category_product')->insert(['category_id' => $category, 'product_id' => $id]);
            DB::table('product_variants')->insert(['product_id' => $id, 'label' => 'Standard', 'price' => 100 + $i, 'stock' => 1]);
        }
    }
}
