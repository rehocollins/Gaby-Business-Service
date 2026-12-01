<?php

namespace App\Domain\Auth;

use RuntimeException;
use Throwable;

/** Connexion refusée : aucune session n'est ouverte. */
final class SignInRefused extends RuntimeException
{
    public const INVALID_TOKEN = 'invalid_token';

    public const STALE_LOGIN = 'stale_login';

    public const PROVIDER_NOT_ALLOWED = 'provider_not_allowed';

    public const NOT_STAFF = 'not_staff';

    public const ACCOUNT_DISABLED = 'account_disabled';

    /** Configuration absente ou service injoignable : ce n'est pas la faute de la personne. */
    public const UNAVAILABLE = 'unavailable';

    public const INVITATION_INVALID = 'invitation_invalid';

    public const INVITATION_EMAIL = 'invitation_email';

    public const EMAIL_NOT_VERIFIED = 'email_not_verified';

    public function __construct(public readonly string $reason, ?Throwable $previous = null)
    {
        parent::__construct("Connexion refusée : $reason", 0, $previous);
    }
}
