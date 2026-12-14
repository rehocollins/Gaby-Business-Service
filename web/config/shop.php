<?php

return [

    // Ouverture au public. Fermé par défaut ; lire docs/mise-en-ligne.md et lancer « php artisan shop:pret » avant.
    'online' => env('SHOP_ONLINE', false),

    // Photos des produits, rangées sur le serveur.
    'photos' => [
        'disk' => 'photos',
        'max_per_product' => 8,              // confirmé
        'max_bytes' => 10 * 1024 * 1024,     // les autres valeurs sont provisoires
        'max_pixels' => 30000000,
        'min_side' => 200,
        'large' => 1200,                     // plus grand côté, en pixels
        'thumb' => 400,
        'quality' => 82,
    ],

    // Images des catégories (bannières) : mêmes contrôles que les photos, en plus larges.
    'category_images' => ['large' => 1600, 'thumb' => 800],

    // Connexion (valeurs provisoires, à valider).
    'login_max_age_seconds' => 300,   // le jeton doit venir d'une connexion récente
    'sessions' => [
        // Clients (Google) : une seule connexion tant qu'ils reviennent.
        'customer' => ['idle_minutes' => 90 * 24 * 60, 'max_minutes' => 365 * 24 * 60],
        // Équipe (e-mail et mot de passe) : durée courte, ses comptes donnent accès à l'administration.
        'staff' => ['idle_minutes' => 120, 'max_minutes' => 12 * 60],
    ],

    // Numéro WhatsApp de la boutique : le propriétaire le règle dans l'espace équipe (Réglages).
    // Cette valeur du fichier .env ne sert que tant que rien n'y est enregistré. Jamais dans le code.
    'whatsapp_number' => env('SHOP_WHATSAPP_NUMBER'),

    // Lien de paiement en ligne SasPay, affiché sur la commande du client tant qu'il reste un solde.
    'saspay_link' => env('SHOP_SASPAY_LINK'),

    // Décisions confirmées.
    'max_pending_orders' => 3,
    'pending_expiry_hours' => 48,
    // Rappel à la boutique avant cette annulation (valeur proposée par les documents).
    'reminder_hours' => 12,

    // Commande sans compte : freine les fausses commandes. Valeur PROVISOIRE, volontairement large,
    // car beaucoup de clients mobiles partagent la même adresse Internet.
    'guest_orders_per_hour_per_ip' => 10,

    // Valeurs PROVISOIRES : les plafonds restent à définir par l'entreprise.
    'max_lines_per_order' => 50,
    'max_quantity_per_line' => 1000,

    // Moyens PROVISOIRES, à confirmer. La valeur indique si une référence est
    // obligatoire. Le moyen « report » entre commandes viendra avec les retours.
    'payment_methods' => [
        'cash' => false,
        'orange_money' => true,
        'mtn_momo' => true,
        'saspay' => true,
    ],

    // Garde-fou PROVISOIRE contre les fautes de frappe (FCFA, par écriture).
    'max_payment_amount' => 100_000_000,

    // Livraison à Yaoundé uniquement (décision confirmée).
    'country' => 'Cameroun',
    'city' => 'Yaoundé',
];
