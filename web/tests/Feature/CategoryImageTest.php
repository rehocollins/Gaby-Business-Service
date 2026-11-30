<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Catalog\CatalogReader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

class CategoryImageTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    /** @var array{id: int, slug: string, name: string} une catégorie de premier niveau visible en boutique */
    private array $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('photos', ['url' => '/storage/photos']);
        $this->seedDemoCatalog();
        $this->category = app(CatalogReader::class)->categoryTree()[0];
        $this->signInAs($this->staffUser('manager'));
    }

    public function test_an_image_is_rewritten_in_two_sizes_and_recorded(): void
    {
        $this->upload(UploadedFile::fake()->image('Mon rayon.jpg', 3000, 1000))
            ->assertSessionHas('succes', 'Image de la catégorie enregistrée.');

        $path = $this->path();
        $this->assertMatchesRegularExpression("#\Acategories/{$this->category['id']}/[A-Za-z0-9]{40}\z#", $path);
        $this->assertSame([1600, 533, IMAGETYPE_WEBP], $this->dimensions("$path.webp"));
        $this->assertSame([800, 267, IMAGETYPE_WEBP], $this->dimensions("$path-mini.webp"));
        $this->assertCount(2, Storage::disk('photos')->allFiles());
        $this->assertDatabaseHas('audit_logs', ['action' => 'category_image_set', 'subject_id' => $this->category['id']]);
    }

    public function test_replacing_or_removing_an_image_erases_the_old_files(): void
    {
        $this->upload(UploadedFile::fake()->image('a.png', 900, 400));
        $first = $this->path();
        $this->upload(UploadedFile::fake()->image('b.webp', 900, 400));
        $second = $this->path();

        $this->assertNotSame($first, $second);
        Storage::disk('photos')->assertMissing(["$first.webp", "$first-mini.webp"]);
        Storage::disk('photos')->assertExists(["$second.webp", "$second-mini.webp"]);

        $this->delete($this->url())->assertSessionHas('succes', 'Image retirée.');

        $this->assertNull($this->path());
        $this->assertSame([], Storage::disk('photos')->allFiles());
        $this->assertDatabaseHas('audit_logs', ['action' => 'category_image_removed', 'subject_id' => $this->category['id']]);
    }

    public function test_a_refused_file_keeps_the_current_image(): void
    {
        $this->upload(UploadedFile::fake()->image('bonne.jpg', 900, 400));
        $path = $this->path();

        $bad = [
            UploadedFile::fake()->createWithContent('faux.jpg', '<?php echo 1; ?>'),
            UploadedFile::fake()->createWithContent('dessin.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
            UploadedFile::fake()->image('minuscule.jpg', 900, 100),
            UploadedFile::fake()->image('lourde.jpg', 900, 400)->size(10241),
        ];
        foreach ($bad as $file) {
            $this->upload($file)->assertSessionHasErrors('image');
        }
        $this->post($this->url())->assertSessionHasErrors('image');
        $this->post($this->url(), ['image' => 'texte'])->assertSessionHasErrors('image');

        $this->assertSame($path, $this->path());
        $this->assertCount(2, Storage::disk('photos')->allFiles());
    }

    public function test_no_file_is_left_for_a_category_that_does_not_exist(): void
    {
        $this->post('/equipe/categories/999999/image', ['image' => UploadedFile::fake()->image('a.jpg', 900, 400)])
            ->assertSessionHasErrors('image');

        $this->assertSame([], Storage::disk('photos')->allFiles());
    }

    public function test_deleting_a_category_erases_its_image_only(): void
    {
        $this->post('/equipe/categories', ['name' => 'Vide', 'parent_id' => ''])->assertSessionHas('succes');
        $empty = (int) DB::table('categories')->where('name', 'Vide')->value('id');
        $this->upload(UploadedFile::fake()->image('a.jpg', 900, 400));
        $this->post("/equipe/categories/$empty/image", ['image' => UploadedFile::fake()->image('b.jpg', 900, 400)])->assertSessionHas('succes');
        $gone = DB::table('categories')->where('id', $empty)->value('image_path');

        // Une suppression refusée ne touche à rien.
        $this->delete("/equipe/categories/$empty")->assertSessionHasErrors('confirm');
        Storage::disk('photos')->assertExists("$gone.webp");

        $this->delete("/equipe/categories/$empty", ['confirm' => '1'])->assertSessionHas('succes');

        Storage::disk('photos')->assertMissing(["$gone.webp", "$gone-mini.webp"]);
        Storage::disk('photos')->assertExists("{$this->path()}.webp");
        $this->assertCount(2, Storage::disk('photos')->allFiles());
    }

    public function test_only_owner_and_manager_can_change_an_image(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 900, 400));
        $path = $this->path();
        $others = [
            [$this->staffUser('preparer'), Identity::PASSWORD], [$this->staffUser('courier'), Identity::PASSWORD],
            [User::factory()->create()->refresh(), Identity::GOOGLE], [$this->staffUser('owner'), Identity::GOOGLE],
        ];

        foreach ($others as [$user, $provider]) {
            $this->signInAs($user, $provider);
            $this->upload(UploadedFile::fake()->image('b.jpg', 900, 400))->assertForbidden();
            $this->delete($this->url())->assertForbidden();
        }

        $this->assertSame($path, $this->path());
        $this->assertCount(2, Storage::disk('photos')->allFiles());
    }

    public function test_the_shop_shows_the_banner_on_the_home_page_and_on_the_category_page(): void
    {
        $page = '/categorie/'.$this->category['slug'];
        $this->get('/')->assertOk()->assertDontSee('/storage/photos/categories/', false);
        $this->get($page)->assertOk()->assertDontSee('/storage/photos/categories/', false);

        $this->upload(UploadedFile::fake()->image('a.jpg', 1600, 600));
        $path = $this->path();

        foreach (['/', $page] as $url) {
            $this->get($url)->assertOk()
                ->assertSee("src=\"/storage/photos/$path.webp\"", false)
                ->assertSee("/storage/photos/$path-mini.webp 800w", false)
                ->assertSee($this->category['name']);
        }
        $this->assertSame(1, substr_count($this->get($page)->getContent(), '<h1'));
        $this->get('/equipe/categories')->assertSee("/storage/photos/$path-mini.webp", false);
        $this->get("/equipe/categories/{$this->category['id']}")->assertSee('Remplacer l’image')->assertSee('Retirer l’image');
    }

    private function url(): string
    {
        return "/equipe/categories/{$this->category['id']}/image";
    }

    private function upload(UploadedFile $file): TestResponse
    {
        return $this->post($this->url(), ['image' => $file]);
    }

    private function path(): ?string
    {
        return DB::table('categories')->where('id', $this->category['id'])->value('image_path');
    }

    /** @return array{int, int, int} largeur, hauteur, type */
    private function dimensions(string $file): array
    {
        $info = getimagesizefromstring(Storage::disk('photos')->get($file));

        return [$info[0], $info[1], $info[2]];
    }
}
