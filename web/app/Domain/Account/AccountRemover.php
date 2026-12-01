<?php

namespace App\Domain\Account;

/** Supprime le compte chez le fournisseur de connexion (Firebase). */
interface AccountRemover
{
    /** Un compte déjà absent compte comme supprimé. @throws \Throwable si la suppression n'a pas eu lieu */
    public function remove(string $uid): void;
}
