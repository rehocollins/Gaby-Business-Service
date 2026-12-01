<?php

namespace Tests\Feature;

use App\Domain\Orders\OrderMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** Français et anglais : le texte français est la clé, lang/en.json donne l'anglais. Aucun service en ligne. */
class TranslationTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase, UsesDemoCatalog;

    /** Mots qu'une page cliente en anglais ne doit plus montrer (hors catalogue et textes saisis par la boutique). */
    private const FRENCH = ['Panier', 'Rechercher', 'Ajouter', 'Livraison', 'Commande', 'Connexion', 'Voir ', 'Choisissez', 'Paiement', 'Retrait', 'Comment acheter', 'Accueil', 'Quantité', 'Aucun'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_every_text_marked_for_translation_has_its_english_version(): void
    {
        $english = File::json(lang_path('en.json'));
        $missing = [];
        $files = Finder::create()->files()->in([resource_path('views'), resource_path('js'), app_path()])->name(['*.php', '*.js']);
        foreach ($files as $file) {
            // __('…') en PHP et Blade, t('…') en JavaScript, avec une chaîne écrite en toutes lettres.
            $pattern = $file->getExtension() === 'js' ? "/(?<![\\w.])t\\('((?:[^'\\\\]|\\\\.)*)'/" : "/__\\('((?:[^'\\\\]|\\\\.)*)'/";
            preg_match_all($pattern, $file->getContents(), $found);
            foreach ($found[1] as $key) {
                $key = stripslashes($key);
                if (! array_key_exists($key, $english)) {
                    $missing[] = $file->getRelativePathname().' : '.$key;
                }
            }
        }
        foreach (File::json(resource_path('guide/etapes.json')) as $step) {
            foreach ([$step['titre'], $step['texte']] as $key) {
                if (! array_key_exists($key, $english)) {
                    $missing[] = "guide : $key";
                }
            }
        }

        $this->assertSame([], $missing);
        $this->assertNotContains('', array_map('trim', $english));
        // Un texte traduit est échappé à l'affichage : écrit « &amp; », il apparaîtrait tel quel à l'écran.
        $this->assertDoesNotMatchRegularExpression('/&(amp|lt|gt|quot);/', implode(' ', [...array_keys($english), ...$english]));
    }

    /** Les refus et confirmations fixes sont traduits au moment de l'affichage : ils doivent aussi exister en anglais. */
    public function test_every_fixed_message_shown_to_people_has_its_english_version(): void
    {
        $english = File::json(lang_path('en.json'));
        $pattern = "/(?:new CatalogRefused\\(|(?:private|public) const [A-Z_]+ = |OrderActionRefused::[A-Z_]+ => |->(?:attempt|act)\\([^;]*?,\\s*)'((?:[^'\\\\]|\\\\.)*[ ’][^'\\\\]*)'/s";
        $missing = [];
        $seen = 0;
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            preg_match_all($pattern, $file->getContents(), $found);
            foreach ($found[1] as $key) {
                $key = stripslashes($key);
                if (str_starts_with($key, '/') || str_starts_with($file->getRelativePathname(), 'Console')) {
                    continue;
                }
                $seen++;
                if (! array_key_exists($key, $english)) {
                    $missing[] = $file->getRelativePathname().' : '.$key;
                }
            }
        }

        $this->assertGreaterThan(40, $seen);
        $this->assertSame([], $missing);
    }

    public function test_each_translation_keeps_the_same_blanks_to_fill(): void
    {
        foreach (File::json(lang_path('en.json')) as $french => $english) {
            preg_match_all('/(?<![\w\\\\]):[a-z]+\b/', $french, $a);
            preg_match_all('/(?<![\w\\\\]):[a-z]+\b/', $english, $b);
            $this->assertEqualsCanonicalizing(array_unique($a[0]), array_unique($b[0]), $french);
        }
    }

    public function test_french_is_the_default_and_the_choice_is_remembered_without_leaving_the_site(): void
    {
        $this->get('/')->assertSee('<html lang="fr">', false)->assertSee('Rechercher')->assertDontSee('id="traductions"', false);

        $this->from('/panier')->get('/langue/en')->assertRedirect('/panier')->assertCookie('langue', 'en');
        $this->from('https://autre-site.example.test/x')->get('/langue/en')->assertRedirect('/');
        $this->get('/langue/de')->assertNotFound();

        $this->withCookie('langue', 'en')->get('/')->assertSee('<html lang="en">', false)->assertSee('Search')->assertSee('id="traductions"', false);
        $this->withCookie('langue', 'n-importe-quoi')->get('/')->assertSee('<html lang="fr">', false);
    }

    public function test_customer_pages_show_no_french_interface_text_in_english(): void
    {
        foreach (['/', '/recherche', '/panier', '/commande', '/comment-acheter', '/connexion', '/produit/poivre-de-penja', '/categorie/epices'] as $page) {
            $html = $this->withCookie('langue', 'en')->get($page)->assertOk()->getContent();
            // Texte visible et textes lus par un lecteur d'écran ; sans le dictionnaire, les liens ni les styles.
            $html = preg_replace('#<(script|style)\b.*?</\1>#s', ' ', $html);
            preg_match_all('/\b(?:alt|title|placeholder|aria-label)="([^"]*)"/', $html, $attributes);
            $text = strip_tags($html).' '.implode(' ', $attributes[1]);

            foreach (self::FRENCH as $word) {
                $this->assertStringNotContainsString($word, $text, "$page contient « $word »");
            }
        }
    }

    public function test_team_pages_show_no_french_interface_text_in_english(): void
    {
        $this->signInAs($this->staffUser('owner'));
        $product = (int) DB::table('products')->where('slug', 'poivre-de-penja')->value('id');
        $variant = $this->variantId('poivre-de-penja', '100 g');
        $category = (int) DB::table('categories')->value('id');
        $order = $this->makeOrder();
        $pages = [
            '/equipe', '/equipe/commandes', "/equipe/commandes/$order", '/equipe/produits', '/equipe/produits/nouveau', "/equipe/produits/$product",
            "/equipe/produits/$product/partager", '/equipe/stock', "/equipe/stock/$variant", '/equipe/categories', "/equipe/categories/$category",
            '/equipe/livraison', '/equipe/demande', '/equipe/pages', '/equipe/pages/confidentialite', '/equipe/reglages',
        ];
        // Mots propres à l'interface, absents du catalogue d'essai et des textes destinés aux clients.
        $words = ['Enregistrer', 'Ajouter', 'Modifier', 'Annuler', 'Télécharger', 'Supprimer', 'Choisir', 'Commandes', 'Réglages', 'Aucun', 'Livreur', 'Publier', 'Voir ', 'Frais de', 'Prix de gros', 'Retirer'];

        foreach ($pages as $page) {
            $html = $this->withCookie('langue', 'en')->get($page)->assertOk()->getContent();
            $html = preg_replace('#<(script|style|textarea)\b.*?</\1>#s', ' ', $html);
            $html = preg_replace('/\sdata-affiche="[^"]*"/', '', $html); // l'affiche des clients reste en français
            preg_match_all('/\b(?:alt|title|placeholder|aria-label)="([^"]*)"/', $html, $attributes);
            $text = strip_tags($html).' '.implode(' ', $attributes[1]);

            foreach ($words as $word) {
                $this->assertStringNotContainsString($word, $text, "$page contient « $word »");
            }
        }
    }

    public function test_team_messages_are_translated_when_shown(): void
    {
        $this->signInAs($this->staffUser('owner'));

        $this->withCookie('langue', 'en')->put('/equipe/reglages/paiement', ['methods' => []])
            ->assertSessionHasErrors(['methods' => 'Tick at least one payment method.']);
        $this->withCookie('langue', 'en')->put('/equipe/reglages/paiement', ['methods' => ['cash']])
            ->assertSessionHas('succes', 'Payment methods saved: they are announced to customers.');
        $this->withCookie('langue', 'en')->post('/equipe/livraison/zones', ['name' => 'Z', 'fee' => 'x', 'neighborhoods' => 'q'])
            ->assertSessionHasErrors(['fee' => 'The “delivery fee” field must be a positive whole number.']);
    }

    public function test_refusals_follow_the_customer_but_what_the_shop_reads_stays_french(): void
    {
        $order = [
            'request_id' => (string) Str::uuid(), 'items' => [['p' => 'poivre-de-penja', 'v' => $this->variantId('poivre-de-penja', '100 g'), 'q' => 1]],
            'fulfillment_method' => 'delivery', 'delivery_zone_id' => $this->zoneId('A'), 'expected_total' => 3500,
            'contact' => 'essai@example.test', 'first_name' => 'Prénom', 'last_name' => 'Inventé', 'whatsapp_phone' => '600000000',
            'city' => 'Yaoundé', 'neighborhood' => 'Quartier inventé', 'landmark' => 'Repère inventé', 'payment_choice' => 'on_delivery',
        ];
        $this->withCredentials()->withCookie('langue', 'en')->postJson('/commande', ['first_name' => ''] + $order)
            ->assertStatus(422)->assertJsonValidationErrors(['first_name' => 'This field is required.']);

        $url = $this->withCredentials()->withCookie('langue', 'en')->postJson('/commande', $order)->assertOk()->json('redirect');
        $saved = DB::table('orders')->sole();
        $items = DB::table('order_items')->get();

        $this->withCookie('langue', 'en')->get($url)->assertSee('Order recorded')->assertSee('Awaiting confirmation')
            ->assertSee('Livraison à domicile (Yaoundé, Quartier inventé)'); // le message envoyé à la boutique
        app()->setLocale('en');
        $this->assertStringContainsString('Paiement : à la livraison', OrderMessage::fromCustomer($saved, $items));
        $this->assertStringContainsString('Livraison : Quartier inventé', OrderMessage::toShop($saved, $items, 'https://exemple.test'));
        $this->assertSame('en', app()->getLocale());
    }
}
