<?php

namespace App\Domain\Orders;

use RuntimeException;

/** Action refusée sur une commande : rien n'a été modifié. */
final class OrderActionRefused extends RuntimeException
{
    public const FORBIDDEN = 'forbidden';

    public const NOT_FOUND = 'not_found';

    public const TRANSITION_NOT_ALLOWED = 'transition_not_allowed';

    public const COURIER_REQUIRED = 'courier_required';

    public const PAYMENT_REQUIRED = 'payment_required'; // expédition : payée d'avance

    public const INVALID_COURIER = 'invalid_courier';

    public const REASON_REQUIRED = 'reason_required';

    /** La marchandise partie en livraison doit être revenue avant l'annulation. */
    public const GOODS_NOT_RETURNED = 'goods_not_returned';

    /** Un remboursement ne peut pas dépasser ce qui a été encaissé. */
    public const REFUND_EXCEEDS_PAID = 'refund_exceeds_paid';

    /** Même identifiant de demande, mais montant, moyen ou référence différents. */
    public const REQUEST_CONFLICT = 'request_conflict';

    /** La commande n'est plus celle affichée à l'écran. */
    public const CHANGED = 'changed';

    public const TOTAL_CHANGED = 'total_changed';

    public const INVALID_DATE = 'invalid_date';

    public const ATTEMPT_REASON_REQUIRED = 'attempt_reason_required';

    /** Le livreur doit dire ce qu'il a reçu, même zéro. */
    public const COLLECTION_REQUIRED = 'collection_required';

    public const DIFFERENCE_NOTE_REQUIRED = 'difference_note_required';

    public const LOT_HELD = 'lot_held';

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Action refusée : $reason");
    }
}
