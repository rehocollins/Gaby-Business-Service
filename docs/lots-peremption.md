# Lots et dates de péremption

[← Retour au README](../README.md) · [Modèle de données](modele-donnees.md) · [Décisions](decisions.md)

Pour les produits qui en ont besoin, notamment les **épices Gaby Spices** et les **cosmétiques**. Le délai d’arrêt de la vente réglé par produit est **confirmé** ; les autres règles sont des **propositions**. Les obligations d'étiquetage, de traçabilité et de rappel sont à vérifier.

## Principe

- Le suivi est activé **produit par produit**. Les autres produits gardent un stock simple.
- Chaque lot a un numéro, une date de péremption, la quantité disponible et un état : actif ou bloqué.
- **Le stock d'une variante suivie est toujours égal à la somme des quantités disponibles de ses lots vendables.** Toute variation met à jour les deux dans la même transaction.
- Activer le suivi sur un produit qui a déjà du stock demande de répartir **toutes** ses unités en lots. Il n'est pas possible tant que des commandes de ce produit sont en cours.

## Vente

- Le serveur prélève d'abord le lot dont la **péremption est la plus proche**. Une commande peut utiliser plusieurs lots.
- Un lot n'est plus vendu s'il lui reste moins que la **durée minimale** réglée pour le produit.
- La commande garde les lots utilisés : le préparateur voit lesquels prendre sur l'étagère, et la boutique retrouve les clients concernés.

## Retraits du stock

| Cas | Effet |
| --- | --- |
| Lot trop proche de la péremption ou périmé | Une tâche quotidienne retire ses unités disponibles du stock, avec un mouvement « péremption » |
| Lot bloqué (problème de qualité) | Ses unités disponibles sortent immédiatement du stock vendable |
| Commande en cours contenant un lot périmé ou bloqué | Signalée au personnel, qui la modifie ou l'annule ; elle ne peut pas partir en livraison ni être remise au client |
| Annulation | Les unités reviennent dans leur lot ; elles ne redeviennent vendables que si le lot l'est encore |

La validation d'une commande vérifie elle-même la date, même si la tâche quotidienne a du retard.

## Rappel d'un lot

1. Bloquer le lot.
2. Afficher les commandes qui l'ont reçu ou réservé, avec les contacts utiles.
3. Prévenir les clients concernés et noter qui a été joint.
4. Traiter les [retours](retours.md) et isoler les produits.

## Alertes

L'accueil de l'administration signale les lots qui arrivent à leur limite de vente. Le délai d'alerte est réglable.

## Tests à réussir

- [ ] Le stock reste égal à la somme des lots après vente, annulation, retour, ajustement et péremption
- [ ] Le lot le plus proche de la péremption est pris en premier ; un lot périmé n'est jamais vendu
- [ ] Deux commandes simultanées sur les dernières unités d'un lot
- [ ] Lot bloqué : plus de vente, commandes concernées signalées et retenues
- [ ] La recherche par lot retrouve toutes les commandes concernées
- [ ] Tâche de péremption exécutée deux fois : aucun double retrait
