<?php

namespace Tests\Feature;

use App\Domain\Auth\FirebaseIdentityVerifier;
use App\Domain\Auth\Identity;
use App\Domain\Auth\SignInRefused;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Kreait\Firebase\Factory;
use Tests\TestCase;

/**
 * Vrais jetons de l'émulateur d'authentification (jamais le vrai service).
 * Depuis la racine du dépôt :
 *   firebase emulators:exec --only auth --project demo-gaby "..."  (voir web/README.md)
 * Ignoré quand l'émulateur n'est pas lancé.
 */
class FirebaseEmulatorTest extends TestCase
{
    use RefreshDatabase;

    private const PROJECT = 'demo-gaby';

    private string $host;

    protected function setUp(): void
    {
        $this->host = (string) getenv('FIREBASE_AUTH_EMULATOR_HOST');
        if (! preg_match('/\A(127\.0\.0\.1|localhost):\d+\z/', $this->host)) {
            $this->markTestSkipped('Émulateur Firebase Authentication non lancé.');
        }
        parent::setUp();
        config(['services.firebase.project_id' => self::PROJECT, 'services.firebase.credentials' => null]);
    }

    public function test_an_email_and_password_token_is_read(): void
    {
        [$uid, $token] = $this->emailAccount($email = $this->email());

        $identity = $this->verifier()->verify($token);

        $this->assertSame($uid, $identity->uid);
        $this->assertSame(Identity::PASSWORD, $identity->provider);
        $this->assertSame($email, $identity->email);
        $this->assertEqualsWithDelta(time(), $identity->authenticatedAt, 30);
    }

    public function test_a_simulated_google_token_is_read(): void
    {
        $identity = $this->verifier()->verify($this->googleToken($email = $this->email(), 'Client Google'));

        $this->assertSame(Identity::GOOGLE, $identity->provider);
        $this->assertSame($email, $identity->email);
        $this->assertSame('Client Google', $identity->name);
    }

    public function test_the_google_address_is_kept_when_the_main_record_has_none(): void
    {
        // Cas constaté sur le vrai service : adresse dans la méthode Google, pas sur la fiche principale.
        $this->withoutVite();
        $email = $this->email();
        $sub = Str::random(21);
        $uid = $this->verifier()->verify($this->googleToken($email, 'Sans adresse', $sub))->uid;
        $this->admin()->updateUser($uid, ['deleteEmail' => true]);

        $record = $this->admin()->getUser($uid);
        $this->assertEmpty($record->email, 'La fiche principale devait être sans adresse.');
        $this->assertSame($email, FirebaseIdentityVerifier::googleEmail(Identity::GOOGLE, $record));
        $this->assertNull(FirebaseIdentityVerifier::googleEmail(Identity::PASSWORD, $record));

        $this->postJson('/session', ['id_token' => $this->googleToken($email, 'Sans adresse', $sub)])->assertOk();
        $this->assertDatabaseHas('users', ['firebase_uid' => $uid, 'email' => $email]);
    }

    public function test_a_google_sign_in_opens_a_laravel_session_end_to_end(): void
    {
        $this->withoutVite();

        $this->postJson('/session', ['id_token' => $this->googleToken($email = $this->email(), 'De bout en bout')])
            ->assertOk()->assertJson(['redirect' => route('home')]);

        $this->assertDatabaseHas('users', ['name' => 'De bout en bout', 'email' => $email, 'role' => 'customer']);
        $this->get('/compte')->assertOk()->assertSee($email);
    }

    public function test_a_revoked_token_is_refused(): void
    {
        [$uid, $token] = $this->emailAccount($this->email());
        sleep(2);   // la révocation se compare à la seconde près
        $this->admin()->revokeRefreshTokens($uid);

        $this->assertRefused(SignInRefused::INVALID_TOKEN, $token);
    }

    public function test_disabled_or_deleted_firebase_accounts_are_refused(): void
    {
        [$uid, $token] = $this->emailAccount($this->email());
        $this->admin()->disableUser($uid);
        $this->assertRefused(null, $token);

        [$uid, $token] = $this->emailAccount($this->email());
        $this->admin()->deleteUser($uid);
        $this->assertRefused(SignInRefused::INVALID_TOKEN, $token);
    }

    public function test_tokens_for_another_project_expired_or_unreadable_are_refused(): void
    {
        [, $token] = $this->emailAccount($this->email());
        [$header, $payload] = explode('.', $token);
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $forge = fn (array $changes) => $header.'.'.rtrim(strtr(base64_encode(json_encode(array_merge($claims, $changes))), '+/', '-_'), '=').'.';

        $this->assertRefused(SignInRefused::INVALID_TOKEN, $forge(['aud' => 'autre-projet', 'iss' => 'https://securetoken.google.com/autre-projet']));
        $this->assertRefused(SignInRefused::INVALID_TOKEN, $forge(['exp' => time() - 60]));
        $this->assertRefused(SignInRefused::INVALID_TOKEN, 'pas-un-jeton');
    }

    private function assertRefused(?string $reason, string $token): void
    {
        try {
            $this->verifier()->verify($token);
            $this->fail('Le jeton aurait dû être refusé.');
        } catch (SignInRefused $e) {
            if ($reason !== null) {
                $this->assertSame($reason, $e->reason);
            }
        }
    }

    private function verifier(): FirebaseIdentityVerifier
    {
        return app(FirebaseIdentityVerifier::class);
    }

    private function admin()
    {
        return (new Factory)->withProjectId(self::PROJECT)->createAuth();
    }

    private function email(): string
    {
        return 'essai-'.Str::lower(Str::random(12)).'@example.test';
    }

    /** @return array{string, string} identifiant et jeton */
    private function emailAccount(string $email): array
    {
        $data = $this->emulator('accounts:signUp', ['email' => $email, 'password' => Str::random(20), 'returnSecureToken' => true]);

        return [$data['localId'], $data['idToken']];
    }

    /** L'émulateur accepte une identité Google simulée, non signée. */
    private function googleToken(string $email, string $name, ?string $sub = null): string
    {
        $fake = json_encode(['sub' => $sub ?? Str::random(21), 'email' => $email, 'email_verified' => true, 'name' => $name]);

        return $this->emulator('accounts:signInWithIdp', [
            'postBody' => http_build_query(['id_token' => $fake, 'providerId' => 'google.com']),
            'requestUri' => 'http://localhost', 'returnSecureToken' => true,
        ])['idToken'];
    }

    private function emulator(string $method, array $body): array
    {
        return Http::post("http://{$this->host}/identitytoolkit.googleapis.com/v1/$method?key=cle-emulateur", $body)->throw()->json();
    }
}
