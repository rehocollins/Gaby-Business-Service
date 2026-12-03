<?php

use App\Http\Middleware\EnsureSessionStillValid;
use App\Http\Middleware\LocalContentLength;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(LocalContentLength::class);   // en développement seulement
        $middleware->append(SecurityHeaders::class);       // en-têtes de sécurité sur toutes les réponses
        $middleware->web(append: [SetLocale::class, EnsureSessionStillValid::class]);
        // Sans cela, Laravel ferait passer « auth » avant ce contrôle : un compte désactivé le franchirait.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureSessionStillValid::class);
        $middleware->redirectGuestsTo(
            fn (Request $request) => route($request->is('equipe', 'equipe/*') ? 'staff.login' : 'login'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Envoi plus lourd que la limite du serveur : la session n'est pas encore ouverte, on explique simplement.
        $exceptions->render(fn (PostTooLargeException $e) => response()->view('errors.envoi-trop-lourd', status: 413));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
