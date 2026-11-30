<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Développement seulement. Le serveur intégré de PHP n'annonce pas la taille des
 * pages : il ferme la connexion. À travers un tunnel de développement, la page
 * arrivait en entier sans jamais se terminer, et ses scripts ne démarraient pas.
 * Un vrai serveur web s'en charge en production.
 */
class LocalContentLength
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (app()->environment('local') && ! $response->headers->has('Transfer-Encoding')) {
            $content = $response->getContent();   // « false » pour un fichier ou un flux
            if (is_string($content) && $content !== '') {
                $response->headers->set('Content-Length', (string) strlen($content));
            }
        }

        return $response;
    }
}
