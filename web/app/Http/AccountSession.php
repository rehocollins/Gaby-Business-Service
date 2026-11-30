<?php

namespace App\Http;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Ouverture et fermeture de la session Laravel, seule référence après la connexion. */
final class AccountSession
{
    /** Mode de connexion : les droits du personnel exigent « password ». */
    public const PROVIDER = 'auth_provider';

    /** Rôle au moment de la connexion : s'il change, la session est fermée. */
    public const ROLE = 'auth_role';

    public const STARTED_AT = 'auth_started_at';

    /** Dernière visite : sert à fermer une session restée trop longtemps sans activité. */
    public const SEEN_AT = 'auth_seen_at';

    public static function start(Request $request, User $user, string $provider): void
    {
        // Une session ne passe jamais d'un compte à un autre.
        if (Auth::check() && Auth::id() !== $user->id) {
            self::end($request);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put([
            self::PROVIDER => $provider,
            self::ROLE => $user->role,
            self::STARTED_AT => now()->timestamp,
            self::SEEN_AT => now()->timestamp,
        ]);
    }

    public static function end(Request $request): void
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
