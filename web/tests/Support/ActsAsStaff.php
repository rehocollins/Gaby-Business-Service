<?php

namespace Tests\Support;

use App\Domain\Auth\Identity;
use App\Http\AccountSession;
use App\Models\User;

/** Comptes de l'équipe et sessions telles que les ouvre la connexion. */
trait ActsAsStaff
{
    protected function staffUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->refresh();
    }

    protected function signInAs(User $user, string $provider = Identity::PASSWORD): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user)->withSession([
            AccountSession::PROVIDER => $provider,
            AccountSession::ROLE => $user->role,
            AccountSession::STARTED_AT => now()->timestamp,
            AccountSession::SEEN_AT => now()->timestamp,
        ]);
    }
}
