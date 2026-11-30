# Espace client et reçus

[← Retour au README](../README.md) · [Commandes](commandes.md) · [Sécurité](securite.md)

## Espace client

Accessible par l'icône du compte, après connexion Google. Chaque client ne voit **que ses propres données**. Sur téléphone, les rubriques sont présentées en liste.

| Rubrique | Contenu |
| --- | --- |
| **Mes commandes** | Liste avec numéro, date, statut et solde |
| **Détail d'une commande** | Articles, livraison ou retrait, suivi daté, paiements résumés, somme à payer ou à rembourser, reçus, bouton WhatsApp |
| **Mes retours** | État et montant des retours |
| **Mes favoris** | Produits enregistrés |
| **Mes avis** | Avis, avec leur état de modération ; produits livrés à évaluer |
| **Mes coordonnées** | Coordonnées de livraison sauvegardées : modifier ou effacer |
| **Mes accords** | Offres par e-mail et par WhatsApp : activer ou retirer ; notifications |
| **Mon compte** | Déconnexion et [suppression du compte](securite.md#données-personnelles) |

Le client demande une modification, une annulation ou un retour sur WhatsApp. Il ne voit ni les notes internes ni les noms du personnel.

## Reçus

| Document | Quand | Contenu |
| --- | --- | --- |
| **Récapitulatif de commande** | Dès la validation | Numéro, date, articles, réduction, livraison, total, statut et solde du moment |
| **Reçu de paiement** | Après l'enregistrement d'un encaissement | Numéro unique, date, commande, montant, moyen, solde après ce paiement |
| **Reçu de remboursement** | Après l'enregistrement d'un remboursement | Les mêmes informations pour la somme rendue |

- Pages adaptées à l'impression ; le navigateur permet de les enregistrer en PDF.
- Chaque document porte la mention **« Ce document n'est pas une facture »**. Les factures sont prévues plus tard ; vérifier si vos obligations les exigent dès le lancement.
- Un reçu émis garde ses informations. Une erreur est corrigée par une écriture inverse, sans effacer l'ancienne.
- Un report entre deux commandes est présenté comme un report, pas comme un encaissement.
- Les reçus ne sont accessibles qu'au client concerné et au personnel autorisé, sans lien public.

## Tests à réussir

- [ ] Impossible d'ouvrir la commande ou le reçu d'un autre client en changeant un identifiant
- [ ] Soldes corrects après paiement partiel, retour et remboursement
- [ ] Retrait d'un accord pris en compte immédiatement
- [ ] Reçus lisibles sur téléphone et à l'impression
