<?php

namespace App\Domain\Orders;

use RuntimeException;

/** Commande refusée : rien n'a été enregistré. */
final class OrderRejected extends RuntimeException
{
    public const ACCOUNT_DISABLED = 'account_disabled';

    public const PENDING_LIMIT = 'pending_limit';

    /** Un article, un prix, le stock ou le total a changé : le client doit revérifier. */
    public const CART_CHANGED = 'cart_changed';

    public const DELIVERY_UNAVAILABLE = 'delivery_unavailable';

    /** Les conditions de vente ont été republiées depuis l'affichage de la page. */
    public const TERMS_CHANGED = 'terms_changed';

    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(public readonly string $reason, public readonly array $details = [])
    {
        parent::__construct("Commande refusée : $reason");
    }
}
