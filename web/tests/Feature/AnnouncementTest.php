<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Settings\Announcement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** L'annonce du propriétaire dans la bande rouge de la boutique. */
class AnnouncementTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_the_owner_publishes_and_removes_an_announcement_seen_on_shop_pages(): void
    {
        $this->get('/')->assertDontSee('Annonce de la boutique');
        $this->signInAs($this->staffUser('owner'));

        $this->put('/equipe/reglages/annonce', ['announcement' => "  Fermé lundi :\n   à mardi !  ", 'announcement_en' => ''])
            ->assertSessionHas('succes');

        $this->assertSame('Fermé lundi : à mardi !', Announcement::stored('fr'));
        foreach (['/', '/panier', '/commande', '/produit/poivre-de-penja'] as $page) {
            $this->get($page)->assertSee('Annonce de la boutique')->assertSee('Fermé lundi : à mardi !');
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'announcement_changed']);

        $this->put('/equipe/reglages/annonce', ['announcement' => '', 'announcement_en' => ''])->assertSessionHas('succes', 'Annonce retirée.');
        $this->get('/')->assertDontSee('Annonce de la boutique')->assertDontSee('Fermé lundi');
    }

    public function test_english_visitors_get_the_english_text_or_the_french_one(): void
    {
        $owner = $this->staffUser('owner')->id;
        app(Announcement::class)->set($owner, 'Nouveauté inventée', 'Made-up news');

        $this->get('/')->assertSee('Nouveauté inventée')->assertDontSee('Made-up news');
        $this->withCookie('langue', 'en')->get('/')->assertSee('<p lang="en" class="break-words">Made-up news</p>', false);

        app(Announcement::class)->set($owner, 'Nouveauté inventée', '');
        $this->withCookie('langue', 'en')->get('/')->assertSee('<p lang="fr" class="break-words">Nouveauté inventée</p>', false);
    }

    public function test_no_preview_warning_is_shown_and_nothing_typed_can_run(): void
    {
        config(['shop.online' => false]);
        app(Announcement::class)->set($this->staffUser('owner')->id, '<script>alert(1)</script> <a href="http://example.test">x</a>', '');

        $this->get('/')->assertDontSee('APERÇU')->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<a href="http://example.test">', false);

        config(['shop.online' => true]);
        $this->get('/')->assertDontSee('APERÇU')->assertSee('&lt;script&gt;', false);
    }

    public function test_too_long_or_english_only_announcements_are_refused(): void
    {
        $this->signInAs($this->staffUser('owner'));

        $this->put('/equipe/reglages/annonce', ['announcement' => str_repeat('é', 201), 'announcement_en' => ''])->assertSessionHasErrors(['announcement']);
        $this->put('/equipe/reglages/annonce', ['announcement' => '', 'announcement_en' => 'Only English'])->assertSessionHasErrors(['announcement']);
        $this->assertSame('', Announcement::stored('fr'));

        $this->put('/equipe/reglages/annonce', ['announcement' => str_repeat('é', 200), 'announcement_en' => ''])->assertSessionHas('succes');
    }

    public function test_only_the_owner_can_change_it(): void
    {
        foreach (['manager', 'preparer', 'courier'] as $role) {
            $this->signInAs($this->staffUser($role));
            $this->put('/equipe/reglages/annonce', ['announcement' => 'Intrus'])->assertForbidden();
        }
        $this->signInAs($this->staffUser('owner'), Identity::GOOGLE);
        $this->put('/equipe/reglages/annonce', ['announcement' => 'Intrus'])->assertForbidden();

        $this->assertSame(0, DB::table('settings')->count());
    }
}
