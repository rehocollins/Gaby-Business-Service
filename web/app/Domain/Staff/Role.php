<?php

namespace App\Domain\Staff;

/** Rôles confirmés. Valeurs enregistrées dans users.role. */
enum Role: string
{
    case Customer = 'customer';
    case Owner = 'owner';
    case Manager = 'manager';
    case Preparer = 'preparer';   // préparateur-vendeur : ni prix, ni paiements, ni annulation
    case Courier = 'courier';

    public function label(): string
    {
        return match ($this) {
            self::Customer => __('Client'),
            self::Owner => __('Propriétaire'),
            self::Manager => __('Gérant'),
            self::Preparer => __('Préparateur-vendeur'),
            self::Courier => __('Livreur'),
        };
    }
}
