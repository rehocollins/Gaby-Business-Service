<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Auth\IdentityVerifier;
use App\Domain\Auth\SignInRefused;
use App\Http\AccountSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Règles de session et de droits. Le jeton lui-même est vérifié dans FirebaseEmulatorTest. */
class SignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.firebase.project_id' => 'demo-gaby', 'services.firebase.web' => [
            'apiKey' => 'cle-essai', 'authDomain' => 'demo-gaby.firebaseapp.com',
            'projectId' => 'demo-gaby', 'appId' => '1:0:web:essai',
        ]]);
    }

    public function test_a_first_google_sign_in_creates_one_customer_without_staff_rights(): void
    {
        $this->signIn($this->google('uid-a'))->assertOk()->assertJson(['redirect' => route('home')]);
        $this->newRequest();
        $this->post('/deconnexion');
        $this->signIn($this->google('uid-a', name: 'Nom changé'))->assertOk();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', ['firebase_uid' => 'uid-a', 'role' => 'customer', 'name' => 'Nom changé', 'email' => 'uid-a@example.test']);
        $this->newRequest();
        $this->get('/compte')->assertOk()->assertSee('Nom changé')->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/equipe')->assertForbidden();
    }

    public function test_a_missing_google_name_falls_back_to_the_email(): void
    {
        $this->signIn(new Identity('uid-b', Identity::GOOGLE, now()->timestamp, 'marie@example.test'))->assertOk();

        $this->assertDatabaseHas('users', ['firebase_uid' => 'uid-b', 'name' => 'marie']);
    }

    public function test_an_email_account_without_a_staff_role_gets_nothing_and_creates_nothing(): void
    {
        $this->signIn($this->password('inconnu'))->assertForbidden()->assertJson(['reason' => 'not_staff']);
        $this->assertDatabaseCount('users', 0);

        $this->user('client', 'customer');
        $this->signIn($this->password('client'))->assertForbidden()->assertJson(['reason' => 'not_staff']);
        $this->assertGuest();
    }

    public function test_a_staff_member_signs_in_with_email_and_password(): void
    {
        $this->user('equipe', 'preparer');

        $this->signIn($this->password('equipe'))->assertOk()->assertJson(['redirect' => route('staff.home')]);

        $this->newRequest();
        $this->get('/equipe')->assertOk()->assertSee('Préparateur-vendeur');
        $this->get('/equipe/connexion')->assertRedirect('/equipe');
    }

    public function test_a_google_session_never_gives_staff_rights(): void
    {
        $user = $this->user('patron', 'owner', name: 'Nom interne');

        $this->signIn($this->google('patron', name: 'Nom Google'))->assertOk();

        $this->newRequest();
        $this->get('/equipe')->assertForbidden();
        $this->get('/equipe/connexion')->assertOk();
        $this->assertSame('owner', $user->refresh()->role);
        $this->assertSame('Nom interne', $user->name);
    }

    public function test_other_providers_old_logins_and_bad_tokens_are_refused(): void
    {
        $this->signIn(new Identity('x', 'facebook.com', now()->timestamp))->assertForbidden()->assertJson(['reason' => 'provider_not_allowed']);
        $this->signIn(new Identity('x', 'custom', now()->timestamp))->assertForbidden();
        $this->signIn(new Identity('x', Identity::GOOGLE, now()->subMinutes(6)->timestamp))->assertUnauthorized()->assertJson(['reason' => 'stale_login']);
        $this->signIn(new SignInRefused(SignInRefused::INVALID_TOKEN))->assertUnauthorized()->assertJson(['reason' => 'invalid_token']);
        $this->signIn(new SignInRefused(SignInRefused::UNAVAILABLE))->assertStatus(503);
        $this->postJson('/session', [])->assertStatus(422);
        $this->postJson('/session', ['id_token' => str_repeat('a', 9000)])->assertStatus(422);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_disabled_account_cannot_sign_in(): void
    {
        $this->user('bloque', 'customer', disabled: true);

        $this->signIn($this->google('bloque', name: 'Autre'))->assertForbidden()->assertJson(['reason' => 'account_disabled']);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['name' => 'Autre']);
    }

    public function test_disabling_an_account_closes_its_open_session_on_the_next_request(): void
    {
        $this->signIn($this->google('uid-c'))->assertOk();
        User::query()->update(['disabled_at' => now()]);

        $this->newRequest();
        $this->get('/compte')->assertRedirect('/connexion');
        $this->assertGuest();
    }

    public function test_a_role_change_closes_the_open_session(): void
    {
        $user = $this->user('equipe', 'manager');
        $this->signIn($this->password('equipe'))->assertOk();
        $user->forceFill(['role' => 'courier'])->save();

        $this->newRequest();
        $this->get('/equipe')->assertRedirect('/equipe/connexion');
        $this->assertGuest();
    }

    public function test_a_customer_signs_in_once_and_stays_signed_in_while_coming_back(): void
    {
        $this->signIn($this->google('uid-d'))->assertOk();

        $this->visitAfter(2, 'days', '/compte')->assertOk();
        $this->visitAfter(89, 'days', '/compte')->assertOk();
        $this->visitAfter(89, 'days', '/compte')->assertOk();   // chaque visite repousse l'échéance

        $this->visitAfter(91, 'days', '/compte')->assertRedirect('/connexion');
    }

    public function test_even_an_active_customer_signs_in_again_after_a_year(): void
    {
        $this->signIn($this->google('uid-d'))->assertOk();

        foreach (range(1, 4) as $ignored) {
            $this->visitAfter(89, 'days', '/compte')->assertOk();
        }
        $this->visitAfter(10, 'days', '/compte')->assertRedirect('/connexion');
    }

    public function test_a_staff_session_ends_after_two_idle_hours(): void
    {
        $this->user('equipe', 'owner');
        $this->signIn($this->password('equipe'))->assertOk();

        $this->visitAfter(119, 'minutes', '/equipe')->assertOk();
        $this->visitAfter(121, 'minutes', '/equipe')->assertRedirect('/equipe/connexion');
    }

    public function test_a_staff_session_ends_after_twelve_hours_even_when_active(): void
    {
        $this->user('equipe', 'owner');
        $this->signIn($this->password('equipe'))->assertOk();

        foreach (range(1, 11) as $ignored) {
            $this->visitAfter(1, 'hours', '/equipe')->assertOk();
        }
        $this->visitAfter(61, 'minutes', '/equipe')->assertRedirect('/equipe/connexion');
    }

    public function test_the_session_cookie_lasts_long_enough_for_a_customer(): void
    {
        $this->assertGreaterThanOrEqual(config('shop.sessions.customer.idle_minutes'), config('session.lifetime'));
        $this->assertFalse(config('session.expire_on_close'));
    }

    public function test_after_signing_in_the_home_page_shows_the_account_icon(): void
    {
        $this->get('/')->assertSee('>Connexion</a>', false)->assertDontSee('data-icone-compte', false);

        $this->signIn($this->google('uid-h', name: 'Élise Essai'))->assertOk()->assertJson(['redirect' => route('home')]);

        $this->newRequest();
        $this->get('/')->assertOk()->assertSee('data-icone-compte', false)->assertSee(route('account'), false)
            ->assertSee('title="Mon compte : Élise Essai"', false)->assertDontSee('>Connexion</a>', false);
    }

    private function visitAfter(int $value, string $unit, string $url): TestResponse
    {
        $this->travel($value)->{$unit}();
        $this->newRequest();

        return $this->get($url);
    }

    public function test_a_session_opened_without_this_login_is_not_trusted(): void
    {
        $this->actingAs($this->user('autre', 'owner'))->get('/equipe')->assertRedirect('/equipe/connexion');
        $this->assertGuest();
    }

    public function test_signing_in_renews_the_session_identifier_and_never_reuses_another_account(): void
    {
        $first = $this->user('un', 'customer');
        $second = $this->user('deux', 'customer');
        $request = Request::create('/session', 'POST');
        $session = app('session')->driver();
        $session->start();
        $request->setLaravelSession($session);

        $before = $session->getId();
        AccountSession::start($request, $first, Identity::GOOGLE);
        $afterFirst = $session->getId();
        $session->put('donnee_du_premier_compte', 'x');
        AccountSession::start($request, $second, Identity::GOOGLE);

        $this->assertNotSame($before, $afterFirst);
        $this->assertNotSame($afterFirst, $session->getId());
        $this->assertFalse($session->has('donnee_du_premier_compte'));
        $this->assertSame($second->id, Auth::id());
    }

    public function test_signing_out_ends_the_session(): void
    {
        $this->signIn($this->google('uid-e'))->assertOk();
        $this->newRequest();

        $this->post('/deconnexion')->assertRedirect('/');

        $this->newRequest();
        $this->assertGuest();
        $this->get('/compte')->assertRedirect('/connexion');
        $this->get('/deconnexion')->assertMethodNotAllowed();
    }

    public function test_the_requested_page_is_resumed_only_for_the_matching_kind_of_account(): void
    {
        $this->get('/equipe')->assertRedirect('/equipe/connexion');
        // Un client qui avait demandé l'espace équipe est envoyé sur son compte.
        $this->signIn($this->google('uid-f'))->assertJson(['redirect' => route('home')]);

        $this->newRequest();
        $this->post('/deconnexion');
        $this->user('equipe', 'owner');
        $this->newRequest();
        $this->get('/equipe')->assertRedirect('/equipe/connexion');
        $this->signIn($this->password('equipe'))->assertJson(['redirect' => url('equipe')]);
    }

    public function test_login_pages_expose_only_the_public_configuration(): void
    {
        config(['services.firebase.credentials' => 'C:\\secret\\compte-de-service.json']);

        $this->get('/connexion')->assertOk()->assertSee('Continuer avec Google')->assertSee('cle-essai')
            ->assertDontSee('compte-de-service')->assertDontSee('type="password"', false);

        $html = $this->get('/equipe/connexion')->assertOk()->getContent();
        preg_match_all('/<input[^>]+id="equipe-[^>]+>/', $html, $inputs);
        $this->assertCount(2, $inputs[0]);
        foreach ($inputs[0] as $input) {
            $this->assertStringNotContainsString(' name=', $input);
        }
    }

    public function test_login_pages_say_when_configuration_is_missing_or_for_another_project(): void
    {
        config(['services.firebase.project_id' => 'un-autre-projet']);

        $this->get('/connexion')->assertOk()->assertSee('pas encore configurée')->assertDontSee('cle-essai');
    }

    public function test_sign_in_attempts_are_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->signIn(new SignInRefused(SignInRefused::INVALID_TOKEN))->assertUnauthorized();
        }

        $this->signIn($this->google('uid-g'))->assertTooManyRequests();
    }

    public function test_login_screens_are_hidden_in_production_for_now(): void
    {
        $this->app['env'] = 'production';

        $this->get('/connexion')->assertNotFound();
        $this->get('/equipe/connexion')->assertNotFound();
    }

    /** La requête suivante relit le compte en base, comme en vrai. */
    private function newRequest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    private function signIn(Identity|SignInRefused $result): TestResponse
    {
        $this->app->instance(IdentityVerifier::class, new class($result) implements IdentityVerifier
        {
            public function __construct(private readonly Identity|SignInRefused $result) {}

            public function verify(string $idToken): Identity
            {
                return $this->result instanceof Identity ? $this->result : throw $this->result;
            }
        });
        $this->newRequest();

        return $this->postJson('/session', ['id_token' => 'jeton-factice']);
    }

    private function google(string $uid, string $name = 'Client Essai'): Identity
    {
        return new Identity($uid, Identity::GOOGLE, now()->timestamp, "$uid@example.test", $name);
    }

    private function password(string $uid): Identity
    {
        return new Identity($uid, Identity::PASSWORD, now()->timestamp, "$uid@example.test");
    }

    private function user(string $uid, string $role, bool $disabled = false, string $name = 'Compte Essai'): User
    {
        $user = User::factory()->create(['firebase_uid' => $uid, 'name' => $name]);
        $user->forceFill(['role' => $role, 'disabled_at' => $disabled ? now() : null])->save();

        return $user;
    }
}
