<?php

namespace Tests\Feature;

use App\Preview\DemoCatalog;
use Tests\TestCase;

/** Aperçu des écrans : aucune base de données n'est utilisée. */
class PreviewShopTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_every_page_renders_and_is_flagged_as_a_preview(): void
    {
        $urls = ['/', '/recherche'];
        foreach (DemoCatalog::products() as $product) {
            foreach ($product['variants'] as $variant) {
                $urls[] = "/produit/{$product['slug']}?v={$variant['id']}";
            }
        }
        foreach (['epices', 'soins-de-peau', 'savons', 'sous-vetements', 'femmes', 'brassieres', 'maison'] as $slug) {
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

    public function test_a_parent_category_lists_its_whole_branch_without_duplicates(): void
    {
        $this->get('/categorie/sous-vetements')->assertOk()
            ->assertSee('Brassière en coton')->assertSee('Boxer homme')->assertSee('3 produits');
        // « Boîtes de rangement » est dans deux sous-catégories de « Maison » : affiché une fois.
        $this->get('/categorie/maison')->assertSee('3 produits');
    }

    public function test_search_ignores_accents_and_case_and_escapes_input(): void
    {
        $this->get('/recherche?q=KARITE')->assertSee('Savon au karité')->assertSee('2 produits');
        $this->get('/recherche?q='.urlencode('<script>alert(1)</script>'))
            ->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('Aucun produit trouvé');
    }

    public function test_filters_hide_sold_out_products_and_sort_by_price(): void
    {
        $this->get('/recherche')->assertSee('Boîtes de rangement');
        $this->get('/recherche?dispo=1')->assertDontSee('Boîtes de rangement');
        $this->get('/recherche?tri=prix-desc')->assertSeeInOrder(['Marmite en inox', 'Savon au karité']);
        $this->get('/recherche?tri=prix-asc')->assertSeeInOrder(['Savon au karité', 'Marmite en inox']);
    }

    public function test_the_product_page_shows_the_selected_variant(): void
    {
        $this->get('/produit/poivre-de-penja')->assertSee('dès 12 unités')->assertSee('60 disponible(s)');
        $this->get('/produit/poivre-de-penja?v=3')->assertSee('Rupture de stock pour ce choix');
        $this->get('/produit/poivre-de-penja?v=999')->assertOk()->assertSee('60 disponible(s)');
        $this->get('/produit/beurre-de-karite?v=1')->assertSee('Pas de prix de gros');
    }

    public function test_no_fake_reviews_are_shown_and_a_sold_out_choice_cannot_be_added(): void
    {
        $this->get('/produit/savon-karite')->assertSee('Aucun avis pour l’instant');
        // La variante 2 du savon est épuisée : les boutons d'ajout sont désactivés.
        $html = $this->get('/produit/savon-karite?v=2')->getContent();
        preg_match_all('/<button[^>]*data-ajouter [^>]*>/', $html, $buttons);
        $this->assertCount(2, $buttons[0]);
        foreach ($buttons[0] as $button) {
            $this->assertStringContainsString(' disabled ', $button);
        }
    }
}
