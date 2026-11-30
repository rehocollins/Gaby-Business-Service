<?php

namespace App\Http\Middleware;

use App\Domain\Staff\Ability;
use App\Domain\Staff\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Premier contrôle d'un écran de l'équipe, après « auth » et RequireStaff.
 * Les services revérifient le droit au moment d'écrire.
 */
class RequireAbility
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        abort_unless(Ability::from($ability)->allows(Role::tryFrom((string) $request->user()?->role)), 403);

        return $next($request);
    }
}
