<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Langue choisie par la personne (cookie). Le français est la langue de référence : ses textes sont les clés. */
class SetLocale
{
    public const COOKIE = 'langue';

    public const LOCALES = ['fr' => 'Français', 'en' => 'English'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie(self::COOKIE);
        app()->setLocale(is_string($locale) && isset(self::LOCALES[$locale]) ? $locale : 'fr');

        return $next($request);
    }
}
