<?php

namespace App\Http\Middleware;

use App\Domain\Auth\Identity;
use App\Http\AccountSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Fonctions réservées aux clients : session ouverte avec Google. À placer après « auth ». */
class RequireGoogle
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->session()->get(AccountSession::PROVIDER) === Identity::GOOGLE, 403);

        return $next($request);
    }
}
