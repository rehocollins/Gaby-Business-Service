<?php

namespace App\Domain\Auth;

use App\Domain\Staff\ManageStaff;
use App\Domain\Staff\Role;
use App\Models\User;

/** Retrouve ou crée le compte MySQL d'une identité vérifiée. Seule une invitation du propriétaire donne un rôle. */
final class SignIn
{
    public function __construct(private readonly ManageStaff $staffMembers) {}

    /** @param  ?string  $invitation  repère du lien d'invitation, si la personne vient par là */
    public function handle(Identity $identity, ?string $invitation = null): User
    {
        // Un jeton ancien, même encore valide, ne suffit pas à ouvrir une session.
        if ($identity->authenticatedAt < now()->timestamp - (int) config('shop.login_max_age_seconds')) {
            throw new SignInRefused(SignInRefused::STALE_LOGIN);
        }
        if ($identity->uid === '' || strlen($identity->uid) > 128) {
            throw new SignInRefused(SignInRefused::INVALID_TOKEN);
        }

        $user = match ($identity->provider) {
            Identity::GOOGLE => $this->customer($identity),
            Identity::PASSWORD => $this->staff($identity, $invitation),
            default => throw new SignInRefused(SignInRefused::PROVIDER_NOT_ALLOWED),
        };

        if ($user->disabled_at !== null) {
            throw new SignInRefused(SignInRefused::ACCOUNT_DISABLED);
        }

        return $user;
    }

    /** Google : le compte est créé à la première connexion. */
    private function customer(Identity $identity): User
    {
        $email = $this->clean($identity->email, 255);
        $name = $this->clean($identity->name, 100) ?? ($email === null ? 'Client' : mb_substr(strstr($email, '@', true) ?: 'Client', 0, 100));

        // Lit d'abord, puis crée si besoin ; deux premières connexions simultanées ne créent qu'un compte.
        $user = User::firstOrCreate(['firebase_uid' => $identity->uid], ['name' => $name, 'email' => $email])->refresh();

        // Le profil d'un membre du personnel n'est pas modifié par une connexion Google.
        if ($user->disabled_at === null && $user->role === Role::Customer->value) {
            $user->fill(['name' => $name, 'email' => $email])->save();
        }

        return $user;
    }

    /** E-mail et mot de passe : réservé au personnel déjà enregistré, ou invité. Sans invitation, rien n'est créé. */
    private function staff(Identity $identity, ?string $invitation): User
    {
        $user = User::where('firebase_uid', $identity->uid)->first();

        // Une personne déjà dans l'équipe garde ses droits, même avec un lien : un lien ne les change jamais.
        if ($user === null || ! $this->isStaff($user)) {
            if ($invitation !== null) {
                return $this->staffMembers->accept($identity, $invitation);
            }
            throw new SignInRefused(SignInRefused::NOT_STAFF);
        }

        return $user;
    }

    private function isStaff(User $user): bool
    {
        $role = Role::tryFrom($user->role);

        return $role !== null && $role !== Role::Customer;
    }

    private function clean(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' || mb_strlen($value) > $max ? null : $value;
    }
}
