# Décisions

[← Retour au README](../README.md)

## Décisions confirmées

| Sujet | Décision |
| --- | --- |
| Application mobile | **Flutter fait partie de la V1**, avec la boutique et l'administration web. La V1 vise Android ; iOS viendra ensuite. |
| Stock | **Séparé du magasin :** une quantité est réservée à la vente en ligne. |
| Variantes | Taille, couleur, poids ou conditionnement, chaque variante ayant ses prix et son stock. Cela suffit pour la V1 : ni lots composés, ni vente au poids libre. |
| Prix de gros | Quantité minimale atteinte **par variante**, sans mélange ; ouvert à tous. |
| Paiement | **Avant la livraison ou à la réception**, selon le cas, hors de la plateforme. Le paiement est suivi dans la commande. |
| Compte | Compte Google obligatoire pour commander. |
| Expiration | Une commande non payée et non confirmée expire après **48 h**. Maximum **3 commandes en attente** par client. |
| Visibilité | Prix de gros et quantités disponibles en ligne visibles par tous. |
| Paiement d'avance | Demandé **uniquement après confirmation** de la commande, pour éviter qu'un client paie une commande sur le point d'expirer. |
| Paiement et expiration | Une commande avec un paiement enregistré n'expire pas. |
| Trop-perçu | Signalé, notamment après une annulation ou une baisse du total, jusqu'à l'enregistrement du remboursement. La plateforme ne rembourse rien elle-même. |

Deux applications clientes demandent plus de développement et de tests : le budget et le calendrier doivent en tenir compte.

**À observer pendant l'essai :** les abandons liés à la connexion Google obligatoire.

## Question encore ouverte

| Sujet | Choix provisoire | À réévaluer |
| --- | --- | --- |
| Taille du catalogue au lancement et la première année (inconnue) | Solution simple : la recherche par mot-clé filtre le catalogue dans l'application. Elle convient à un petit catalogue (quelques centaines de produits au plus). | Quand le catalogue sera connu. Au-delà, prévoir un service de recherche. |

Le volume de commandes attendu est lui aussi inconnu.

## Pilotage à définir

| Sujet | Valeur |
| --- | --- |
| Budget de développement et coût mensuel acceptable | À définir |
| Date de l'essai et date de lancement | À définir |
| Équipe de développement et personne chargée de la maintenance | À définir |
| Responsable des commandes, des paiements et du stock, remplaçant, horaires | À définir |

## Critères de réussite à définir

Fixer une cible et une période de mesure avant le lancement.

| Indicateur | Cible |
| --- | --- |
| Commandes confirmées par semaine | À définir |
| Part des commandes expirées ou annulées | À définir |
| Délai de confirmation | À définir |
| Panier moyen et part gros/détail | À définir |
| Écarts constatés entre la réserve réelle et le stock en ligne | À définir |
| Part des commandes passées sur le web et sur Android | À mesurer |
| Seuil pour développer l'application iOS | À définir |
| Seuil pour ajouter le paiement Mobile Money intégré | À définir |

## Autres informations manquantes

- Numéro WhatsApp public et adresse à afficher dans le contact.
- Quartiers desservis, tarifs, montant de livraison gratuite et délais.
- Moyens de paiement acceptés et personne autorisée à encaisser et rembourser.
- Conditions d'annulation, de remboursement, de retour et d'échange, par type de produit.
- Durée de conservation des données des clients.
