# Gestion des livraisons

[← Retour au README](../README.md) · [Page de livraison](page-livraison.md) · [Équipe et alertes](administration.md)

**Livraison** à Yaoundé ; **expédition** vers les autres villes, payée d'avance ([règles](commandes.md#expédition-hors-de-yaoundé)). Le suivi du transporteur n'est pas géré par la plateforme. La suite concerne la livraison à Yaoundé. La règle des deux tentatives est **confirmée** ; les autres règles sont des propositions.

## Attribution et délai

- Chaque zone affiche un **délai annoncé** (texte, ex. « 24 à 48 h »), figé dans la commande. Il est indicatif et part de la confirmation.
- Un livreur est attribué à une commande confirmée, avec une date prévue.
- Le passage à « en livraison » exige un livreur attribué.
- Le livreur a une page simple pour téléphone : sa liste du jour, les boutons d'appel et de WhatsApp, l'adresse, le repère et le montant à encaisser.

## Résultat d'une tentative

| Résultat | Effet |
| --- | --- |
| Livrée | La commande passe à « livrée » |
| Client absent ou injoignable | Tentative enregistrée ; la commande reste « en livraison » |
| Refusée par le client | Tentative et motif enregistrés ; décision du gérant |
| Autre échec | Tentative et motif enregistrés |

Après un échec, le gérant ou le préparateur [prévient le client](administration.md#informer-le-client) et replanifie. Pour annuler, la marchandise doit d'abord **être revenue** ; le stock est alors rétabli une seule fois. Les éventuels frais suivent les [règles d'annulation](retours.md#annulation-après-un-échec-de-livraison).

**Deux tentatives :** après un premier échec pour client absent ou injoignable, une nouvelle date est proposée. Après le second, le **gérant décide** d'annuler ou non (le propriétaire le peut aussi) ; rien n'est annulé automatiquement.

## Argent encaissé par le livreur

1. À la livraison, le livreur **déclare** le montant reçu et le moyen (espèces, Orange Money, MTN MoMo).
2. Cette déclaration **ne marque pas la commande comme payée**.
3. Le gérant ou le propriétaire vérifie la réception réelle, puis valide : le paiement est enregistré **une seule fois**.
4. En cas d'écart, il enregistre le montant réellement reçu et note la différence.

Un récapitulatif **par livreur et par jour** montre : montants à encaisser, déclarés, validés, écarts et sommes pas encore remises. L'argent destiné à la boutique envoyé par Mobile Money doit aller sur le compte de la boutique.

Au retrait en boutique, le paiement est enregistré par une personne autorisée à le faire.

## Tests à réussir

- [ ] « En livraison » refusé sans livreur
- [ ] Un livreur ne peut agir que sur ses commandes ; il perd l'accès après réattribution
- [ ] Échec puis nouvelle tentative : historique complet, aucun stock modifié
- [ ] Déclaration répétée ou validation répétée : un seul paiement
- [ ] Écart entre montant déclaré et reçu visible dans le récapitulatif
