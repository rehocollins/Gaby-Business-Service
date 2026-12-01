<?php

namespace App\Domain\Auth;

use App\Domain\Account\AccountRemover;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Kreait\Firebase\Auth\UserRecord;
use Kreait\Firebase\Contract\Auth as FirebaseAuth;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Kreait\Firebase\Exception\Auth\RevokedIdToken;
use Kreait\Firebase\Exception\Auth\UserNotFound;
use Kreait\Firebase\Factory;
use Symfony\Component\Cache\Adapter\Psr16Adapter;
use Throwable;

/**
 * Vérifie un jeton : signature, projet, expiration, révocation et compte actif.
 *
 * Sur le vrai service Firebase, la bibliothèque exige un compte de service
 * (FIREBASE_CREDENTIALS). Avec l'émulateur, réservé au développement
 * (voir EmulatorGuard), elle n'en a pas besoin.
 */
final class FirebaseIdentityVerifier implements AccountRemover, IdentityVerifier
{
    private ?FirebaseAuth $auth = null;

    public function __construct(private readonly Cache $cache) {}

    public function verify(string $idToken): Identity
    {
        $auth = $this->auth();

        try {
            // Le second argument demande le contrôle de révocation : sans lui, un jeton révoqué passe.
            $token = $auth->verifyIdToken($idToken, true);
            $uid = (string) $token->claims()->get('sub');
            $record = $auth->getUser($uid);
        } catch (RevokedIdToken|UserNotFound $e) {
            throw new SignInRefused(SignInRefused::INVALID_TOKEN, $e);
        } catch (FailedToVerifyToken $e) {
            // Une cause jointe signale un échec pendant la lecture du compte chez Firebase.
            $cause = $e->getPrevious();
            $reachable = $cause === null || $cause instanceof UserNotFound;
            throw new SignInRefused($reachable ? SignInRefused::INVALID_TOKEN : SignInRefused::UNAVAILABLE, $e);
        } catch (Throwable $e) {
            throw new SignInRefused(SignInRefused::UNAVAILABLE, $e);
        }

        if ($record->disabled) {
            throw new SignInRefused(SignInRefused::ACCOUNT_DISABLED);
        }

        $claims = $token->claims();
        $authTime = $claims->get('auth_time');
        $firebase = (array) $claims->get('firebase', []);
        $provider = (string) ($firebase['sign_in_provider'] ?? '');
        $email = $claims->get('email');
        $name = $claims->get('name');

        return new Identity(
            uid: $uid,
            provider: $provider,
            authenticatedAt: $authTime instanceof DateTimeInterface ? $authTime->getTimestamp() : (int) $authTime,
            email: is_string($email) && $email !== '' ? $email : self::googleEmail($provider, $record),
            name: is_string($name) ? $name : null,
            emailVerified: $claims->get('email_verified') === true,
        );
    }

    /**
     * Constaté sur le vrai service : l'adresse peut manquer sur la fiche principale,
     * donc dans le jeton, et n'exister que dans la méthode Google. Elle sert à
     * joindre la personne, jamais à l'identifier : seul l'identifiant du compte compte.
     */
    public static function googleEmail(string $signInProvider, UserRecord $record): ?string
    {
        if ($signInProvider !== Identity::GOOGLE) {
            return null;
        }
        foreach ($record->providerData as $method) {
            if ($method->providerId === Identity::GOOGLE) {
                return $method->email ?: null;
            }
        }

        return null;
    }

    /** Appelé seulement après qu'un client a demandé la suppression de SON compte (DeleteAccount). */
    public function remove(string $uid): void
    {
        try {
            $this->auth()->deleteUser($uid);
        } catch (UserNotFound) {
            // Déjà supprimé : rien à refaire.
        }
    }

    private function auth(): FirebaseAuth
    {
        if ($this->auth !== null) {
            return $this->auth;
        }

        $projectId = (string) config('services.firebase.project_id');
        if ($projectId === '') {
            throw new SignInRefused(SignInRefused::UNAVAILABLE);
        }

        try {
            // Le cache évite de retélécharger les clés publiques de Google à chaque connexion.
            $cache = new Psr16Adapter($this->cache);
            $factory = (new Factory)->withProjectId($projectId)->withVerifierCache($cache)->withAuthTokenCache($cache);

            // Avec l'émulateur, la vraie clé reste de côté : elle n'y sert à rien.
            $credentials = (string) config('services.firebase.credentials');
            if ($credentials !== '' && ! config('services.firebase.auth_emulator_host')) {
                $factory = $factory->withServiceAccount($credentials);
            }

            return $this->auth = $factory->createAuth();
        } catch (Throwable $e) {
            throw new SignInRefused(SignInRefused::UNAVAILABLE, $e);
        }
    }
}
