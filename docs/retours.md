# Retours, échanges et remboursements

[← Retour au README](../README.md) · [Commandes](commandes.md) · [Décisions](decisions.md)

Cette page traite des commandes **déjà livrées ou retirées**. Avant la livraison, on utilise la [modification ou l'annulation](commandes.md#modification-dune-commande). Le calcul au prix payé et la décision des frais au cas par cas sont **confirmés** ; les autres règles sont des propositions. Les conditions offertes au client (délais, produits repris) restent à définir et à vérifier.

## Montant dû et solde

C'est la règle qui permet de rembourser sans afficher un faux reste à payer.

| Situation de la commande | Montant dû |
| --- | --- |
| Non annulée | `total` − `returned_amount` |
| Annulée | `cancellation_fee` (zéro par défaut) |

**Solde = montant dû − `amount_paid`.** Positif : reste à payer. Négatif : à rembourser.

`returned_amount` est le montant cumulé retiré de la commande par les retours acceptés et reçus, frais de livraison remboursés compris. Il vaut 0 au départ et ne dépasse jamais `total`. Le total d'origine et les lignes de la commande **ne sont jamais réécrits**.

## Parcours d'un retour

1. Le client contacte la boutique sur WhatsApp. En V1, il n'y a pas de formulaire de retour côté client ; il voit l'état de son retour dans son espace.
2. Le personnel autorisé crée la demande : commande, articles, quantités et motif.
3. Un propriétaire ou un gérant **accepte** ou **refuse**, avec un motif.
4. À la réception de la marchandise, il note l'état de chaque article : **revendable** ou **non revendable**.
5. Dans une seule transaction, le serveur calcule le montant, met à jour `returned_amount` et le stock.
6. Si le solde est négatif, il choisit : rembourser, ou reporter la somme sur une commande de remplacement.

| Statut | Passages autorisés |
| --- | --- |
| `requested` (demandé) | `approved`, `rejected` |
| `approved` (accepté) | `received`, `rejected` (marchandise non rendue) |
| `received` (reçu) | Aucun ; le calcul est fait |
| `rejected` (refusé) | Aucun |

La quantité totale retournée d'une ligne, tous retours confondus, ne dépasse jamais la quantité livrée. La réception d'un retour n'est traitée **qu'une seule fois**.

## Calcul du montant retourné

**Quel que soit le motif**, chaque unité retournée vaut le **prix unitaire payé** (décision) :

`montant de la ligne = quantité retournée × prix unitaire payé`

Les unités gardées conservent leur prix, même si leur nombre passe sous le seuil de gros. Le motif (boutique ou choix du client) est tout de même enregistré. Le montant est **annoncé au client avant** qu'il rende la marchandise.

Exemple : 12 unités à 2 000 FCFA (gros dès 12 ; détail 2 500). Le client en rend 11 : 11 × 2 000 = **22 000 FCFA**. Il garde 1 unité à 2 000 FCFA.

**Risque accepté :** un client peut profiter du prix de gros puis rendre une partie de ses achats. La boutique le limite par ses conditions de retour (délai, état des articles, produits non repris), et le gérant ou le propriétaire peut refuser une demande qui ne les respecte pas. Suivre les retours répétés d'un même client.

- **Code de réduction :** la réduction est répartie sur les lignes au prorata de leur montant ; la part des articles retournés est déduite du montant. Les arrondis sont calculés sur le **cumul** des retours : retourner tous les articles rend exactement le montant payé pour les articles, ni plus ni moins.
- **Retours successifs :** le cumul d'une ligne reste plafonné à ce qui a été payé.
- **Frais de livraison :** au cas par cas, sur décision du propriétaire ou du gérant, une seule fois, avec un motif.

## Stock

| État à la réception | Effet |
| --- | --- |
| Revendable | Mouvement « retour » : les unités reviennent dans la réserve en ligne |
| Non revendable | Aucun ajout au stock ; la perte est notée dans le retour |

Pour un produit [suivi par lot](lots-peremption.md), l'article revient dans son lot d'origine, seulement si ce lot n'est ni périmé ni bloqué. La possibilité de remettre en vente un produit alimentaire, cosmétique ou un sous-vêtement est à vérifier ; par défaut, ils sont **non revendables**.

## Remboursement

Le retour **ne rembourse rien automatiquement**. L'argent est rendu hors de la plateforme, puis enregistré avec `RecordPayment` (montant négatif, moyen, référence). La somme reste signalée jusque-là.

## Échange et avoir

Il n'y a pas de portefeuille client en V1.

- **Échange :** le retour est traité, puis le client passe une nouvelle commande pour l'article de remplacement.
- **Report de la somme :** `TransferCredit` déplace, en une seule transaction, une partie du montant à rembourser vers une autre commande **du même client** : une écriture négative sur l'ancienne et positive sur la nouvelle, avec le moyen « report » et la même référence.
- Le montant ne dépasse ni la somme à rembourser sur l'ancienne, ni le reste à payer sur la nouvelle.
- Les reports ne sont pas de l'argent encaissé : les exclure des totaux de caisse.
- Sans nouvelle commande, la somme reste **à rembourser**. La durée et les conditions d'un éventuel avoir sont à définir et à vérifier.

## Annulation après un échec de livraison

Si les [conditions de vente](lancement.md) le prévoient, le propriétaire ou le gérant peut retenir des frais en annulant : `cancellation_fee`, avec un motif, au plus égal au total. Sans règle publiée et acceptée à la commande, ces frais restent à zéro.

## Tests à réussir

- [ ] Retour partiel puis remboursement : solde à zéro, aucun faux reste à payer
- [ ] Retour pour défaut et par choix : même valeur au prix payé, même sous le seuil de gros
- [ ] Retours successifs avec réduction : le cumul ne dépasse jamais le montant payé ; retour complet exact
- [ ] Quantité supérieure à la quantité livrée refusée, y compris avec deux retours simultanés
- [ ] Réception répétée : montant et stock appliqués une seule fois
- [ ] Article non revendable non remis en stock
- [ ] Report limité aux commandes du même client, aux bons montants, sans double application
- [ ] Rôle non autorisé : acceptation, réception et remboursement refusés
- [ ] Retour impossible sur une commande non livrée
