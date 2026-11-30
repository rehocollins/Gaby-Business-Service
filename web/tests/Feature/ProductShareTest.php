<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

class ProductShareTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    private int $product;

    private int $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('photos', ['url' => '/storage/photos']);
        $this->seedDemoCatalog();
        $this->product = $this->productId('djansang');
        $this->variant = $this->variantId('djansang', 'Standard');
        DB::table('products')->where('id', $this->product)->update(['name' => 'Djansang entier', 'description' => "Ligne une.\r\nLigne deux."]);
        DB::table('product_attributes')->where('product_id', $this->product)->delete();
        DB::table('product_attributes')->insert(['product_id' => $this->product, 'name' => 'Poids', 'value' => '100 g', 'highlighted' => true, 'position' => 1]);
        $this->setVariant(['price' => 2500, 'wholesale_price' => 2000, 'min_wholesale_qty' => 10, 'stock' => 20]);
        $this->signInAs($this->staffUser('owner'));
    }

    public function test_the_text_gathers_name_details_prices_and_quantity(): void
    {
        $this->assertSame(
            "Djansang entier\n\nLigne une.\nLigne deux.\n\n• Poids : 100 g\n\n"
            ."Prix à l’unité : 2 500 FCFA\nPrix de gros : 2 000 FCFA l’unité, à partir de 10\nQuantité disponible : 20\n\n"
            .'Livraison à Yaoundé.',
            $this->text($this->share()),
        );
    }

    public function test_parts_can_be_left_out(): void
    {
        $this->assertSame("Djansang entier\n\nPrix à l’unité : 2 500 FCFA\n\nLivraison à Yaoundé.", $this->text($this->share('?choix=1&contenu[]=prix&contenu[]=inconnu')));
        // Tout décoché : il reste le nom.
        $this->assertSame("Djansang entier\n\nLivraison à Yaoundé.", $this->text($this->share('?choix=1')));
        $this->share('?choix=1&contenu=texte')->assertOk();
        $this->share('?choix=1&contenu[0][a]=1')->assertOk();
    }

    public function test_without_a_wholesale_price_or_stock_the_text_says_only_what_is_true(): void
    {
        $this->setVariant(['wholesale_price' => null, 'min_wholesale_qty' => null, 'stock' => 0]);

        $response = $this->share()->assertSee('Aucun prix de gros n’est enregistré');

        $text = $this->text($response);
        $this->assertStringNotContainsString('gros', $text);
        $this->assertStringContainsString('En rupture de stock pour le moment', $text);
        $this->assertStringNotContainsString('Quantité disponible', $text);
    }

    public function test_each_variant_on_sale_is_named_and_the_others_are_left_out(): void
    {
        $copy = (array) DB::table('product_variants')->find($this->variant);
        unset($copy['id']);
        foreach ([['250 g', 5000, true], ['1 kg retiré', 18000, false]] as [$label, $price, $active]) {
            DB::table('product_variants')->insert(array_merge($copy, ['label' => $label, 'price' => $price, 'active' => $active, 'sku' => null]));
        }

        $text = $this->text($this->share());

        $this->assertStringContainsString("▸ Standard\nPrix à l’unité : 2 500 FCFA", $text);
        $this->assertStringContainsString("▸ 250 g\nPrix à l’unité : 5 000 FCFA", $text);
        $this->assertStringNotContainsString('retiré', $text);
        $this->assertStringNotContainsString('18 000', $text);
    }

    public function test_the_page_offers_the_four_networks_and_warns_about_a_hidden_product(): void
    {
        $response = $this->share()->assertOk()
            ->assertSee(['WhatsApp', 'Facebook', 'Instagram', 'TikTok'])
            ->assertSee('Rien n’est publié à votre place')
            ->assertSee('https://wa.me/?text=Djansang%20entier', false)
            ->assertDontSee('type="password"', false)
            ->assertDontSee('n’est pas publié dans votre boutique');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        DB::table('products')->where('id', $this->product)->update(['published' => false]);
        $this->share()->assertSee('n’est pas publié dans votre boutique');

        $this->get('/equipe/produits')->assertSee("/equipe/produits/$this->product/partager", false);
        $this->get("/equipe/produits/$this->product")->assertSee("/equipe/produits/$this->product/partager", false);
    }

    public function test_the_text_cannot_break_out_of_the_page(): void
    {
        DB::table('products')->where('id', $this->product)->update(['description' => '</textarea><script>alert(1)</script>']);

        $this->share()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_photos_are_served_as_jpeg_only_for_their_own_product(): void
    {
        $this->post("/equipe/produits/$this->product/photos", ['photos' => [UploadedFile::fake()->image('a.png', 900, 700)]])->assertSessionHas('succes');
        $photo = (int) DB::table('product_images')->value('id');
        $url = "/equipe/produits/$this->product/photos/$photo/jpeg";

        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $info = getimagesizefromstring($response->getContent());
        $this->assertSame([900, 700, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
        $this->assertSame('attachment; filename="djansang-1.jpg"', $response->headers->get('Content-Disposition'));
        $this->share()->assertSee($url, false);

        $other = $this->productId('savon-karite');
        $this->get("/equipe/produits/$other/photos/$photo/jpeg")->assertNotFound();
        $this->get("/equipe/produits/$this->product/photos/999999/jpeg")->assertNotFound();
        Storage::disk('photos')->delete(DB::table('product_images')->value('path').'.webp');
        $this->get($url)->assertNotFound();
        $this->get('/equipe/produits/999999/partager')->assertNotFound();
    }

    public function test_only_owner_and_manager_can_prepare_a_share(): void
    {
        $this->signInAs($this->staffUser('manager'));
        $this->share()->assertOk();

        $others = [
            [$this->staffUser('preparer'), Identity::PASSWORD], [$this->staffUser('courier'), Identity::PASSWORD],
            [User::factory()->create()->refresh(), Identity::GOOGLE], [$this->staffUser('owner'), Identity::GOOGLE],
        ];
        foreach ($others as [$user, $provider]) {
            $this->signInAs($user, $provider);
            $this->share()->assertForbidden();
            $this->get("/equipe/produits/$this->product/photos/1/jpeg")->assertForbidden();
        }
    }

    private function share(string $query = ''): TestResponse
    {
        return $this->get("/equipe/produits/$this->product/partager$query");
    }

    private function text(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('#<textarea id="texte-partage"[^>]*>(.*?)</textarea>#s', $response->getContent(), $found));

        return html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5);
    }

    private function setVariant(array $values): void
    {
        DB::table('product_variants')->where('id', $this->variant)->update($values);
    }
}
