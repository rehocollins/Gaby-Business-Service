# Décisions

[← Retour au README](../README.md)

## Décisions confirmées

### Architecture

| Sujet | Décision |
| --- | --- |
| Application mobile | **PWA** : la boutique web, adaptée au téléphone et installable. Remplace la décision précédente d'inclure Flutter dans la V1. |
| Architecture | **Laravel et Firebase** : Laravel porte les écrans et la logique serveur. React, Flutter et les Cloud Functions sont retirés. |
| Écrans | **Blade, Livewire et Tailwind CSS.** |
| Bases de données | **MySQL en base principale** (catalogue, stock, commandes, paiements), pour le développement, les tests et la production. Firestore sert seulement à signaler les mises à jour du catalogue. Firebase garde les comptes et les notifications. |
| Photos des produits | **Rangées sur le serveur de l'application**, et non dans Firebase Storage, qui demande désormais le forfait payant Blaze (30 novembre 2026). L'hébergeur doit conserver les fichiers et ils doivent être sauvegardés. Le rangement des **vidéos** reste à décider. |

### Commandes et argent

| Sujet | Décision |
| --- | --- |
| Compte | **Facultatif** : on peut commander sans compte (décision du 1ᵉʳ décembre 2026, après des retours disant que la connexion décourageait l’achat). La connexion Google reste proposée pour retrouver ses commandes et ses favoris. Remplace le compte Google obligatoire. |
| Stock | **Séparé du magasin :** une quantité est réservée à la vente en ligne. |
| Prix de gros | Quantité minimale atteinte **par variante**, sans mélange ; ouvert à tous. |
| Codes de réduction | **Cumulables avec le prix de gros.** |
| Paiement | **Avant la livraison ou à la réception**, selon le cas, hors de la plateforme. Le paiement est suivi dans la commande. |
| Paiement d'avance | Demandé **uniquement après confirmation** de la commande, pour éviter qu'un client paie une commande sur le point d'expirer. |
| Paiement et expiration | Une commande avec un paiement enregistré n'expire pas. |
| Expiration | Une commande non payée et non confirmée expire après **48 h**. Maximum **3 commandes en attente** par client (par compte, ou par numéro WhatsApp sans compte). |
| Trop-perçu | Signalé, notamment après une annulation ou une baisse du total, jusqu'à l'enregistrement du remboursement. La plateforme ne rembourse rien elle-même. |
| Motifs de retour | Article **abîmé, périmé ou différent** de la commande, signalé sous **48 h** ; pas de retour pour un changement d'avis (1ᵉʳ décembre 2026). |
| Après un retour accepté | **Au choix du client** : échange si en stock, ou remboursement **sous 7 jours** en espèces ou Mobile Money. |
| Colis expédié | Perdu ou abîmé (signalé sous 48 h avec photos) : la boutique **renvoie ou rembourse**. |
| Moyens de paiement | **Espèces, Orange Money et MTN MoMo.** |
| Retours | Chaque article rendu vaut le **prix unitaire payé**, quel que soit le motif ; les articles gardés conservent leur prix ([calcul](retours.md#calcul-du-montant-retourné)). |
| Frais | Remboursement de la livraison et retenue de frais **au cas par cas** par le propriétaire ou le gérant, avec un motif ; des frais ne sont retenus que si les conditions de vente le prévoient. |

### Livraison, équipe et messages

| Sujet | Décision |
| --- | --- |
| Zone desservie | **Livraison à Yaoundé**, et **expédition dans les autres villes du Cameroun** (décision du 1ᵉʳ décembre 2026 ; remplace « Yaoundé uniquement »). Un tarif par destination, saisi dans l'espace équipe ; au départ **5 000 FCFA pour toute ville hors de Yaoundé**. Expédition **payée d'avance seulement**, après confirmation et avant l'envoi. |
| Page de livraison | Informations de la page de référence, plus : **point de repère obligatoire** en livraison, **nom et WhatsApp** au retrait, note facultative. |
| Offres | Cases d'accord décochées par défaut ; aucun envoi en V1. |
| Tentatives de livraison | **Deux**, puis le gérant décide d'annuler ou non. |
| Rôles | Propriétaire, gérant et livreur [comme décrits](administration.md#rôles-du-personnel) ; préparateur-vendeur aux **droits limités** : ni prix, ni paiements, ni annulation. |
| Alerte de nouvelle commande | **Écran, notification et e-mail** au personnel. |
| Suivi du client | **WhatsApp envoyé à la main**, depuis un message prérempli. |

### Catalogue et produits

| Sujet | Décision |
| --- | --- |
| Présentation des produits | Disposition **inspirée d'Alibaba** pour les cartes et la fiche article ([détail](page-produit.md)). |
| Variantes | Taille, couleur, poids, conditionnement ou autres options combinables, chaque variante ayant ses prix et son stock. Ni lots composés, ni vente au poids libre en V1. |
| Fiches | **3 options et 8 photos** au maximum. Recommandations [choisies au début, puis calculées](page-produit.md#bas-de-la-fiche) quand les ventes suffisent. |
| Catégories | Sous-catégories facultatives, trois niveaux au maximum ; toutes modifiables ou supprimables, avec **déplacement du contenu** avant suppression ([règles](categories.md)). |
| Produit et catégories | **Plusieurs catégories** possibles, dont **une principale** pour le fil d'Ariane et les produits similaires. Une branche sans produit publié est masquée ; renommer ne change pas l'adresse. |
| Visibilité | Prix de gros et quantités disponibles en ligne visibles par tous. |
| Avis | Réservés aux clients ayant reçu le produit, **publiés après modération** ; un avis négatif n'est pas refusé pour ce seul motif. |
| Compte supprimé | Les avis publiés sont **anonymisés** (à faire vérifier, un commentaire peut contenir des détails personnels). |
| Vidéo et comparateur | **Gardés en V1** : vidéo de 30 Mo et 60 secondes au maximum ; 4 produits comparés au maximum. |
| Lots | Arrêt de la vente selon un **délai avant péremption réglé pour chaque produit** suivi. |
| Import | **Les lignes valides sont importées**, les erreurs listées ; le stock des références existantes est ignoré. |

### Périmètre

| Sujet | Décision |
| --- | --- |
| V1 | Favoris, avis, vidéo, comparateur, [retours](retours.md), alertes, suivi du client, rôles, accueil et pages, accueil d'administration, import, [livraisons](livraisons.md), [reçus et espace client](espace-client.md), [lots et péremption](lots-peremption.md). |
| Après la V1 | Marges, fournisseurs, export comptable, prix promotionnels, nouvelle commande en un clic, référencement (l’**anglais** a été demandé plus tôt, le 1ᵉʳ décembre 2026) ([détail](apres-v1.md)). |

**À observer pendant l'essai :** les fausses commandes passées sans compte, et les retours qui profitent du prix de gros.

**La V1 est grande.** Estimer sa charge avant de promettre une date.

## À valider à la fin de l'essai technique

| Sujet | Proposition | Point à vérifier |
| --- | --- | --- |
| Liaison Firebase | `kreait/laravel-firebase` ; écriture du signal Firestore par l'API REST, sans gRPC | [Essai technique](installation.md#étape-0--essai-technique) obligatoire avant le développement |
| Hébergement | VPS ou hébergement mutualisé compatible | MySQL, PHP, tâches de fond, sauvegardes, coût |

## Détails encore proposés

Ces règles figurent dans la documentation mais **n'ont pas été confirmées une par une**. Elles s'appliquent par défaut, sauf avis contraire avant leur développement.

| Sujet | Proposition |
| --- | --- |
| [Codes de réduction](commandes.md#codes-de-réduction) | Un code par commande, sur les articles seulement ; livraison gratuite calculée avant réduction ; dates, limites et arrondi |
| [Paiements](commandes.md#choix-retenus-dans-le-code-à-valider) | Moyens et références, refus d'un identifiant réutilisé, expiration après remboursement complet, plafond de saisie |
| [Droits du livreur](administration.md#rôles-du-personnel) | Il démarre et termine ses propres livraisons, sans confirmer, attribuer ni annuler |
| [Retours](retours.md) | Parcours, états, report d'une somme sur une autre commande, pas de portefeuille client, produits non revendables par défaut |
| [Alertes et messages](administration.md#alerte-de-nouvelle-commande) | Rappel 12 h avant l'expiration ; choix du service d'e-mails |
| [Livraisons](livraisons.md) | Délai par zone, attribution et remise de l'argent par les livreurs |
| [Lots](lots-peremption.md) | Prélèvement du lot le plus proche de la péremption, blocage et rappel |
| [Avis, favoris, vidéo, comparateur](page-produit.md#fonctions-incluses-dans-la-v1) | Les détails non cités ci-dessus : un avis par produit, nom affiché, format MP4, etc. |
| [Autres écrans d'administration](administration.md) | Bannières, pages, accueil, modèle d'import et duplication |
| [Reçus](espace-client.md#reçus) | Mention « n'est pas une facture » ; **vérifier si des factures sont obligatoires dès le lancement** |
| Après la V1 | Ordre de réalisation à décider après l'essai |
| Pages non observées sur Alibaba | Liste de résultats, choix des quantités et version téléphone |

## Question encore ouverte

| Sujet | Choix provisoire | À réévaluer |
| --- | --- | --- |
| Taille du catalogue au lancement et la première année (inconnue) | Recherche et filtres en SQL, avec pagination. | Quand le catalogue sera connu : vérifier la rapidité et la qualité de la recherche. |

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
| Part des commandes passées depuis la PWA installée | À mesurer |
| Seuil pour développer une application native | À définir |
| Seuil pour ajouter le paiement Mobile Money intégré | À définir |

## Autres informations manquantes

- Numéro WhatsApp public et adresse à afficher dans le contact.
- Zones de Yaoundé : quartiers, tarifs, montant de livraison gratuite et délais.
- Points de retrait, adresses et délais de préparation.
- Personnes autorisées à encaisser et rembourser.
- Nom légal, immatriculation et adresse de l'entreprise.
- Produits suivis par lot et délai avant péremption de chacun.
- Durée de conservation des données des clients.
