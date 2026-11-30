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
}
