# Page de livraison et de validation

[← Retour au README](../README.md) · [Commandes](commandes.md) · [Décisions](decisions.md)

Une seule page réunit le contact, la livraison, le paiement et le récapitulatif. Sa structure reprend les informations d'une page de paiement choisie comme référence, adaptées à nos règles. Les textes, tarifs, quartiers et adresses sont ceux de Gaby Business & Services.

## Disposition

| Écran | Disposition |
| --- | --- |
| Ordinateur | Formulaire à gauche, récapitulatif à droite |
| Téléphone | Récapitulatif repliable en haut, avec le total visible ; formulaire en dessous |

**En-tête :** logo, qui ramène à la boutique, et lien vers le panier.

**Ordre du formulaire :** contact, mode de réception, coordonnées, zone de livraison ou point de retrait, paiement, adresse de facturation, bouton de validation.

La connexion Google est **facultative**. Pour un client connecté, le nom et l'e-mail du compte préremplissent les champs, qui restent modifiables.

## 1. Contact

| Élément | Type | Obligatoire |
| --- | --- | :---: |
| Téléphone ou e-mail | Texte, format contrôlé | Oui |
| « Envoyez-moi les offres par e-mail » | Case **décochée par défaut** | Non |

Texte d'aide : « Utilisé pour le suivi de votre commande. » La V1 n'envoie ni e-mail ni SMS automatique.

## 2. Mode de réception

Deux choix présentés côte à côte : **Livraison à domicile** (par défaut) et **Retrait en boutique**. Changer de mode conserve les champs déjà saisis.

## 3. Coordonnées

| Champ | Livraison | Retrait |
| --- | :---: | :---: |
| Pays/région (Cameroun) | Obligatoire | — |
| Prénom | Obligatoire | Obligatoire |
| Nom | Obligatoire | Obligatoire |
| Ville (Yaoundé, préremplie et non modifiable) | Obligatoire | — |
| Quartier | Obligatoire | — |
| Point de repère | Obligatoire | — |
| Contact WhatsApp | Obligatoire | Obligatoire |
| 2ᵉ numéro ou celui d'un proche | Facultatif | Facultatif |
| Note pour la commande | Facultative | Facultative |

- Aide du champ WhatsApp : « Au cas où nous aurions besoin de vous contacter à propos de votre commande. »
- **Sauvegarder mes coordonnées pour la prochaine fois :** case décochée par défaut. Les coordonnées sont enregistrées avec le compte, et le client peut les modifier ou les effacer.
- **Recevoir les offres et rappels Gaby sur WhatsApp :** case décochée par défaut.

## 4. Zone de livraison

**La livraison à domicile est assurée à Yaoundé.** La page l'indique clairement ; les autres villes passent par l'[expédition](commandes.md#expédition-hors-de-yaoundé). Les zones de la ville sont affichées sous forme de liste à choix unique. Chaque choix montre :

- le nom de la zone (ex. « Yaoundé — Zone 1 ») ;
- les quartiers couverts, **lisibles en entier**, avec un bouton « Voir tout » si la liste est longue ;
- le tarif, ou « Gratuit » ;
- le délai de livraison annoncé, présenté comme indicatif.

L'administrateur crée, modifie, ordonne et désactive les zones. Si le quartier du client n'apparaît nulle part, un bouton propose de contacter la boutique sur WhatsApp. Le client confirme sa zone ; l'administrateur la vérifie à la confirmation.

## 5. Retrait en boutique

La liste des points de retrait remplace les champs d'adresse et les zones. Chaque point affiche :

- son nom et son adresse à Yaoundé, avec un repère ;
- le délai habituel de préparation ;
- la mention **GRATUIT**.

S'il y a plusieurs points, les autres sont accessibles par « Voir les autres emplacements ». S'il n'y en a aucun d'actif, le mode « Retrait » est masqué.

Le délai affiché est indicatif : le client **attend le message « prête au retrait »** avant de se déplacer. Le stock reste une seule réserve en ligne : la plateforme ne suit pas un stock par point de retrait.

## 6. Paiement

| Choix | Détail |
| --- | --- |
| Paiement à la livraison ou au retrait | Espèces, Orange Money ou MTN MoMo (**moyens à confirmer**) , pour toutes les zones et au retrait |
| Paiement d'avance | Les instructions sont données **après confirmation** de la commande |

Texte affiché : « Aucun paiement n'est effectué sur ce site. » Aucun code, numéro de carte ou code Mobile Money n'est demandé.

## 7. Adresse de facturation

Choix unique :

- **Identique à l'adresse de livraison** (par défaut). Pour un retrait, ce libellé devient « Utiliser mes coordonnées ».
- **Utiliser une adresse de facturation différente**, qui affiche : pays/région (liste), prénom, nom, adresse ou quartier, ville, et en option province, code postal et téléphone.

## 8. Récapitulatif

| Élément | Contenu |
| --- | --- |
| Articles | Photo, quantité en pastille, nom, variante (couleur, taille…), prix de la ligne ; mention du prix de gros s'il s'applique |
| Code de réduction | Champ et bouton **Valider** ; message clair si le code est refusé ; bouton pour le retirer |
| Sous-total | Avec le nombre d'articles |
| Réduction | Affichée seulement si un code est appliqué |
| Livraison | « Choisissez une zone » avant le choix, puis le tarif ou **GRATUIT** ; « Retrait en boutique : GRATUIT » pour un retrait |
| Total | En FCFA (XAF) |

Tant qu'aucune zone n'est choisie, le montant est présenté comme « Total hors livraison ». Les règles sont dans [Commandes](commandes.md#règles-de-calcul).

## 9. Validation

- Bouton : **VALIDER LA COMMANDE — {total} FCFA**.
- Au-dessus : « En validant, j'accepte les conditions de vente », avec un lien. La version acceptée est enregistrée avec la commande.
- Il est désactivé pendant l'envoi.
- Les erreurs apparaissent près des champs concernés, sans effacer la saisie.
- À proximité : lien **Conditions générales et politiques** (conditions de vente, confidentialité, retours et remboursements, livraison).
- Après validation : [page de confirmation et envoi WhatsApp](commandes.md#parcours-client).

## Différences volontaires avec la référence

| Sujet | Notre choix | Raison |
| --- | --- | --- |
| Cases d'offres | Toujours décochées par défaut | Recueillir un accord clair |
| Point de repère et note | Ajoutés | Faciliter la livraison |
| Nom et WhatsApp au retrait | Demandés | Prévenir et identifier le client |
| Compte | Facultatif | [Décision](decisions.md#commandes-et-argent) du 1ᵉʳ décembre 2026 |
| Villes | Livraison à Yaoundé ; expédition ailleurs, payée d’avance | [Décision](decisions.md#livraison-équipe-et-messages) du 1ᵉʳ décembre 2026 |
| Rappels de panier et envoi d'offres | Les accords sont enregistrés, **aucun envoi automatique en V1** | Ces envois ne sont pas dans le périmètre |
| Mention « paiements sécurisés et chiffrés » | Non reprise | Aucun paiement n'a lieu sur la plateforme |
