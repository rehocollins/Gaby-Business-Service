<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Auth\SignIn;
use App\Domain\Auth\SignInRefused;
use App\Domain\Catalog\ImportProducts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Import de produits, duplication, comptes désactivés et journal. Toutes les données sont inventées. */
class ImportAndAccountsTest extends TestCase
{
    use ActsAsStaff, MakesShopData, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->staffUser('owner');
        $parent = DB::table('categories')->insertGetId(['name' => 'Épices', 'slug' => 'epices']);
        DB::table('categories')->insert(['name' => 'Mélanges', 'slug' => 'melanges', 'parent_id' => $parent]);
    }

    public function test_the_preview_writes_nothing_then_valid_lines_are_imported_once(): void
    {
        $this->signInAs($this->staffUser('manager'));
        $csv = $this->csv([
            ['REF-1', 'SKU-100', 'Poivre inventé', 'Description', 'poivre', 'Épices | Épices > Mélanges', 'Poids', '100 g', '2 500', '2000', '12', '8'],
            ['REF-1', 'SKU-250', 'Poivre inventé', '', '', 'Épices', 'Poids', '250 g', '5000', '', '', '0'],
            ['REF-1', 'SKU-ERR', 'Poivre inventé', '', '', 'Épices', 'Taille', 'XL', '5000', '', '', ''],
            ['REF-2', 'SKU-X', '=HYPERLINK("http://example.test")', '', '', 'Inconnue', '', '', '1000', '', '', ''],
            ['REF-3', 'SKU-Y', 'Sel inventé', '', '', 'Épices', '', '', 'cher', '', '', ''],
        ]);

        $url = $this->post('/equipe/produits/importer', ['fichier' => UploadedFile::fake()->createWithContent('produits.csv', $csv)])
            ->assertSessionHas('succes')->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('rien n’est encore enregistré')->assertSee('Nouveaux produits : 1')->assertSee('Variantes créées : 2')
            ->assertSee('Lignes refusées : 3')->assertSee('Catégorie inconnue : Inconnue.')->assertSee('REF-1');
        $this->assertDatabaseCount('products', 0);

        $this->post($url)->assertSessionHas('succes');
        $this->post($url)->assertSessionHas('succes'); // double appui

        $product = DB::table('products')->sole();
        $this->assertSame(['REF-1', 0, 'Poivre inventé'], [$product->reference, (int) $product->published, $product->name]);
        $this->assertSame([['SKU-100', '100 g', 2500, 2000, 8], ['SKU-250', '250 g', 5000, null, 0]],
            DB::table('product_variants')->orderBy('id')->get()->map(fn ($v) => [$v->sku, $v->label, (int) $v->price, $v->wholesale_price === null ? null : (int) $v->wholesale_price, (int) $v->stock])->all());
        $this->assertDatabaseCount('category_product', 2);
        $this->assertSame(1, DB::table('stock_movements')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'products_imported')->count());

        $errors = $this->get("$url/erreurs")->assertOk()->assertDownload()->getContent();
        $this->assertStringContainsString("'=HYPERLINK", $errors); // jamais exécuté par un tableur
        $this->assertStringContainsString('motif', $errors);
    }

    public function test_a_second_import_updates_prices_and_texts_but_never_the_stock(): void
    {
        $this->import([['REF-1', 'SKU-100', 'Poivre inventé', 'Ancienne', '', 'Épices', 'Poids', '100 g', '2500', '', '', '8']]);
        $result = $this->import([
            ['REF-1', 'SKU-100', 'Poivre corrigé', '', '', 'Épices', 'Poids', '100 g', '3000', '', '', '50'],
            ['REF-1', 'SKU-500', 'Poivre corrigé', '', '', 'Épices', 'Poids', '500 g', '9000', '', '', '2'],
            ['REF-9', 'SKU-100', 'Vol de référence', '', '', 'Épices', '', '', '1', '', '', ''],
        ]);

        $this->assertSame([0, 1, 1, 1], [$result['products'], $result['variants'], $result['updated'], count($result['errors'])]);
        $this->assertSame(['Poivre corrigé', 'Ancienne'], [DB::table('products')->value('name'), DB::table('products')->value('description')]);
        $this->assertSame([[3000, 8], [9000, 2]], DB::table('product_variants')->orderBy('id')->get()->map(fn ($v) => [(int) $v->price, (int) $v->stock])->all());
    }

    public function test_excel_files_in_windows_encoding_are_read_and_wrong_files_refused(): void
    {
        $this->signInAs($this->owner);
        $csv = "reference_produit,sku,nom,categories,prix_detail\r\nREF-W,SKU-W,\"Thé à la menthe\",Épices,700\r\n";
        $result = $this->import(null, mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'));
        $this->assertSame(1, $result['products']);
        $this->assertSame('Thé à la menthe', DB::table('products')->value('name'));

        foreach (["PK\x03\x04\x00xlsx", "nom;prix\nA;1\n", implode(';', ImportProducts::COLUMNS)."\n"] as $wrong) {
            $this->post('/equipe/produits/importer', ['fichier' => UploadedFile::fake()->createWithContent('x.csv', $wrong)])->assertSessionHasErrors(['fichier']);
        }
        $this->get('/equipe/produits/importer/modele')->assertOk()->assertDownload();

        $this->signInAs($this->staffUser('preparer'));
        $this->get('/equipe/produits/importer')->assertForbidden();
        $this->post('/equipe/produits/importer', [])->assertForbidden();
    }

    public function test_a_copy_has_no_stock_no_reference_and_is_not_published(): void
    {
        $this->import([['REF-1', 'SKU-100', 'Poivre inventé', '', '', 'Épices', 'Poids', '100 g', '2500', '', '', '8']]);
        DB::table('products')->update(['published' => true]);
        $source = DB::table('products')->value('id');
        $this->signInAs($this->owner);

        $this->post("/equipe/produits/$source/copie")->assertSessionHas('succes');

        $copy = DB::table('products')->where('id', '!=', $source)->sole();
        $this->assertSame(['Poivre inventé (copie)', null, 0], [$copy->name, $copy->reference, (int) $copy->published]);
        $variant = DB::table('product_variants')->where('product_id', $copy->id)->sole();
        $this->assertSame([null, 0, 2500, '100 g'], [$variant->sku, (int) $variant->stock, (int) $variant->price, $variant->label]);
        $this->assertSame(1, DB::table('variant_option_values')->where('variant_id', $variant->id)->count());
    }

    public function test_a_disabled_account_is_shut_out_at_once_and_can_be_restored(): void
    {
        $member = $this->staffUser('manager');
        $member->forceFill(['firebase_uid' => 'uid-membre'])->save();
        DB::table('sessions')->insert(['id' => 'session-essai', 'user_id' => $member->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->signInAs($this->owner);
        $url = "/equipe/reglages/equipe/$member->id/compte";

        $this->put($url, ['compte' => 'desactiver'])->assertSessionHas('succes');
        $this->assertNotNull($member->refresh()->disabled_at);
        $this->assertDatabaseMissing('sessions', ['id' => 'session-essai']);
        $this->get('/equipe/reglages')->assertSee('Comptes désactivés')->assertSee('Réactiver');
        try {
            app(SignIn::class)->handle(new Identity('uid-membre', Identity::PASSWORD, now()->timestamp, 'x@example.test'));
            $this->fail('Un compte désactivé ne doit pas entrer.');
        } catch (SignInRefused $e) {
            $this->assertSame(SignInRefused::ACCOUNT_DISABLED, $e->reason);
        }

        $this->put($url, ['compte' => 'reactiver'])->assertSessionHas('succes');
        $this->assertNull($member->refresh()->disabled_at);
        $this->put("/equipe/reglages/equipe/{$this->owner->id}/compte", ['compte' => 'desactiver'])->assertSessionHasErrors(['member']);
        $this->signInAs($member);
        $this->put($url, ['compte' => 'desactiver'])->assertForbidden();
    }

    public function test_only_the_owner_reads_the_log(): void
    {
        $this->signInAs($this->owner);
        $this->put('/equipe/reglages/annonce', ['announcement' => 'Annonce inventée <b>x</b>', 'announcement_en' => '']);

        $this->get('/equipe/journal')->assertOk()->assertSee('Annonce modifiée')->assertSee($this->owner->name)->assertDontSee('<b>x</b>', false);
        $this->get('/equipe/journal?action=stock_adjusted')->assertSee('Aucune action enregistrée.');
        foreach (['manager', 'preparer', 'courier'] as $role) {
            $this->signInAs($this->staffUser($role));
            $this->get('/equipe/journal')->assertForbidden();
        }
    }

    /** @param  list<list<string>>  $lines  reference, sku, nom, description, mots-clés, catégories, option, valeur, prix, gros, quantité, stock */
    private function csv(array $lines): string
    {
        $header = ['reference_produit', 'sku', 'nom', 'description', 'mots_cles', 'categories', 'option1_nom', 'option1_valeur', 'prix_detail', 'prix_gros', 'quantite_gros', 'stock_initial'];

        return implode("\n", array_map(fn (array $l) => implode(';', array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $l)), [$header, ...$lines]))."\n";
    }

    /** @return array<string, mixed> */
    private function import(?array $lines, ?string $content = null): array
    {
        $service = app(ImportProducts::class);
        $id = $service->prepare($this->owner->id, 'essai.csv', $content ?? $this->csv($lines));

        return $service->confirm($this->owner->id, $id);
    }
}
