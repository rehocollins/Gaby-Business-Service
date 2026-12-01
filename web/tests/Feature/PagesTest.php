<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Pages\Pages;
use App\Domain\Pages\PageText;
use App\Domain\Settings\PaymentMethods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** Pages de la boutique : brouillon, publication, version des conditions gardée avec la commande. */
class PagesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    private const TERMS = '/equipe/pages/conditions-de-vente';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_a_draft_stays_hidden_until_it_is_published(): void
    {
        $this->signInAs($this->staffUser('owner'));

        $this->put(self::TERMS, ['body' => "## Titre inventé\nTexte secret", 'action' => 'brouillon'])->assertSessionHas('succes');

        $this->get(self::TERMS.'/apercu')->assertOk()->assertSee('<h2>Titre inventé</h2>', false)->assertSee('Aperçu du brouillon');
        $this->get('/pages/conditions-de-vente')->assertNotFound();
        $this->get('/')->assertDontSee('/pages/conditions-de-vente', false);

        $this->put(self::TERMS, ['body' => "## Titre inventé\nTexte public", 'action' => 'publier'])->assertSessionHasErrors(['confirm']);
        $this->put(self::TERMS, ['body' => "## Titre inventé\nTexte public", 'action' => 'publier', 'confirm' => '1'])->assertSessionHas('succes', 'Page publiée.');

        $this->get('/pages/conditions-de-vente')->assertOk()->assertSee('Texte public');
        $this->get('/')->assertSee('/pages/conditions-de-vente', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'page_published']);

        $this->delete(self::TERMS)->assertSessionHas('succes');
        $this->get('/pages/conditions-de-vente')->assertNotFound();
        $this->assertSame(1, DB::table('page_versions')->count()); // la version reste
    }

    public function test_a_text_with_blanks_or_an_empty_page_cannot_be_published(): void
    {
        $this->signInAs($this->staffUser('manager'));

        foreach ([Pages::template(Pages::TERMS), Pages::template(Pages::PRIVACY), 'Délai : [ à décider ]', "   \n "] as $body) {
            $this->put(self::TERMS, ['body' => $body, 'action' => 'publier', 'confirm' => '1'])->assertSessionHasErrors(['body']);
        }

        $this->assertSame(0, DB::table('page_versions')->count());
        $this->get(self::TERMS)->assertOk(); // la page du refus réaffiche la saisie, une seule fois
        $this->get(self::TERMS.'?modele=1')->assertSee('[À COMPLÉTER', false)->assertSee('Partir du modèle');
    }

    public function test_every_page_has_a_text_ready_and_only_unknown_facts_are_left_blank(): void
    {
        $this->signInAs($this->staffUser('owner'));

        foreach (array_keys(Pages::TITLES) as $slug) {
            $text = Pages::template($slug);
            $this->assertNotNull($text, $slug);
            // Le dépôt est public : aucun numéro de téléphone ni adresse e-mail dans ces textes.
            $this->assertDoesNotMatchRegularExpression('/(\d[\s.\-]?){8,}|[\w.+\-]+@[\w\-]+\.\w+/u', $text, $slug);
            if (! in_array($slug, [Pages::TERMS, Pages::PRIVACY], true)) {
                $this->put("/equipe/pages/$slug", ['body' => $text, 'action' => 'publier', 'confirm' => '1'])->assertSessionHasNoErrors();
                $this->get("/pages/$slug")->assertOk();
            }
        }

        // Ce qui manque encore : des faits que seule l’entreprise connaît.
        $this->assertSame(1, substr_count(Pages::template(Pages::TERMS), '[À '));
        $this->assertSame(3, substr_count(Pages::template(Pages::PRIVACY), '[À '));
    }

    public function test_the_contact_page_writes_to_the_number_saved_in_the_settings(): void
    {
        config(['shop.whatsapp_number' => null]);
        $owner = $this->staffUser('owner')->id;
        app(Pages::class)->publish($owner, 'contact', 'Texte inventé');
        app(Pages::class)->publish($owner, 'a-propos', 'Texte inventé');
        $this->get('/pages/contact')->assertOk()->assertDontSee('wa.me', false);

        config(['shop.whatsapp_number' => '+000 111 222 333']);

        $this->get('/pages/contact')->assertSee('https://wa.me/000111222333?text=', false)->assertSee('Écrivez-nous sur WhatsApp');
        $this->get('/pages/a-propos')->assertDontSee('wa.me', false);
    }

    public function test_nothing_typed_in_a_page_can_run_in_the_browser(): void
    {
        $html = PageText::html("## <script>alert(1)</script>\n- <img src=x onerror=alert(2)>\n**<b>gras</b>** [lien](javascript:alert(3))");

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<a', $html);
        $this->assertStringContainsString('<strong>&lt;b&gt;gras&lt;/b&gt;</strong>', $html);
        $this->assertSame('<h2>A</h2><ul><li>b</li><li>c</li></ul><p>d<br>e</p><p>f</p>', PageText::html("## A\n- b\n- c\nd\ne\n\nf"));
    }

    public function test_an_order_keeps_the_accepted_terms_and_refuses_an_outdated_version(): void
    {
        // Rien de publié : on commande, sans version.
        $this->postJson('/commande', $this->order())->assertOk();
        $this->assertNull(DB::table('orders')->value('terms_version_id'));
        $this->get('/commande')->assertSee('pas encore publiées')->assertDontSee('name="terms_version"', false);

        $owner = $this->staffUser('owner')->id;
        $first = app(Pages::class)->publish($owner, Pages::TERMS, 'Version un');
        $this->get('/commande')->assertSee('name="terms_version" value="'.$first.'"', false);
        $this->postJson('/commande', $this->order())->assertStatus(422)->assertJsonValidationErrors(['items']);
        $this->postJson('/commande', $this->order(['terms_version' => $first]))->assertOk();

        $second = app(Pages::class)->publish($owner, Pages::TERMS, 'Version deux');
        $refused = $this->postJson('/commande', $this->order(['terms_version' => $first]))->assertStatus(422);
        $this->assertStringContainsString('mises à jour', $refused->json('errors.items.0'));
        $this->postJson('/commande', $this->order(['terms_version' => $second]))->assertOk();

        $this->assertSame([null, $first, $second], DB::table('orders')->orderBy('id')->pluck('terms_version_id')->map(fn ($v) => $v === null ? null : (int) $v)->all());
        $this->assertSame('Version un', DB::table('page_versions')->where('id', $first)->value('body'));
    }

    public function test_only_the_owner_and_the_manager_write_pages(): void
    {
        $this->put(self::TERMS, ['body' => 'x', 'action' => 'brouillon'])->assertRedirect('/equipe/connexion');
        foreach (['preparer', 'courier'] as $role) {
            $this->signInAs($this->staffUser($role));
            $this->get('/equipe')->assertDontSee('/equipe/pages', false);
            $this->get('/equipe/pages')->assertForbidden();
            $this->put(self::TERMS, ['body' => 'x', 'action' => 'brouillon'])->assertForbidden();
        }
        $this->signInAs($this->staffUser('owner'), Identity::GOOGLE);
        $this->put(self::TERMS, ['body' => 'x', 'action' => 'brouillon'])->assertForbidden();
        $this->assertSame(0, DB::table('pages')->count());

        $this->signInAs($this->staffUser('owner'));
        $this->get('/equipe/pages')->assertOk()->assertSee('Conditions de vente')->assertSee('À rédiger');
        $this->put('/equipe/pages/inconnue', ['body' => 'x', 'action' => 'brouillon'])->assertNotFound();
        $this->get('/pages/inconnue')->assertNotFound();
    }

    public function test_payment_methods_stay_to_be_confirmed_until_the_owner_chooses(): void
    {
        $this->get('/commande')->assertSee('moyens à confirmer');
        $this->signInAs($this->staffUser('manager'));
        $this->put('/equipe/reglages/paiement', ['methods' => ['cash']])->assertForbidden();

        $this->signInAs($this->staffUser('owner'));
        $this->put('/equipe/reglages/paiement', ['methods' => []])->assertSessionHasErrors(['methods']);
        $this->put('/equipe/reglages/paiement', ['methods' => ['bitcoin', ['cash']]])->assertSessionHasErrors(['methods']);
        $this->put('/equipe/reglages/paiement', ['methods' => ['mtn_momo', 'cash']])->assertSessionHas('succes');

        $this->assertSame('Espèces ou MTN MoMo.', PaymentMethods::sentence());
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/commande')->assertSee('Espèces ou MTN MoMo.')->assertDontSee('à confirmer');
    }

    public function test_the_product_page_offers_whatsapp_only_with_a_number_and_no_dead_button(): void
    {
        config(['shop.whatsapp_number' => null]);
        $this->get('/produit/poivre-de-penja')->assertOk()->assertDontSee('wa.me', false)->assertDontSee('bientôt')->assertSee('data-comparer="poivre-de-penja"', false)->assertSee('Contactez la boutique avant tout retour');

        config(['shop.whatsapp_number' => '600000005']);
        $this->get('/produit/poivre-de-penja')->assertSee('https://wa.me/237600000005?text=', false)->assertSee('Discuter sur WhatsApp');
    }

    /** @return array<string, mixed> */
    private function order(array $changes = []): array
    {
        return $changes + [
            'request_id' => (string) Str::uuid(),
            'items' => [['p' => 'poivre-de-penja', 'v' => $this->variantId('poivre-de-penja', '100 g'), 'q' => 1]],
            'fulfillment_method' => 'delivery', 'delivery_zone_id' => $this->zoneId('A'), 'expected_total' => 3500,
            'contact' => 'essai@example.test', 'first_name' => 'Prénom', 'last_name' => 'Inventé',
            'whatsapp_phone' => '6000000'.random_int(10, 99), 'city' => 'Yaoundé',
            'neighborhood' => 'Quartier inventé', 'landmark' => 'Repère inventé', 'payment_choice' => 'on_delivery',
        ];
    }
}
