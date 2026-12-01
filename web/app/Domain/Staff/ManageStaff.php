<?php

namespace App\Domain\Staff;

use App\Domain\Auth\Identity;
use App\Domain\Auth\SignInRefused;
use App\Domain\Catalog\CatalogRefused;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Les personnes de l'équipe, gérées par le propriétaire.
 *
 * Une adresse e-mail seule ne donne aucun droit : il faut le lien d'invitation (remis par le
 * propriétaire) ET un compte Firebase qui a prouvé que l'adresse est bien la sienne. Sans la
 * preuve, n'importe qui pourrait créer un compte avec l'adresse invitée ; sans le lien, celui
 * qui l'aurait créé d'avance profiterait du clic de confirmation de la vraie personne.
 */
final class ManageStaff
{
    /** Droits qu'on peut donner depuis la boutique. Un propriétaire se crée sur le serveur (staff:role). */
    public const ASSIGNABLE = [Role::Manager, Role::Preparer, Role::Courier];

    public const VALID_DAYS = 7;

    /** @return string le repère secret du lien : il n'est montré qu'une fois */
    public function invite(int $actorId, string $name, string $email, string $role): string
    {
        return DB::transaction(function () use ($actorId, $name, $email, $role) {
            StaffGuard::authorize($actorId, Ability::ManageStaff);

            $name = trim((string) preg_replace('/\s+/u', ' ', $name));
            $email = mb_strtolower(trim($email));
            if ($name === '' || mb_strlen($name) > 100) {
                throw new CatalogRefused('Écrivez le nom de la personne (100 caractères au plus).', 'staff_name');
            }
            if (mb_strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new CatalogRefused('Adresse e-mail non valide.', 'staff_email');
            }
            $role = $this->assignable($role, 'staff_role');
            if (DB::table('users')->where('email', $email)->where('role', '!=', Role::Customer->value)->whereNull('disabled_at')->exists()) {
                throw new CatalogRefused('Cette adresse est déjà dans l’équipe : changez ses droits dans la liste.', 'staff_email');
            }

            // Une nouvelle invitation remplace l'ancienne : son lien ne marche plus.
            DB::table('staff_invitations')->where('email', $email)->delete();
            $token = Str::random(40);
            $id = DB::table('staff_invitations')->insertGetId([
                'email' => $email, 'name' => $name, 'role' => $role->value, 'token_hash' => hash('sha256', $token),
                'invited_by' => $actorId, 'expires_at' => now()->addDays(self::VALID_DAYS),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            AuditLog::record($actorId, 'staff_invited', 'staff_invitation', $id, null, ['role' => $role->value]);

            return $token;
        });
    }

    public function cancel(int $actorId, int $invitationId): void
    {
        DB::transaction(function () use ($actorId, $invitationId) {
            StaffGuard::authorize($actorId, Ability::ManageStaff);
            if (DB::table('staff_invitations')->where('id', $invitationId)->delete() === 1) {
                AuditLog::record($actorId, 'staff_invitation_cancelled', 'staff_invitation', $invitationId);
            }
        });
    }

    /** Change les droits d'une personne, ou les retire (« customer »). Effet immédiat. */
    public function changeRole(int $actorId, int $userId, string $role): void
    {
        DB::transaction(function () use ($actorId, $userId, $role) {
            StaffGuard::authorize($actorId, Ability::ManageStaff);
            $new = $role === Role::Customer->value ? Role::Customer : $this->assignable($role, 'member');
            $user = User::whereKey($userId)->lockForUpdate()->first();
            if ($user === null || $user->role === Role::Customer->value) {
                throw new CatalogRefused('Cette personne n’est plus dans l’équipe.', 'member');
            }
            // Ni soi-même ni un autre propriétaire : il en reste ainsi toujours un.
            if ($user->role === Role::Owner->value) {
                throw new CatalogRefused('Un propriétaire ne se modifie pas ici.', 'member');
            }
            $previous = $user->role;
            $user->forceFill(['role' => $new->value])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            AuditLog::record($actorId, 'staff_role_set', 'user', $user->id, ['role' => $previous], ['role' => $new->value]);
        });
    }

    /** Désactive ou réactive le compte d'un membre : désactivé, il ne peut plus se connecter du tout. */
    public function setDisabled(int $actorId, int $userId, bool $disabled): void
    {
        DB::transaction(function () use ($actorId, $userId, $disabled) {
            StaffGuard::authorize($actorId, Ability::ManageStaff);
            $user = User::whereKey($userId)->lockForUpdate()->first();
            if ($user === null || $user->role === Role::Customer->value) {
                throw new CatalogRefused('Cette personne n’est plus dans l’équipe.', 'member');
            }
            if ($user->role === Role::Owner->value) {
                throw new CatalogRefused('Un propriétaire ne se modifie pas ici.', 'member');
            }
            if (($user->disabled_at !== null) === $disabled) {
                return;
            }
            $user->forceFill(['disabled_at' => $disabled ? now() : null])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            AuditLog::record($actorId, $disabled ? 'staff_disabled' : 'staff_enabled', 'user', $user->id);
        });
    }

    /** @return Collection<int, object> les membres dont le compte est désactivé */
    public function disabledMembers(): Collection
    {
        return DB::table('users')->where('role', '!=', Role::Customer->value)->whereNotNull('disabled_at')->orderBy('name')->get(['id', 'name', 'email', 'role']);
    }

    /** La personne invitée se connecte avec le lien : son compte reçoit les droits prévus. */
    public function accept(Identity $identity, string $token): User
    {
        return DB::transaction(function () use ($identity, $token) {
            $invitation = DB::table('staff_invitations')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            // Celui qui a invité doit toujours avoir le droit de le faire.
            $inviter = $invitation === null ? null : DB::table('users')->where('id', $invitation->invited_by)->whereNull('disabled_at')->first();
            if ($invitation === null || $invitation->expires_at <= now()->toDateTimeString()
                || ! Ability::ManageStaff->allows(Role::tryFrom((string) $inviter?->role))) {
                throw new SignInRefused(SignInRefused::INVITATION_INVALID);
            }
            if (mb_strtolower((string) $identity->email) !== $invitation->email) {
                throw new SignInRefused(SignInRefused::INVITATION_EMAIL);
            }
            if (! $identity->emailVerified) {
                throw new SignInRefused(SignInRefused::EMAIL_NOT_VERIFIED);
            }

            $user = User::where('firebase_uid', $identity->uid)->lockForUpdate()->first() ?? new User(['firebase_uid' => $identity->uid]);
            if ($user->disabled_at !== null) {
                throw new SignInRefused(SignInRefused::ACCOUNT_DISABLED);
            }
            $previous = $user->exists ? $user->role : null;
            $user->fill(['name' => $invitation->name, 'email' => $invitation->email]);
            $user->forceFill(['role' => $invitation->role])->save();

            DB::table('staff_invitations')->where('id', $invitation->id)->delete(); // un lien ne sert qu'une fois
            DB::table('sessions')->where('user_id', $user->id)->delete();
            AuditLog::record($user->id, 'staff_invitation_accepted', 'user', $user->id, ['role' => $previous], ['role' => $invitation->role]);

            return $user->refresh();
        });
    }

    public function pending(string $token): bool
    {
        return DB::table('staff_invitations')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->exists();
    }

    /** @return Collection<int, object> les personnes qui ont des droits, propriétaires d'abord */
    public function members(): Collection
    {
        return DB::table('users')->where('role', '!=', Role::Customer->value)->whereNull('disabled_at')
            ->orderByRaw('role <> ?', [Role::Owner->value])->orderBy('name')->get(['id', 'name', 'email', 'role']);
    }

    /** @return Collection<int, object> */
    public function invitations(): Collection
    {
        return DB::table('staff_invitations')->where('expires_at', '>', now())->orderBy('name')->get(['id', 'name', 'email', 'role', 'expires_at']);
    }

    private function assignable(string $role, string $field): Role
    {
        $found = Role::tryFrom($role);
        if ($found === null || ! in_array($found, self::ASSIGNABLE, true)) {
            throw new CatalogRefused('Choisissez les droits : Gérant, Préparateur-vendeur ou Livreur.', $field);
        }

        return $found;
    }
}
