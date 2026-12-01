<?php

namespace Tests\Feature;

use App\Domain\Catalog\ProductVideo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Vidéo d'un produit et bannières de l'accueil. Les fichiers sont fabriqués par le test. */
class VideoAndBannerTest extends TestCase
{
    use ActsAsStaff, MakesShopData, RefreshDatabase;

    private int $product;

    private string $slug;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('photos', ['url' => '/storage/photos']);
        $variant = $this->makeVariant();
        $row = DB::table('products')->join('product_variants', 'product_id', '=', 'products.id')->where('product_variants.id', $variant)->first(['products.id', 'slug']);
        [$this->product, $this->slug] = [(int) $row->id, $row->slug];
        $this->owner = $this->staffUser('owner');
        $this->signInAs($this->owner);
    }

    public function test_the_reader_finds_the_length_and_the_codec_of_a_real_video(): void
    {
        $facts = ProductVideo::inspect(public_path('guide/guide-achat.mp4'));

        $this->assertTrue($facts['h264']);
        $this->assertGreaterThan(60, $facts['seconds']);
        $this->assertNull(ProductVideo::inspect(__FILE__));
    }

    public function test_a_valid_video_is_added_served_and_removed(): void
    {
        $url = "/equipe/produits/$this->product/video";

        $this->post($url, ['video' => $this->mp4(30), 'poster' => UploadedFile::fake()->image('apercu.jpg', 800, 450)])->assertSessionHas('succes');

        $product = DB::table('products')->find($this->product);
        Storage::disk('photos')->assertExists([$product->video_path, $product->video_poster_path]);
        $this->get("/produit/$this->slug")->assertSee('<video controls preload="none"', false)->assertDontSee('autoplay', false);
        $this->get("/produit/$this->slug/video")->assertOk()->assertHeader('Content-Type', 'video/mp4');

        // Produit retiré de la vente : la vidéo disparaît avec lui.
        DB::table('products')->where('id', $this->product)->update(['published' => false]);
        $this->get("/produit/$this->slug/video")->assertNotFound();

        $this->delete($url)->assertSessionHas('succes');
        Storage::disk('photos')->assertMissing([$product->video_path, $product->video_poster_path]);
    }

    public function test_wrong_videos_are_refused_and_leave_nothing(): void
    {
        $url = "/equipe/produits/$this->product/video";
        $poster = fn () => UploadedFile::fake()->image('apercu.jpg', 800, 450);

        foreach ([$this->mp4(61), $this->mp4(10, 'hvc1'), UploadedFile::fake()->createWithContent('faux.mp4', 'pas une vidéo du tout')] as $video) {
            $this->post($url, ['video' => $video, 'poster' => $poster()])->assertSessionHasErrors(['video']);
        }
        $this->post($url, ['video' => $this->mp4(10), 'poster' => UploadedFile::fake()->createWithContent('x.jpg', 'pas une image')])->assertSessionHasErrors(['poster']);
        $this->post($url, [])->assertSessionHasErrors(['video']);
        $this->assertSame([], Storage::disk('photos')->allFiles());

        $this->signInAs($this->staffUser('preparer'));
        $this->post($url, ['video' => $this->mp4(10), 'poster' => $poster()])->assertForbidden();
    }

    public function test_banners_show_only_in_their_dates_and_only_link_inside_the_shop(): void
    {
        $this->get('/')->assertDontSee('À la une');
        $form = fn (array $changes = []) => $changes + ['image' => UploadedFile::fake()->image('b.jpg', 1600, 600), 'alt' => 'Bannière inventée', 'title' => 'Titre inventé', 'link' => '/recherche?q=sel', 'position' => '1', 'starts_on' => '', 'ends_on' => ''];

        foreach (['https://example.test', '//example.test', '/\\example.test', 'javascript:alert(1)'] as $bad) {
            $this->post('/equipe/bannieres', $form(['link' => $bad]))->assertSessionHasErrors(['link']);
        }
        $this->post('/equipe/bannieres', $form(['alt' => ' ']))->assertSessionHasErrors(['alt']);
        $this->post('/equipe/bannieres', $form())->assertSessionHas('succes');
        $this->post('/equipe/bannieres', $form(['alt' => 'Plus tard', 'title' => '', 'starts_on' => now()->addDays(3)->format('Y-m-d')]))->assertSessionHas('succes');

        $this->get('/')->assertSee('Bannière inventée')->assertSee('Titre inventé')->assertSee('href="/recherche?q=sel"', false)->assertDontSee('Plus tard');
        $id = DB::table('banners')->where('alt', 'Bannière inventée')->value('id');
        $this->put("/equipe/bannieres/$id", ['active' => '0'])->assertSessionHas('succes');
        $this->get('/')->assertDontSee('Bannière inventée');

        $path = DB::table('banners')->where('id', $id)->value('image_path');
        $this->delete("/equipe/bannieres/$id")->assertSessionHasErrors(['confirm']);
        $this->delete("/equipe/bannieres/$id", ['confirm' => '1'])->assertSessionHas('succes');
        Storage::disk('photos')->assertMissing($path);

        $this->signInAs($this->staffUser('courier'));
        $this->get('/equipe/bannieres')->assertForbidden();
    }

    /** Un MP4 minimal : en-tête, puis la durée et le nom du codec. */
    private function mp4(int $seconds, string $codec = 'avc1'): UploadedFile
    {
        $box = fn (string $type, string $content) => pack('N', 8 + strlen($content)).$type.$content;
        $mvhd = $box('mvhd', pack('N5', 0, 0, 0, 1000, $seconds * 1000).str_repeat("\0", 80));

        return UploadedFile::fake()->createWithContent('essai.mp4', $box('ftyp', 'isom'.pack('N', 0).'isom').$box('moov', $mvhd.$box('stsd', pack('N2', 0, 1).$box($codec, str_repeat("\0", 20)))).$box('mdat', 'x'));
    }
}
