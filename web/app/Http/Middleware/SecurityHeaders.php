<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité de chaque réponse. Un en-tête déjà posé par une page n'est pas écrasé
 * (la page d'invitation envoie « no-referrer »).
 *
 * Pas de Content-Security-Policy : les scripts de Firebase et les petits scripts intégrés aux pages
 * demandent d'abord une liste précise à autoriser.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
        // HSTS seulement en HTTPS et en production, sinon un essai en http resterait bloqué dans le navigateur.
        // 30 jours, sans les sous-domaines (le compte en héberge d'autres) : à augmenter une fois la mise en ligne éprouvée.
        if ($request->isSecure() && app()->isProduction()) {
            $headers['Strict-Transport-Security'] = 'max-age=2592000';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
