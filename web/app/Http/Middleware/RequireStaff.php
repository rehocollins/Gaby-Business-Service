<?php

namespace App\Http\Middleware;

use App\Domain\Auth\Identity;
use App\Domain\Staff\Role;
use App\Http\AccountSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Espace équipe : un rôle du personnel ET une connexion par e-mail et mot de passe.
 * À placer après « auth ». Chaque action devra encore vérifier le droit précis du rôle.
 */
class RequireStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $role = Role::tryFrom((string) $request->user()?->role);

        abort_unless(
            $role !== null && $role !== Role::Customer
                && $request->session()->get(AccountSession::PROVIDER) === Identity::PASSWORD,
            403,
        );

        return $next($request);
    }
}
