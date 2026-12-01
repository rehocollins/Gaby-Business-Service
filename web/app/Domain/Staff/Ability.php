<?php

namespace App\Domain\Staff;

/** Droits du catalogue, du stock et des réglages, d'après le tableau de docs/administration.md. */
enum Ability: string
{
    case ManageCatalog = 'manage_catalog';   // catalogue, prix, catégories
    case AdjustStock = 'adjust_stock';
    case ViewStock = 'view_stock';
    case ManageSettings = 'manage_settings'; // WhatsApp et e-mail : ils décident où arrivent les commandes
    case ExportOrders = 'export_orders';     // le fichier emporte les coordonnées des clients
    case ManageDelivery = 'manage_delivery'; // zones, tarifs et points de retrait

    public function allows(?Role $role): bool
    {
        return in_array($role, match ($this) {
            self::ManageCatalog, self::AdjustStock, self::ExportOrders, self::ManageDelivery => [Role::Owner, Role::Manager],
            self::ViewStock => [Role::Owner, Role::Manager, Role::Preparer],
            self::ManageSettings => [Role::Owner],
        }, true);
    }
}
