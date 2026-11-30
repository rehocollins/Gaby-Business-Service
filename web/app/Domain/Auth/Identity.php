<?php

namespace App\Domain\Auth;

/** Identité lue dans un jeton Firebase déjà vérifié. */
final class Identity
{
    public const GOOGLE = 'google.com';

    public const PASSWORD = 'password';

    public function __construct(
        public readonly string $uid,
        public readonly string $provider,
        public readonly int $authenticatedAt,
        public readonly ?string $email = null,
        public readonly ?string $name = null,
    ) {}
}
