<?php

namespace App\Support;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/**
 * Essai sur téléphone par un tunnel de développement. Le tunnel arrive par cet
 * ordinateur et annonce son adresse publique : sans la reconnaître, les pages
 * pointent vers « localhost », c'est-à-dire vers le téléphone lui-même.
 *
 * En développement seulement, et seulement pour une demande venant de cet
 * ordinateur. En production, le réglage du vrai serveur se fera à part.
 */
final class LocalTunnel
{
    private const LOOPBACK = ['127.0.0.1', '::1'];

    public static function trust(string $environment): void
    {
        if ($environment !== 'local') {
            return;
        }
        TrustProxies::at(self::LOOPBACK);
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO);
    }
}
