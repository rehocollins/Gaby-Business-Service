# Modèle de données

[← Retour au README](../README.md) · [Commandes](commandes.md) · [Sécurité](securite.md)

## `products/{productId}`

| Champ | Type | Rôle |
| --- | --- | --- |
| `name` | texte | Nom du produit |
| `categoryId` | texte | Catégorie |
| `description` | texte | Description |
| `images` | liste de textes | Jusqu'à 5 photos |
| `published` | booléen | Visible côté client ou non |
| `priceFrom` | entier | Plus petit prix de détail des variantes actives (**serveur**) |
| `inStock` | booléen | Au moins une variante active disponible (**serveur**) |
| `notifiedAt` | horodatage | Notification de première publication prise en charge (**serveur**) |
| `createdAt`, `updatedAt` | horodatage | Suivi |

## `products/{productId}/variants/{variantId}`

Chaque produit a au moins une variante. Un produit sans choix a une seule variante « Standard ».

| Champ | Type | Rôle |
| --- | --- | --- |
| `label` | texte | Taille, couleur, poids ou conditionnement (ex. « 100 g », « M / noir ») |
| `price` | entier | Prix de détail (FCFA) |
| `wholesalePrice` | entier | Prix de gros (FCFA) |
| `minWholesaleQty` | entier | Quantité minimale pour le prix de gros |
| `stock` | entier | Quantité disponible dans la réserve en ligne, 0 à la création (**serveur**) |
| `lowStockThreshold` | entier | Seuil d'alerte |
| `active` | booléen | Proposée à la vente ou non |

Un produit sans prix de gros laisse `wholesalePrice` et `minWholesaleQty` vides.

Supprimer un produit ne supprime pas automatiquement ses variantes dans Firestore : la suppression doit les traiter aussi. Pour garder un historique clair, préférer la dépublication.

## Autres collections

| Collection | Contenu |
| --- | --- |
| `categories/{id}` | `name`, `order` |
| `deliveryZones/{id}` | `name` (quartier), `fee`, `freeAbove` (facultatif) |
| `settings/store` | `whatsappNumber`, `currency`, `minAndroidVersion` (lecture publique : aucune donnée privée) |
| `admins/{uid}` | `active: true` |
| `orders/{id}` | Voir ci-dessous |
| `orders/{id}/history/{eventId}` | Changements de statut et modifications : auteur, date, motif, avant, après |
| `orders/{id}/payments/{requestId}` | `amount` (positif : encaissement ; négatif : remboursement), `method`, `reference`, auteur, date |
| `stockMovements/{id}` | `productId`, `variantId`, `delta`, `reason`, `orderId` éventuel, auteur, date |
| `carts/{userId}` | `items` (`productId`, `variantId`, `quantity`), `updatedAt` |
| `deviceTokens/{id}` | Jeton FCM, plateforme, `userId` éventuel, date de mise à jour |
| `counters/orders` | Dernier numéro de commande attribué |

## `orders/{id}`

| Champ | Rôle |
| --- | --- |
| `number` | Numéro lisible (`GBS-000123`) |
| `userId`, `requestId` | Client et identifiant de la demande ; leur combinaison empêche les doublons |
| `customer` | `name`, `phone`, `landmark`, `note` |
| `items` | `productId`, `variantId`, `productName`, `variantLabel`, `quantity`, `retailPrice`, `wholesalePrice`, `minWholesaleQty`, `unitPrice`, `total` |
| `delivery` | `zoneId`, `zoneName`, `baseFee`, `freeAbove`, `fee` |
| `subtotal`, `total` | Montants calculés par le serveur |
| `status`, `cancelReason` | Statut et motif d'annulation |
| `amountPaid` | Montant net encaissé, 0 à la création ; l'état du paiement s'en déduit ([règles](commandes.md#paiements)) |
| `createdAt`, `expiresAt`, `updatedAt` | Suivi |

Les noms, prix et conditions de livraison sont **figés dans la commande** : un changement du catalogue ne modifie pas les commandes passées.

## Cloud Functions

| Fonction | Rôle |
| --- | --- |
| `createOrder` | Contrôler, calculer et créer une commande sans doublon |
| `updateOrder` | Modifier une commande et ajuster le stock (administrateur) |
| `updateOrderStatus` | Appliquer les passages de statut autorisés, hors annulation (administrateur) |
| `cancelOrder` | Annuler et rétablir le stock une seule fois (administrateur) |
| `expireOrders` | Annuler les commandes en attente, sans paiement, après 48 h (tâche planifiée) |
| `recordPayment` | Enregistrer un encaissement ou un remboursement, sans double application (administrateur) |
| `adjustStock` | Ajouter à la réserve en ligne, en retirer ou la corriger, sans double application (administrateur) |
| `syncProductSummary` | Tenir à jour `priceFrom` et `inStock` |
| `registerDevice` | Enregistrer un jeton et l'abonner au sujet des nouveautés |
| `notifyNewProduct` | Notifier à la première publication |
| `productPage` | Servir les pages produit avec les informations d'aperçu des liens |
| `deleteAccount` | Traiter la suppression d'un compte |

**Notification unique :** `notifyNewProduct` réserve `notifiedAt` dans une transaction avant l'envoi. Dépublier puis republier ne renvoie rien. Si l'envoi échoue après la réservation, il n'est pas relancé automatiquement : l'erreur est journalisée.

**Aperçu des liens :** les robots d'aperçu n'exécutent généralement pas JavaScript. Firebase Hosting redirige donc `/p/**` vers `productPage`, qui renvoie la page de l'application avec le nom et la photo du produit dans ses balises de partage. Un produit non publié ne doit rien révéler.

## Compatibilité avec l'application mobile

Tous les utilisateurs ne mettent pas l'application à jour tout de suite. Les Cloud Functions et le modèle de données doivent rester **compatibles avec les versions encore installées**. Pour un changement incompatible, prévoir un message de mise à jour obligatoire, dès la première version de l'application (version minimale lue dans un document public).

## Recherche et filtres

Firestore en mode standard n'offre pas de recherche plein texte. La taille du catalogue est encore [inconnue](decisions.md#question-encore-ouverte). Pour un petit catalogue, l'application charge les produits publiés et filtre par mot-clé, sans tenir compte des accents ni des majuscules. Cette approche est à revoir si le temps de chargement ou le nombre de lectures augmente.
