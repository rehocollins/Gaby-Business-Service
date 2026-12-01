# Modèle de données

[← Retour au README](../README.md) · [Commandes](commandes.md) · [Sécurité](securite.md)

## Répartition des données

| Service | Ce qu'il conserve |
| --- | --- |
| **MySQL** | **Source de vérité :** catalogue, stock, paniers des clients connectés, commandes, paiements, paramètres, rôles ; ainsi que les sessions, le cache et la file de tâches de Laravel |
| Firebase Authentication | Identités et mots de passe |
| Disque du serveur | Photos des produits, en WebP (`web/storage/app/public/photos`) ; vidéos : rangement à décider |
| Cloud Firestore | Un seul document, `public/catalog` : signal de mise à jour du catalogue |
| Cloud Messaging | Envoi des notifications |

**Aucune donnée métier n'est copiée dans Firestore.** Il n'y a donc pas deux stocks ni deux versions d'une commande à synchroniser.

## Tables métier

Le schéma est créé par les **migrations Laravel**, avec le moteur InnoDB et le jeu de caractères `utf8mb4`. Les montants sont des entiers en FCFA. Les tables ont des dates de création et de modification quand c'est utile. Dans les tableaux, **serveur** désigne une valeur calculée par Laravel, jamais saisie dans un formulaire.

### Comptes et paramètres

| Table | Colonnes principales |
| --- | --- |
| `users` | `id`, `firebase_uid` (unique), `name`, `email`, `role` (client, propriétaire, gérant, préparateur-vendeur, livreur ; **serveur**), `disabled_at`, `email_offers_consent_at`, `whatsapp_offers_consent_at` (vides sans accord) |
| `staff_invitations` | Invitations **en attente** : `email` (unique), `name`, `role`, `token_hash` (empreinte du lien, unique), `invited_by`, `expires_at`. Effacée quand elle est acceptée ou annulée |
| `delivery_profiles` | `user_id` (unique) et coordonnées sauvegardées à la demande du client |
| `settings` | `key` (unique), `value` : `whatsapp_number`, `order_alert_email`, `payment_methods_shown`, `announcement_fr`, `announcement_en` (créés) ; `currency` (prévu) |
| `delivery_zones` | Zones de Yaoundé et destinations d’expédition : `kind` (`local` ou `shipping`), `any_city` (le client écrit sa ville), `name` (unique), `neighborhoods`, `fee`, `free_above` (facultatif), `delay_text`, `position`, `active` |
| `pickup_locations` | Points de retrait à Yaoundé : `name`, `address`, `preparation_delay`, `position`, `active` |
| `discount_codes` | `code` (unique), `type`, `value`, `min_subtotal`, `starts_on`, `ends_on`, `max_uses`, `max_uses_per_customer`, `used_count` (**serveur**), `active` |
| `device_tokens` | Jeton FCM (unique), navigateur, `user_id` éventuel |

Aucun mot de passe n'est enregistré dans MySQL. Le premier propriétaire est désigné par une commande Artisan exécutée sur le serveur, jamais par un formulaire public.

### Catalogue

| Table | Colonnes principales |
| --- | --- |
| `categories` | `parent_id` (vide au niveau 1), `name`, `slug` (unique), `position` |
| `category_product` | `product_id`, `category_id` ; unique |
| `products` | `primary_category_id`, `name`, `slug` (unique), `description`, `keywords`, `featured`, `video_path`, `video_poster_path`, `video_size`, `published`, `notified_at` (**serveur**), `deleted_at` |
| `product_images` | `product_id`, `path`, `position` (8 photos au plus par produit) |
| `product_attributes` | `product_id`, `name`, `value`, `highlighted` (caractéristique clé, 6 au plus), `position` |
| `product_options` | `product_id`, `name` (« Couleur », « Taille »…), `position` (3 options au plus) |
| `product_option_values` | `option_id`, `label`, `image_path` (facultatif), `position` |
| `variant_option_values` | `variant_id`, `option_value_id` |
| `related_products` | `product_id`, `related_product_id`, `position` |
| `product_variants` | `product_id`, `label`, `price`, `wholesale_price`, `min_wholesale_qty`, `stock` (**serveur**), `low_stock_threshold`, `active` |

- Chaque produit a au moins une variante. Un produit sans choix a une seule variante « Standard ».
- Une variante est une **combinaison** d'une valeur pour chaque option du produit (ex. « Noir » et « M »). Une combinaison est unique. `label` en est le résumé (« M / noir »), figé dans les commandes. Les valeurs doivent appartenir aux options du même produit.
- `stock` est la quantité disponible dans la réserve en ligne : un entier **jamais négatif**, à 0 à la création.
- Un produit sans prix de gros laisse `wholesale_price` et `min_wholesale_qty` vides.
- Le prix « à partir de » et la disponibilité sont calculés à partir des variantes actives : pas de copie à tenir à jour.
- Les catégories forment un arbre de **trois niveaux au maximum** : `parent_id` pointe vers une autre catégorie, sans suppression en cascade. Le niveau se déduit de la chaîne des parentes ([règles](categories.md)).
- Le nom est unique parmi les catégories d'une même parente. Au niveau 1, `parent_id` est vide et un index unique ordinaire ne suffit pas : l'unicité doit être garantie aussi à ce niveau, par exemple avec une colonne calculée.
- Un produit a une ou plusieurs catégories (`category_product`) ; `primary_category_id` est obligatoire et figure parmi elles, ce que le service vérifie dans la même transaction.
- Avant la suppression d'une catégorie, ses produits (y compris masqués) et ses sous-catégories sont déplacés. Un produit supprimé est seulement masqué (`deleted_at`), pour préserver l'historique.

### Avis et favoris

| Table | Colonnes principales |
| --- | --- |
| `reviews` | `product_id`, `user_id`, `order_id`, `rating` (1 à 5), `comment`, `status` (en attente, publié, refusé, masqué), `moderation_reason`, modérateur, dates ; unique par client et produit |
| `favorites` | `user_id`, `product_id` ; unique |

La note moyenne est calculée à partir des avis publiés. Le comparateur est gardé sur l'appareil, sans table. Les [règles](page-produit.md#fonctions-incluses-dans-la-v1) précisent qui peut écrire.

### Paniers et commandes

| Table | Colonnes principales |
| --- | --- |
| `delivery_profiles` (créée) | Coordonnées gardées à la demande du client |
| `cart_items` | `user_id`, `variant_id`, `quantity` (une ligne par variante) |
| `orders` | Voir ci-dessous |
| `order_items` | `order_id`, `product_id`, `variant_id`, `product_name`, `variant_label`, `quantity`, `retail_price`, `wholesale_price`, `min_wholesale_qty`, `unit_price`, `total` |
| `order_events` | Changements de statut et modifications : `order_id`, auteur, date, motif, avant, après |
| `payments` | `order_id`, `request_id`, `amount` (positif : encaissement ; négatif : remboursement), `method`, `reference`, `balance_after_paid` et `balance_after_due` (situation après l'écriture, pour les reçus), auteur, date |
| `stock_movements` | `variant_id`, `delta`, `reason`, `order_id` éventuel, auteur, `request_id` éventuel, date |

Colonnes de `orders` :

| Colonnes | Rôle |
| --- | --- |
| `number` | Numéro lisible et unique (`GBS-000123`), tiré de l'identifiant ; des sauts de numéros sont possibles |
| `user_id`, `request_id` | Client (**vide sans compte**) et identifiant de la demande |
| `to_inform_event_id`, `reminded_at` | Dernier changement pas encore annoncé au client ; date du rappel avant annulation (**serveur**) |
| `guest_token`, `guest_phone` | Sans compte : repère secret du navigateur et numéro WhatsApp réduit à ses chiffres |
| `fulfillment_method` | Livraison à domicile ou retrait |
| `contact`, `first_name`, `last_name`, `whatsapp_phone`, `secondary_phone`, `note` | Contact et destinataire |
| `country`, `city`, `neighborhood`, `landmark` | Adresse, vide pour un retrait |
| `delivery_zone_id`, `delivery_zone_name`, `delivery_base_fee`, `delivery_free_above`, `delivery_fee` | Conditions de livraison |
| `pickup_location_id`, `pickup_name`, `pickup_address` | Point de retrait |
| `billing_same`, `billing_address` | Adresse de facturation, détaillée seulement si elle diffère |
| `payment_choice` | Paiement à la réception ou d'avance |
| `discount_code_id`, `discount_code`, `discount_terms`, `discount_amount` | Réduction et conditions figées |
| `subtotal`, `total` | Montants calculés par le serveur |
| `status`, `cancel_reason` | Statut et motif d'annulation |
| `amount_paid` | Montant net encaissé, 0 à la création ; l'état du paiement s'en déduit ([règles](commandes.md#paiements)) |
| `expires_at` | Échéance d'une commande en attente |

Les noms, prix et conditions de livraison sont **figés dans la commande** : un changement du catalogue ne modifie pas les commandes passées.

### Équipe, retours, livraisons, lots et contenus

| Table ou colonne | Contenu |
| --- | --- |
| `audit_logs` | Actions sensibles : auteur, action, objet, avant, après, date |
| `returns` | `number`, `order_id`, `request_id` (unique), `status`, `reason`, `decision_note`, `merchandise_amount`, `delivery_refund` et son motif, `received_at` (traité une seule fois), auteurs |
| `return_items` | `return_id`, `order_item_id`, `quantity`, `reason_type` (boutique ou client), `condition`, `amount` |
| `orders` (ajouts) | `returned_amount`, `cancellation_fee` (**serveur**), `courier_id`, `delivery_date`, `delay_text`, `terms_version_id` |
| `payments` (précision) | `method` inclut « report » ; `reference` commune aux deux écritures d'un report |
| `delivery_attempts` | `order_id`, livreur, résultat, motif, date |
| `courier_collections` | `order_id` (une déclaration par commande), livreur, reste à encaisser à la livraison, montant et moyen déclarés, validation, montant reçu, explication d'un écart, `payment_id` (un seul) |
| `customer_notices` | `order_id`, événement, auteur et date du marquage « prévenu » |
| `message_templates` | Textes des messages WhatsApp |
| `stock_lots` | `variant_id`, `lot_number` (unique par variante), `expires_on`, `quantity` (non signée), `blocked_at` et motif, `expired_at` (créée) |
| `order_item_lots` | `order_item_id`, `lot_id`, `quantity`, `returned_quantity` (créée) |
| `products` (ajouts) | `tracks_lots`, `min_days_before_expiry` |
| `product_variants` (ajout) | `sku` (unique, facultatif hors import) |
| `products` (import) | `reference` (unique, facultative hors import), pour regrouper les variantes |
| `banners` | Image, texte alternatif, titre, lien interne, position, jours de début et de fin, active (créée) |
| `pages` et `page_versions` | Identifiant de page, brouillon, versions publiées |
| `home_features` | Catégories et produits mis en avant, avec leur ordre |
| `imports` | Nom et contenu du fichier, auteur, résultat et date d'application (un import ne s'applique qu'une fois) |

- `returned_amount` ne dépasse jamais `total` ; `cancellation_fee` non plus.
- Les retours, lots et reports sont écrits en transaction, avec verrouillage : client, commandes par identifiant croissant, code, variantes puis lots par identifiant croissant.
- Pour un produit suivi par lot, `stock` reste égal à la somme des quantités vendables de ses lots ([règles](lots-peremption.md)).

## Contraintes d'intégrité

| Contrainte | Effet |
| --- | --- |
| Clés étrangères | Aucune ligne orpheline ; pas de suppression en cascade de l'historique des commandes et des paiements |
| Unique `orders (user_id, request_id)` | Pas de commande en double |
| Unique `orders (guest_token, request_id)` | Pas de commande en double sans compte |
| Unique `payments (order_id, request_id)` | Un paiement n'est compté qu'une fois |
| Unique `stock_movements (request_id)` | Un ajustement manuel n'est appliqué qu'une fois |
| Colonnes non signées | `stock` et `amount_paid` ne deviennent pas négatifs ; le service vérifie aussi avant d'écrire |

## Transactions et concurrence

- Les commandes, paiements et mouvements de stock sont écrits dans une **transaction SQL** : tout réussit ou rien n'est enregistré.
- Les lignes concernées sont **verrouillées** (`lockForUpdate`) avant lecture puis modification.
- Verrouiller toujours dans le même ordre — client, commande, code de réduction, puis variantes par identifiant croissant — pour limiter les interblocages, et rejouer la transaction si l'un se produit.
- `CreateOrder` verrouille aussi les **produits en lecture partagée, avant les variantes**, puis la zone ou le point de retrait. Une lecture ordinaire pourrait montrer un produit encore publié alors qu'il vient d'être retiré pendant l'attente d'un verrou.
- Les actions du personnel (statut, livreur, annulation) verrouillent l'auteur en lecture partagée, pour relire son rôle, puis la commande, puis les variantes. La base refuse en plus, par une clé unique, une seconde remise en stock pour la même commande et la même variante.
- L'utilisation d'un code est vérifiée et comptée avec sa ligne verrouillée.
- Dans `CreateOrder`, le verrou de la ligne du client est la **première lecture de la transaction**. Avec l'isolation par défaut de MySQL (`REPEATABLE READ`), une lecture ordinaire faite avant ce verrou fige ce que la transaction voit : le comptage des commandes en attente ignore alors celles validées entre-temps. À l'[essai technique](installation.md#résultats-de-lessai) (MySQL 8.4.9), cet ordre a laissé passer **6 commandes au lieu de 3** à chacun des 5 tours.
- Aucun appel à Firebase pendant une transaction : les effets extérieurs partent **après validation**, par la file de tâches.

## Services Laravel

La logique métier est placée dans des services testables, appelés par les contrôleurs, les composants Livewire et les tâches planifiées.

| Service ou tâche | Rôle |
| --- | --- |
| `CreateOrder` | Contrôler, calculer et créer une commande sans doublon |
| `UpdateOrder` | Modifier une commande et ajuster le stock (administrateur) |
| `UpdateOrderStatus` | Appliquer les passages de statut autorisés, hors annulation (administrateur) |
| `CancelOrder` | Annuler et rétablir le stock une seule fois (administrateur ou expiration) |
| `ExpireOrders` | Annuler les commandes en attente, sans paiement, après 48 h (tâche planifiée) |
| `RecordPayment` | Enregistrer un encaissement ou un remboursement, sans double application (administrateur) |
| `AdjustStock` | Ajouter à la réserve en ligne, en retirer ou la corriger, sans double application (administrateur) |
| `ManageCategory` | Créer, modifier, déplacer et supprimer les catégories (administrateur) |
| `SubmitReview` | Vérifier l'achat livré, créer ou modifier un avis en attente |
| `ModerateReview` | Publier, refuser ou masquer un avis (administrateur) |
| `ManageFavorites` | Ajouter et retirer les favoris du client connecté |
| `ManageStaff` | Inviter par e-mail, accepter l'invitation, changer ou retirer les droits (propriétaire) ; désactiver un compte reste à faire |
| `ProcessReturn` | Créer, décider et recevoir un retour ; calculer le montant et le stock (créé) |
| `TransferCredit` | Reporter une somme à rembourser sur une autre commande du même client |
| `NotifyStaffNewOrder` | Alerter le personnel, et rappeler avant l'expiration (file et tâche planifiée) |
| `ManageDelivery` | Attribuer un livreur, enregistrer les tentatives |
| `ValidateCollection` | Vérifier une déclaration de livreur et enregistrer le paiement une fois |
| `ExpireLots` | Retirer du stock les lots arrivés à leur limite (tâche quotidienne) |
| `ImportProducts` | Contrôler puis importer un fichier de produits |
| `PublishProduct` | Publier ou dépublier un produit |
| `SignalCatalogChange` | Mettre à jour `public/catalog` dans Firestore (file de tâches) |
| `NotifyNewProduct` | Notifier à la première publication (file de tâches) |
| `RegisterDevice` | Enregistrer un jeton et l'abonner au sujet des nouveautés |
| `DeleteAccount` | Traiter la suppression d'un compte |

**Notification unique :** `PublishProduct` renseigne `notified_at` dans la transaction de première publication, puis place l'envoi dans la file. Dépublier puis republier ne renvoie rien. L'envoi n'est pas relancé automatiquement, pour éviter les doublons : un échec est journalisé.

## Aperçu des liens

Les pages produit sont générées par Laravel : elles contiennent directement le nom et la photo du produit dans leurs balises de partage. Un produit non publié renvoie une page introuvable et ne révèle rien.

## Catalogue à jour

- Les pages affichent les données de MySQL au chargement.
- Quand le catalogue change, `SignalCatalogChange` incrémente `public/catalog`. Une page ouverte écoute ce document et propose d'**actualiser**.
- Si ce signal échoue, la tâche est relancée. La boutique reste juste au rechargement : seul l'avertissement manque.
- La validation d'une commande relit toujours les prix et le stock actuels.

## Recherche et filtres

La recherche et les filtres sont faits en SQL, avec pagination. Choisir un classement de caractères insensible aux majuscules et aux accents, et le vérifier avec des mots comme « pèbè ». Ajouter les index utiles. Une recherche plus avancée sera envisagée seulement si les essais en montrent le besoin.
