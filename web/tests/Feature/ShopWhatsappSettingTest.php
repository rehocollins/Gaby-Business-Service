<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Catalog\CatalogRefused;
use App\Domain\Settings\ShopWhatsapp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActsAsStaff;
use Tests\TestCase;

/** Le numéro WhatsApp de la boutique : le propriétaire seul le change. Numéros entièrement inventés. */
class ShopWhatsappSettingTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['shop.whatsapp_number' => null]);
    }

    public function test_the_owner_saves_tests_and_removes_the_number_and_each_change_is_logged(): void
    {
        $owner = $this->staffUser('owner');
        $this->signInAs($owner);

        $response = $this->get('/equipe/reglages')->assertOk()->assertSee('aucun')->assertDontSee('wa.me', false);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get('/equipe')->assertSee('/equipe/reglages', false);

        $this->put('/equipe/reglages/whatsapp', ['numero' => '6 00 00 00 01', 'confirm' => '1'])->assertSessionHas('succes');
        $this->assertSame('+237600000001', ShopWhatsapp::current());
        $this->get('/equipe/reglages')->assertSee('+237600000001')->assertSee('https://wa.me/237600000001?text=', false);

        $this->put('/equipe/reglages/whatsapp', ['numero' => '', 'confirm' => '1'])->assertSessionHas('succes', 'Numéro retiré.');
        $this->assertNull(ShopWhatsapp::current());

        $log = DB::table('audit_logs')->where('action', 'whatsapp_number_changed')->orderBy('id')->get();
        $this->assertSame([$owner->id, $owner->id], $log->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['+237600000001', null], [json_decode($log[1]->before, true)['value'], json_decode($log[1]->after, true)['value']]);
    }

    public function test_the_saved_number_wins_over_the_env_file_even_once_removed(): void
    {
        config(['shop.whatsapp_number' => '600000009']);
        $this->assertSame('600000009', ShopWhatsapp::current());

        $owner = $this->staffUser('owner')->id;
        app(ShopWhatsapp::class)->set($owner, '600000001');
        $this->assertSame('+237600000001', ShopWhatsapp::current());

        app(ShopWhatsapp::class)->set($owner, '');
        $this->assertNull(ShopWhatsapp::current());
    }

    public function test_nothing_changes_without_the_confirmation_or_with_a_wrong_number(): void
    {
        $this->signInAs($this->staffUser('owner'));

        $this->put('/equipe/reglages/whatsapp', ['numero' => '600000001'])->assertSessionHasErrors(['confirm']);
        $this->put('/equipe/reglages/whatsapp', ['numero' => '60000', 'confirm' => '1'])->assertSessionHasErrors(['numero']);
        $this->put('/equipe/reglages/whatsapp', ['numero' => ['600000001'], 'confirm' => '1'])->assertSessionHas('succes', 'Numéro retiré.');

        $this->assertNull(ShopWhatsapp::current());
    }

    #[DataProvider('acceptedNumbers')]
    public function test_usual_ways_of_writing_a_number_are_understood(string $written, string $saved): void
    {
        $this->assertSame($saved, ShopWhatsapp::normalize($written));
    }

    public static function acceptedNumbers(): array
    {
        return [
            'neuf chiffres' => ['600000001', '+237600000001'],
            'avec espaces et tirets' => ['6 00-00.00 01', '+237600000001'],
            'indicatif sans plus' => ['237600000001', '+237600000001'],
            'indicatif avec plus' => ['+237 (600) 000 001', '+237600000001'],
            'indicatif avec 00' => ['00237600000001', '+237600000001'],
            'étranger' => ['+33 6 00 00 00 01', '+33600000001'],
        ];
    }

    #[DataProvider('refusedNumbers')]
    public function test_doubtful_numbers_are_refused(string $written): void
    {
        $this->expectException(CatalogRefused::class);

        ShopWhatsapp::normalize($written);
    }

    public static function refusedNumbers(): array
    {
        return [
            'trop court' => ['60000000'], 'trop long' => ['6000000011'], 'zéro devant' => ['0600000001'],
            'lettres' => ['six00000001'], 'camerounais mal formé' => ['+237 60000001'],
            'étranger sans indicatif' => ['33600000001'], 'adresse' => ['https://wa.me/600000001'],
        ];
    }

    public function test_only_the_owner_can_see_or_change_it(): void
    {
        $this->get('/equipe/reglages')->assertRedirect('/equipe/connexion');
        $this->put('/equipe/reglages/whatsapp', ['numero' => '600000002', 'confirm' => '1'])->assertRedirect('/equipe/connexion');

        foreach (['manager', 'preparer', 'courier'] as $role) {
            $this->signInAs($this->staffUser($role));
            $this->get('/equipe')->assertDontSee('/equipe/reglages', false);
            $this->get('/equipe/reglages')->assertForbidden();
            $this->put('/equipe/reglages/whatsapp', ['numero' => '600000002', 'confirm' => '1'])->assertForbidden();
        }
        // Un client, et même le propriétaire connecté avec Google, restent dehors.
        foreach ([User::factory()->create()->refresh(), $this->staffUser('owner')] as $user) {
            $this->signInAs($user, Identity::GOOGLE);
            $this->put('/equipe/reglages/whatsapp', ['numero' => '600000002', 'confirm' => '1'])->assertForbidden();
        }

        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_the_service_itself_refuses_a_manager(): void
    {
        try {
            app(ShopWhatsapp::class)->set($this->staffUser('manager')->id, '600000002');
            $this->fail('Un gérant ne doit pas pouvoir changer le numéro.');
        } catch (CatalogRefused $e) {
            $this->assertTrue($e->forbidden);
        }
        $this->assertSame(0, DB::table('settings')->count());
    }
}
