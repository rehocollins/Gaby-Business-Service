<?php

namespace App\Domain\Staff;

/** Droits du catalogue et du stock, d'après le tableau de docs/administration.md. */
enum Ability: string
{
    case ManageCatalog = 'manage_catalog';   // catalogue, prix, catégories
    case AdjustStock = 'adjust_stock';
    case ViewStock = 'view_stock';

    public function allows(?Role $role): bool
    {
        return in_array($role, match ($this) {
            self::ManageCatalog, self::AdjustStock => [Role::Owner, Role::Manager],
            self::ViewStock => [Role::Owner, Role::Manager, Role::Preparer],
        }, true);
    }
}
