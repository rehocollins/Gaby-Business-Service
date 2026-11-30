<?php

namespace App\Http\Middleware;

use App\Http\AccountSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * À chaque requête d'une personne connectée, relit le compte en base :
 * désactivation, changement de rôle ou durée dépassée ferment la session.
 */
class EnsureSessionStillValid
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user !== null) {
            $session = $request->session();
            $startedAt = (int) $session->get(AccountSession::STARTED_AT, 0);

            $valid = $user->disabled_at === null
                && $session->has(AccountSession::PROVIDER)
                && $session->get(AccountSession::ROLE) === $user->role
                && $startedAt > now()->subHours((int) config('shop.session_max_hours'))->timestamp;

            if (! $valid) {
                AccountSession::end($request);
            }
        }

        return $next($request);
    }
}
