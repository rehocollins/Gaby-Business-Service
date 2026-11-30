# Décisions

[← Retour au README](../README.md)

## Décisions confirmées

| Sujet | Décision |
| --- | --- |
| Application mobile | **PWA** : la boutique web, adaptée au téléphone et installable. Remplace la décision précédente d'inclure Flutter dans la V1. |
| Architecture | **Laravel et Firebase** : Laravel porte les écrans et la logique serveur. React, Flutter et les Cloud Functions sont retirés. |
| Bases de données | **MySQL / MariaDB en base principale** (catalogue, stock, commandes, paiements). Firestore sert seulement à signaler les mises à jour du catalogue. Firebase garde les comptes, les photos et les notifications. |
| Stock | **Séparé du magasin :** une quantité est réservée à la vente en ligne. |
| Présentation des produits | Disposition **inspirée d'Alibaba** pour les cartes et la fiche article ([détail](page-produit.md)). **Avis clients, favoris, vidéo produit et comparateur** font partie de la V1. |
| Compléments de la V1 | [Retours](retours.md), alerte de nouvelle commande, suivi du client, [rôles du personnel](administration.md), gestion de l'accueil et des pages, accueil d'administration, import de produits, [livraisons](livraisons.md), [reçus et espace client](espace-client.md), [lots et péremption](lots-peremption.md). |
| Après la V1 | Marges, fournisseurs, export comptable, prix promotionnels, nouvelle commande en un clic, référencement et anglais sont [voulus](apres-v1.md) ; leur placement après la V1 est proposé. |
| Variantes | Taille, couleur, poids, conditionnement ou autres options combinables, chaque variante ayant ses prix et son stock. Cela suffit pour la V1 : ni lots composés, ni vente au poids libre. |
| Prix de gros | Quantité minimale atteinte **par variante**, sans mélange ; ouvert à tous. |
| Paiement | **Avant la livraison ou à la réception**, selon le cas, hors de la plateforme. Le paiement est suivi dans la commande. |
| Compte | Compte Google obligatoire pour commander. |
| Expiration | Une commande non payée et non confirmée expire après **48 h**. Maximum **3 commandes en attente** par client. |
| Visibilité | Prix de gros et quantités disponibles en ligne visibles par tous. |
| Zone desservie | **Livraison à Yaoundé uniquement**, sans expédition vers d'autres villes. |
| Catégories | **Sous-catégories facultatives**, sur **trois niveaux** au maximum ; un produit peut être placé à n'importe quel niveau ; toutes peuvent être modifiées ou supprimées. Avant une suppression, le contenu est **déplacé**, jamais supprimé ([règles](categories.md)). |
| Paiement d'avance | Demandé **uniquement après confirmation** de la commande, pour éviter qu'un client paie une commande sur le point d'expirer. |
| Paiement et expiration | Une commande avec un paiement enregistré n'expire pas. |
| Trop-perçu | Signalé, notamment après une annulation ou une baisse du total, jusqu'à l'enregistrement du remboursement. La plateforme ne rembourse rien elle-même. |

**À observer pendant l'essai :** les abandons liés à la connexion Google obligatoire.

## Choix techniques à valider

| Sujet | Proposition | Point à vérifier |
| --- | --- | --- |
| Écrans | Blade, Livewire et Tailwind CSS | Convenance pour l'équipe et confort sur connexion lente |
| Moteur | MySQL ou MariaDB : en retenir un seul | Offre et version de l'hébergeur |
| Liaison Firebase | `kreait/laravel-firebase` ; écriture du signal Firestore par l'API REST, sans gRPC | [Essai technique](installation.md#étape-0--essai-technique) obligatoire avant le développement |
| Hébergement | VPS ou hébergement mutualisé compatible | PHP, base SQL, tâches de fond, sauvegardes, coût |

## Page de livraison : points à confirmer

La [page de livraison](page-livraison.md) doit contenir les informations de la page de référence choisie : **c'est demandé**. Les règles ci-dessous sont des propositions à valider.

| Sujet | Proposition ou question |
| --- | --- |
| Zones | Fournir les noms, quartiers et tarifs de Gaby à Yaoundé. |
| Retrait | Fournir les points de retrait, leurs adresses et délais. La réserve en ligne alimente aussi les retraits. |
| Codes de réduction | Valider les [règles proposées](commandes.md#codes-de-réduction), dont le cumul avec le prix de gros et le seuil de livraison gratuite calculé avant réduction. |
| Champs ajoutés | Point de repère obligatoire à la livraison ; nom et WhatsApp demandés au retrait. |
| Offres et rappels | Accords enregistrés en V1, sans envoi automatique. |

## Compléments : points à confirmer

| Sujet | Proposition ou question |
| --- | --- |
| Retours | [Calcul](retours.md#calcul-du-montant-retourné) selon le motif, dont la perte du prix de gros si le client choisit de rendre ; livraison remboursée sur décision ; pas de portefeuille client |
| Frais d'annulation | Retenus seulement si les conditions de vente les prévoient |
| Rôles | Valider le [tableau des droits](administration.md#rôles-du-personnel), notamment pour le préparateur-vendeur |
| Alertes | Écran, notification et e-mail ; rappel 12 h avant l'expiration ; choisir le service d'e-mails |
| Messages au client | Envoyés à la main par WhatsApp en V1 |
| Livraisons | Délai par zone, nombre de tentatives, remise de l'argent par les livreurs |
| Lots | Produits concernés et durée minimale avant péremption |
| Import | Aucun import partiel ; le stock des références existantes est ignoré |
| Reçus | Vérifier si des factures sont obligatoires dès le lancement |
| Après la V1 | Confirmer le report de ces fonctions, et leur ordre |

**La V1 est maintenant grande.** Estimer sa charge avant de promettre une date. Si le budget ou le délai est serré, le comparateur et la vidéo sont de bons candidats au report ; ils restent dans la V1 tant que vous n'en décidez pas autrement.

## Présentation des produits : points à confirmer

- Règles des [avis, favoris, vidéo et comparateur](page-produit.md#fonctions-incluses-dans-la-v1), dont la modération avant publication, les limites de la vidéo (30 Mo, 60 secondes) et 4 produits comparés au maximum.
- 3 options et 8 photos au maximum par produit ; anonymisation des avis publiés quand un compte est supprimé.
- Origine des produits dans les [sections de recommandations](page-produit.md#bas-de-la-fiche).
- Pages non observées sur Alibaba : liste de résultats, choix des quantités et version téléphone.

Ces ajouts **agrandissent la V1** : le budget et le calendrier doivent en tenir compte.

## Catégories : points à confirmer

- Un produit appartient à une seule catégorie.
- Une branche sans produit publié est masquée aux clients.
- Renommer une catégorie ne change pas l'adresse de sa page.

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
- Quartiers desservis, tarifs, montant de livraison gratuite et délais.
- Moyens de paiement acceptés et personne autorisée à encaisser et rembourser.
- Conditions d'annulation, de remboursement, de retour et d'échange, par type de produit.
- Durée de conservation des données des clients.
