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

class ProductPhotoTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('photos', ['url' => '/storage/photos']);
        $this->seedDemoCatalog();
        $this->product = $this->productId('djansang');
        $this->signInAs($this->staffUser('manager'));
    }

    public function test_a_photo_is_rewritten_smaller_in_webp_with_a_thumbnail(): void
    {
        $this->upload([UploadedFile::fake()->image('Photo de vacances.jpg', 3000, 2000)])->assertSessionHas('succes', 'Photo ajoutée.');

        $image = DB::table('product_images')->first();
        $this->assertSame([1200, 800], [(int) $image->width, (int) $image->height]);
        // Le nom choisi par la personne n'est pas repris.
        $this->assertMatchesRegularExpression("#\A$this->product/[A-Za-z0-9]{40}\z#", $image->path);
        $this->assertSame([1200, 800, IMAGETYPE_WEBP], $this->dimensions("$image->path.webp"));
        $this->assertSame([400, 267, IMAGETYPE_WEBP], $this->dimensions("$image->path-mini.webp"));
        $this->assertCount(2, Storage::disk('photos')->allFiles());
        $this->assertDatabaseHas('audit_logs', ['action' => 'product_photos_added', 'subject_id' => $this->product]);
    }

    public function test_a_small_photo_is_never_enlarged_and_png_and_webp_are_accepted(): void
    {
        $this->upload([UploadedFile::fake()->image('a.png', 300, 240), UploadedFile::fake()->image('b.webp', 250, 400)])
            ->assertSessionHas('succes', 'Photos ajoutées.');

        $this->assertSame([[300, 240], [250, 400]], DB::table('product_images')->orderBy('position')->get()
            ->map(fn ($i) => [(int) $i->width, (int) $i->height])->all());
    }

    public function test_a_sideways_phone_photo_is_straightened_and_hidden_information_removed(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('Extension « exif » absente.');
        }
        // 600 × 400 avec l'indication « tourner d'un quart de tour », comme un téléphone tenu debout.
        $jpeg = $this->jpegWithExif(600, 400, orientation: 6, hidden: 'LIEU-SECRET-3.848,11.502');
        $this->assertStringContainsString('LIEU-SECRET', $jpeg);

        $this->upload([UploadedFile::fake()->createWithContent('telephone.jpg', $jpeg)])->assertSessionHas('succes');

        $image = DB::table('product_images')->first();
        $this->assertSame([400, 600], [(int) $image->width, (int) $image->height]);
        foreach (["$image->path.webp", "$image->path-mini.webp"] as $file) {
            $this->assertStringNotContainsString('LIEU-SECRET', Storage::disk('photos')->get($file));
            $this->assertStringNotContainsString('Exif', Storage::disk('photos')->get($file));
        }
    }

    public function test_one_bad_file_cancels_the_whole_upload(): void
    {
        $good = fn () => UploadedFile::fake()->image('bonne.jpg', 800, 800);
        $bad = [
            'faux.jpg' => UploadedFile::fake()->createWithContent('faux.jpg', '<?php echo 1; ?>'),
            'dessin.svg' => UploadedFile::fake()->createWithContent('dessin.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
            'anime.gif' => UploadedFile::fake()->image('anime.gif', 800, 800),
            'tronquee.jpg' => UploadedFile::fake()->createWithContent('tronquee.jpg', substr($this->jpegWithExif(800, 800), 0, 60)),
            'minuscule.jpg' => UploadedFile::fake()->image('minuscule.jpg', 100, 900),
            'lourde.jpg' => UploadedFile::fake()->image('lourde.jpg', 800, 800)->size(10241),
        ];

        foreach ($bad as $name => $file) {
            $this->upload([$good(), $file])->assertSessionHasErrors('photos');
            $this->assertDatabaseCount('product_images', 0);
            $this->assertSame([], Storage::disk('photos')->allFiles(), $name);
        }
        $this->upload([])->assertSessionHasErrors('photos');
        $this->post("/equipe/produits/$this->product/photos", ['photos' => 'texte'])->assertSessionHasErrors('photos');
    }

    public function test_a_photo_with_too_many_pixels_is_refused_before_being_opened(): void
    {
        config(['shop.photos.max_pixels' => 500000]);

        $this->upload([UploadedFile::fake()->image('geante.jpg', 1000, 600)])->assertSessionHasErrors('photos');

        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_eight_photos_at_most(): void
    {
        $batch = fn (int $n) => array_map(fn (int $i) => UploadedFile::fake()->image("$i.jpg", 300, 300), range(1, $n));

        $this->upload($batch(9))->assertSessionHasErrors('photos');
        $this->upload($batch(6))->assertSessionHas('succes');
        $this->upload($batch(3))->assertSessionHasErrors('photos');
        $this->assertDatabaseCount('product_images', 6);
        $this->assertCount(12, Storage::disk('photos')->allFiles());
        $this->upload($batch(2))->assertSessionHas('succes');
        $this->get("/equipe/produits/$this->product")->assertSee('8 sur 8')->assertDontSee('Envoyer les photos');
    }

    public function test_the_main_photo_can_be_changed_and_a_photo_removed_with_its_files(): void
    {
        $this->upload(array_map(fn () => UploadedFile::fake()->image('p.jpg', 300, 300), range(1, 3)));
        [$first, $second, $third] = $this->ids();

        $this->put("/equipe/produits/$this->product/photos/$third/principale")->assertSessionHas('succes');
        $this->assertSame([$third, $first, $second], $this->ids());

        $path = DB::table('product_images')->where('id', $third)->value('path');
        $this->delete("/equipe/produits/$this->product/photos/$third")->assertSessionHas('succes');

        $this->assertSame([$first, $second], $this->ids());
        Storage::disk('photos')->assertMissing(["$path.webp", "$path-mini.webp"]);
        $this->assertCount(4, Storage::disk('photos')->allFiles());
    }

    public function test_a_photo_of_another_product_cannot_be_touched_through_this_one(): void
    {
        $this->upload([UploadedFile::fake()->image('p.jpg', 300, 300)]);
        [$photo] = $this->ids();
        $other = $this->productId('savon-karite');

        $this->delete("/equipe/produits/$other/photos/$photo")->assertSessionHasErrors('photos');
        $this->put("/equipe/produits/$other/photos/$photo/principale")->assertSessionHasErrors('photos');

        $this->assertDatabaseCount('product_images', 1);
        $this->assertCount(2, Storage::disk('photos')->allFiles());
    }

    public function test_only_owner_and_manager_can_manage_photos(): void
    {
        $this->upload([UploadedFile::fake()->image('p.jpg', 300, 300)]);
        [$photo] = $this->ids();
        $others = [
            [$this->staffUser('preparer'), Identity::PASSWORD], [$this->staffUser('courier'), Identity::PASSWORD],
            [User::factory()->create()->refresh(), Identity::GOOGLE], [$this->staffUser('owner'), Identity::GOOGLE],
        ];

        foreach ($others as [$user, $provider]) {
            $this->signInAs($user, $provider);
            $this->upload([UploadedFile::fake()->image('p.jpg', 300, 300)])->assertForbidden();
            $this->delete("/equipe/produits/$this->product/photos/$photo")->assertForbidden();
            $this->put("/equipe/produits/$this->product/photos/$photo/principale")->assertForbidden();
        }

        $this->assertDatabaseCount('product_images', 1);
        $this->assertCount(2, Storage::disk('photos')->allFiles());
    }

    public function test_the_shop_and_the_cart_show_the_photos_with_relative_addresses(): void
    {
        $this->get('/produit/djansang')->assertSee('Image fictive');
        $this->upload([UploadedFile::fake()->image('a.jpg', 600, 600), UploadedFile::fake()->image('b.jpg', 600, 600)]);
        $paths = DB::table('product_images')->orderBy('position')->pluck('path');

        $this->get('/produit/djansang')->assertOk()
            ->assertSee("src=\"/storage/photos/{$paths[0]}.webp\"", false)
            ->assertSee("href=\"/storage/photos/{$paths[1]}.webp\"", false)
            ->assertSee('data-vignette', false);
        $this->get('/recherche?q=djansang')->assertSee("src=\"/storage/photos/{$paths[0]}-mini.webp\"", false);
        $this->get('/equipe/produits?q=Djansang')->assertSee("/storage/photos/{$paths[0]}-mini.webp", false);

        $this->postJson('/panier/devis', ['items' => [['p' => 'djansang', 'v' => $this->variantId('djansang', 'Standard'), 'q' => 1]]])
            ->assertJsonPath('lines.0.image', "/storage/photos/{$paths[0]}-mini.webp");
    }

    public function test_an_upload_larger_than_the_server_accepts_is_explained(): void
    {
        $response = $this->call('POST', "/equipe/produits/$this->product/photos", server: ['CONTENT_LENGTH' => (string) (2 * 1024 ** 3)]);

        $response->assertStatus(413)->assertSee('Envoi trop lourd');
        $this->assertDatabaseCount('product_images', 0);
    }

    private function upload(array $files): TestResponse
    {
        return $this->post("/equipe/produits/$this->product/photos", ['photos' => $files]);
    }

    /** @return list<int> dans l'ordre d'affichage */
    private function ids(): array
    {
        return DB::table('product_images')->where('product_id', $this->product)->orderBy('position')->orderBy('id')->pluck('id')->all();
    }

    /** @return array{int, int, int} largeur, hauteur, type */
    private function dimensions(string $file): array
    {
        $info = getimagesizefromstring(Storage::disk('photos')->get($file));

        return [$info[0], $info[1], $info[2]];
    }

    /** JPEG portant un bloc EXIF : une orientation et un texte « caché ». */
    private function jpegWithExif(int $width, int $height, int $orientation = 1, string $hidden = 'x'): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 80, 40));
        ob_start();
        imagejpeg($image, null, 90);
        $jpeg = (string) ob_get_clean();

        $text = $hidden."\0";
        // En-tête TIFF, deux entrées : orientation (0x0112) et description (0x010E).
        $offset = 8 + 2 + 2 * 12 + 4;
        $tiff = 'II'.pack('vV', 42, 8).pack('v', 2)
            .pack('vvV', 0x010E, 2, strlen($text)).pack('V', $offset)
            .pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            .pack('V', 0).$text;
        $payload = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
    }
}
