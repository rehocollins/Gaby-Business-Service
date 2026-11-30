<?php

namespace App\Domain\Staff;

use App\Domain\Catalog\CatalogRefused;
use Illuminate\Support\Facades\DB;

final class StaffGuard
{
    /**
     * Première lecture, verrouillée, de chaque action : le rôle est relu au moment
     * d'agir, pour qu'un retrait de droits prenne effet tout de suite.
     */
    public static function authorize(int $actorId, Ability $ability): void
    {
        $actor = DB::table('users')->where('id', $actorId)->sharedLock()->first();
        $role = $actor && $actor->disabled_at === null ? Role::tryFrom($actor->role) : null;

        if (! $ability->allows($role)) {
            throw new CatalogRefused('Vous n’avez pas le droit de faire cette action.', forbidden: true);
        }
    }
}
