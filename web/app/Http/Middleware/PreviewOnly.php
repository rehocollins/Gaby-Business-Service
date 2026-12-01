<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Boutique fermée au public : en production, les pages sont introuvables tant que SHOP_ONLINE=true
 * n'est pas posé (docs/mise-en-ligne.md). Les produits d'exemple ne doivent jamais y être visibles.
 */
class PreviewOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment(['local', 'testing']) || config('shop.online') === true, 404);

        return $next($request);
    }
}
