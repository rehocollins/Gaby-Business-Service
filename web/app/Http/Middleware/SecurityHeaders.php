<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité de chaque réponse. Un en-tête déjà posé par une page n'est pas écrasé
 * (la page d'invitation envoie « no-referrer »).
 *
 * Content-Security-Policy en mode « rapport seul » : rien n'est bloqué, les violations sont seulement
 * signalées dans la console du navigateur. Il reste à retirer le script intégré du menu de l'équipe
 * (components/equipe.blade.php) puis à passer en mode bloquant.
 */
final class SecurityHeaders
{
    /** Sources autorisées par la boutique : ses propres fichiers, puis Firebase (connexion). */
    public const CSP = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data: https:; font-src 'self'; "
        ."connect-src 'self' https://*.googleapis.com https://*.firebaseapp.com; "
        .'frame-src https://*.firebaseapp.com https://accounts.google.com; '
        ."object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy-Report-Only' => self::CSP,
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
