<?php

namespace App\Http\Middleware;

use App\Domain\Auth\Identity;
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
            $seenAt = (int) $session->get(AccountSession::SEEN_AT, $startedAt);
            $kind = $session->get(AccountSession::PROVIDER) === Identity::PASSWORD ? 'staff' : 'customer';
            $limits = (array) config("shop.sessions.$kind");

            $valid = $user->disabled_at === null
                && $session->has(AccountSession::PROVIDER)
                && $session->get(AccountSession::ROLE) === $user->role
                && $seenAt > now()->subMinutes((int) $limits['idle_minutes'])->timestamp
                && $startedAt > now()->subMinutes((int) $limits['max_minutes'])->timestamp;

            if (! $valid) {
                AccountSession::end($request);
            } elseif (! $request->routeIs('staff.orders.news')) {
                // La vérification automatique des nouvelles commandes n'est pas une activité de la personne :
                // sans cela, un écran oublié resterait connecté bien au-delà des 2 heures.
                $session->put(AccountSession::SEEN_AT, now()->timestamp);
            }
        }

        return $next($request);
    }
}
