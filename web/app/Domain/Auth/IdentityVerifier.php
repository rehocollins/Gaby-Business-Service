<?php

namespace App\Domain\Auth;

interface IdentityVerifier
{
    /** @throws SignInRefused */
    public function verify(string $idToken): Identity;
}
