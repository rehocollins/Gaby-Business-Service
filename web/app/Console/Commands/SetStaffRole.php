<?php

namespace App\Console\Commands;

use App\Domain\Staff\AssignRole;
use App\Domain\Staff\Role;
use Illuminate\Console\Command;
use InvalidArgumentException;

/** Seul moyen de créer le premier propriétaire : à lancer sur le serveur. */
class SetStaffRole extends Command
{
    protected $signature = 'staff:role
        {uid : Identifiant du compte (« User UID ») affiché dans Firebase Authentication}
        {role : owner, manager, preparer, courier, ou customer pour retirer les droits}
        {--name= : Nom, obligatoire pour un nouveau compte}
        {--email= : Adresse e-mail, facultative}';

    protected $description = 'Donne ou retire un rôle du personnel, et ferme les sessions du compte';

    public function handle(AssignRole $assignRole): int
    {
        $role = Role::tryFrom((string) $this->argument('role'));
        if ($role === null) {
            $this->error('Rôle inconnu. Valeurs : '.implode(', ', array_column(Role::cases(), 'value')));

            return self::FAILURE;
        }

        try {
            $user = $assignRole->handle((string) $this->argument('uid'), $role, $this->option('name'), $this->option('email'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Rôle enregistré pour le compte n° {$user->id} : {$user->role}.");

        return self::SUCCESS;
    }
}
