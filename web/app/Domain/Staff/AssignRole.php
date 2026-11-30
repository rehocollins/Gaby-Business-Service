<?php

namespace App\Domain\Staff;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Donne ou retire un rôle à un compte désigné par son identifiant Firebase.
 * L'adresse e-mail ne sert jamais à désigner un compte : elle ne prouve rien.
 */
final class AssignRole
{
    public function handle(string $firebaseUid, Role $role, ?string $name = null, ?string $email = null): User
    {
        if (preg_match('/\A[A-Za-z0-9:_-]{1,128}\z/', $firebaseUid) !== 1) {
            throw new InvalidArgumentException('Identifiant Firebase invalide.');
        }
        $name = trim((string) $name);
        $email = trim((string) $email);
        if (mb_strlen($name) > 100 || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw new InvalidArgumentException('Nom trop long ou adresse e-mail invalide.');
        }

        return DB::transaction(function () use ($firebaseUid, $role, $name, $email) {
            // Première lecture, verrouillée : deux retraits simultanés ne peuvent pas supprimer le dernier propriétaire.
            $owners = User::where('role', Role::Owner->value)->whereNull('disabled_at')
                ->orderBy('id')->lockForUpdate()->pluck('id');

            $user = User::where('firebase_uid', $firebaseUid)->lockForUpdate()->first();

            if ($user === null) {
                if ($role === Role::Customer || $name === '') {
                    throw new InvalidArgumentException('Compte inconnu : pour le créer, indiquez un rôle du personnel et un nom.');
                }
                $user = new User(['firebase_uid' => $firebaseUid]);
            } elseif ($role !== Role::Owner && $owners->contains($user->id) && $owners->count() === 1) {
                throw new InvalidArgumentException('Il doit toujours rester au moins un propriétaire actif.');
            }

            $previous = $user->exists ? $user->role : null;
            if ($name !== '') {
                $user->name = $name;
            }
            if ($email !== '') {
                $user->email = $email;
            }
            $user->forceFill(['role' => $role->value])->save();

            // Ferme les sessions enregistrées en base ; le contrôle à chaque requête couvre les autres.
            DB::table('sessions')->where('user_id', $user->id)->delete();
            // Auteur vide : commande lancée sur le serveur.
            AuditLog::record(null, 'staff_role_set', 'user', $user->id, ['role' => $previous], ['role' => $role->value]);

            return $user->refresh();
        });
    }
}
