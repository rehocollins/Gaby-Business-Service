<?php

return [

    // Connexion (valeurs provisoires, à valider).
    'login_max_age_seconds' => 300,   // le jeton doit venir d'une connexion récente
    'session_max_hours' => 12,        // durée maximale, même avec une activité continue
    // Décisions confirmées.
    'max_pending_orders' => 3,
    'pending_expiry_hours' => 48,

    // Valeurs PROVISOIRES : les plafonds restent à définir par l'entreprise.
    'max_lines_per_order' => 50,
    'max_quantity_per_line' => 1000,

    // Moyens PROVISOIRES, à confirmer. La valeur indique si une référence est
    // obligatoire. Le moyen « report » entre commandes viendra avec les retours.
    'payment_methods' => [
        'cash' => false,
        'orange_money' => true,
        'mtn_momo' => true,
    ],

    // Garde-fou PROVISOIRE contre les fautes de frappe (FCFA, par écriture).
    'max_payment_amount' => 100_000_000,

    // Livraison à Yaoundé uniquement (décision confirmée).
    'country' => 'Cameroun',
    'city' => 'Yaoundé',
];
