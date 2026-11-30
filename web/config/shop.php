<?php

return [
    // Décisions confirmées.
    'max_pending_orders' => 3,
    'pending_expiry_hours' => 48,

    // Valeurs PROVISOIRES : les plafonds restent à définir par l'entreprise.
    'max_lines_per_order' => 50,
    'max_quantity_per_line' => 1000,

    // Livraison à Yaoundé uniquement (décision confirmée).
    'country' => 'Cameroun',
    'city' => 'Yaoundé',
];
