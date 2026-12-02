# Gaby Business & Services

> Vos achats, notre expertise.

Plateforme de commerce en ligne pour **Gaby Business & Services**, enseigne basée à Yaoundé (Cameroun). La version 1 est une **application web Laravel** qui réunit la boutique et l'administration. La boutique est pensée pour le téléphone et **installable (PWA)**. Les données du commerce sont dans une base **MySQL** ; **Firebase** gère les comptes, les notifications et, avec **Firestore**, le signal de mise à jour du catalogue. Les **photos** des produits sont rangées sur le serveur de l'application. Les commandes sont enregistrées dans la plateforme, puis envoyées par le client sur **WhatsApp** avec un récapitulatif.

> **État du projet :** développement commencé. Ce README et les documents liés décrivent la **cible** ; le [code actuel](web/README.md) couvre le cœur des commandes et des paiements, un **aperçu** de la boutique, la connexion, les favoris, une première page « Mon compte » et une première administration du catalogue, des photos et du stock. La connexion des clients et de l'équipe a été essayée en local avec le projet Firebase de développement. La commande en ligne, la gestion des commandes et le reste de l'administration sont à construire ; les notifications et l'hébergeur restent à tester.
>
> **Décisions :** les choix confirmés, les points ouverts et les informations manquantes sont dans [Décisions](docs/decisions.md).

## Documentation

| Document | Contenu |
| --- | --- |
| [Décisions](docs/decisions.md) | Choix confirmés, points ouverts et pilotage |
| [Présentation des produits](docs/page-produit.md) | Cartes, fiche article, avis, favoris, vidéo et comparateur |
| [Catégories](docs/categories.md) | Sous-catégories, modification et suppression |
| [Page de livraison](docs/page-livraison.md) | Champs, livraison ou retrait, paiement et récapitulatif |
| [Commandes et panier](docs/commandes.md) | Calculs, parcours, statuts, paiements, stock et WhatsApp |
| [Modèle de données](docs/modele-donnees.md) | Tables SQL, rôle de Firestore et services Laravel |
| [Sécurité et conformité](docs/securite.md) | Règles d'accès, abus, données personnelles |
| [Retours et remboursements](docs/retours.md) | Montant dû, retours, échanges et reports |
| [Équipe, alertes et contenus](docs/administration.md) | Rôles, accueil d'administration, suivi du client, pages et import |
| [Gestion des livraisons](docs/livraisons.md) | Livreurs, tentatives et encaissements |
| [Lots et péremption](docs/lots-peremption.md) | Traçabilité et rappel de produits |
| [Espace client et reçus](docs/espace-client.md) | Rubriques du compte et justificatifs |
| [Juste après la V1](docs/apres-v1.md) | Marges, fournisseurs, exports, promotions et autres |
| [Préparatifs du lancement](docs/lancement.md) | Liste à cocher pour l'entreprise |
| [Installation et déploiement](docs/installation.md) | Configuration, lancement, mise en ligne |
| [Qualité et exploitation](docs/exploitation.md) | Tests, performances, sauvegardes, suivi |

## L'entreprise

| Activité | Description |
| --- | --- |
| Supermarché | Équipements de maison, soins de peau, sous-vêtements femmes, hommes et enfants |
| Achat de marchandises | Pour particuliers et professionnels, achat à la demande |
| Vente en gros et au détail | Prix de détail et prix de gros par quantité |
| Approvisionnement | Boutiques et revendeuses |
| Gaby Spices | Marque d'épices africaines (poivre de Penja, djansang, pèbè, gingembre, piment, mélanges) |
| Livraison | Commandes et livraisons à Yaoundé |

**Promesse :** de bons produits, des prix compétitifs et un service sérieux.

## Objectifs

1. Offrir une vitrine en ligne claire, rapide et utilisable sur téléphone.
2. Permettre à l'administrateur de gérer le catalogue sans développeur.
3. Publier un produit en un clic, visible tout de suite côté client.
4. Gérer deux niveaux de prix : **détail** et **gros** (quantité minimale).
5. Recevoir les commandes simplement (WhatsApp d'abord, paiement en ligne ensuite).
6. Valider la demande avec un volume réel avant d'ajouter de la complexité technique.

## Périmètre de la version 1

### Côté client

- Accueil avec bannière, catégories et produits mis en avant.
- Navigation dans les [catégories et sous-catégories](docs/categories.md) : sous-catégories facultatives, trois niveaux au maximum ; un produit peut être dans plusieurs catégories, dont une principale.
- Recherche par mot-clé, filtres par catégorie, prix et disponibilité.
- [Cartes et fiche produit](docs/page-produit.md) à la disposition inspirée d'Alibaba : galerie, **options et variantes** (couleur, taille, poids, conditionnement…), prix de détail et de gros, stock, caractéristiques, produits recommandés.
- **Avis clients** modérés, **favoris**, **vidéo produit** et **comparateur**.
- Panier ouvert à tous, avec prix de gros automatique.
- **Livraison à Yaoundé et expédition** dans les autres villes (payée d’avance).
- **Commande sans compte** ; connexion Google facultative pour retrouver ses commandes. Guide d’achat en vidéo et en PDF.
- Paiement avant la livraison ou à la réception, hors de la plateforme ; état du paiement visible sur la commande.
- [Page de livraison](docs/page-livraison.md) complète : livraison à domicile à Yaoundé ou retrait en boutique, coordonnées, facturation et code de réduction.
- Page de confirmation avec un bouton **Envoyer sur WhatsApp**, disponible aussi depuis l'historique.
- [Espace client](docs/espace-client.md) : suivi des commandes, retours, favoris, avis, coordonnées, accords et reçus.
- Aperçu (photo, nom) des liens produit partagés.
- Installation sur l'écran d'accueil du téléphone (PWA), avec une page claire hors connexion.
- Signalement des nouveautés du catalogue sur une page ouverte.
- Notifications des nouveaux produits, si le navigateur les prend en charge et si le client les autorise.
- Bouton **Demande d'achat** : message WhatsApp prérempli pour l'achat à la demande.
- Suppression du compte, politique de confidentialité et conditions de vente.

### Côté administrateur

- Accès contrôlé par Firebase Authentication et par **[rôle](docs/administration.md#rôles-du-personnel)** : propriétaire, gérant, préparateur-vendeur, livreur.
- Accueil des tâches à traiter, **alerte de nouvelle commande** et messages WhatsApp de suivi au client.
- [Retours, échanges et remboursements](docs/retours.md).
- [Livraisons](docs/livraisons.md) : attribution, tentatives et encaissements des livreurs.
- [Lots et dates de péremption](docs/lots-peremption.md) des produits concernés.
- Bannières, mise en avant et pages (à propos, FAQ, contact, conditions).
- Import de produits (Excel ou CSV) et duplication de fiches.
- Produits et variantes : création, modification, publication et dépublication ; suppression.
- [Catégories et sous-catégories](docs/categories.md) : création, renommage, déplacement et suppression à tous les niveaux ; avant une suppression, le contenu est déplacé.
- Commandes : confirmation, modification avec accord du client, livraison, annulation, historique.
- Paiements : enregistrement des encaissements et remboursements, soldes restants.
- Stock en ligne, **séparé du magasin** : ajouts à la réserve, retraits, corrections, alerte de seuil bas.
- Paramètres : numéro WhatsApp, zones de livraison et tarifs, points de retrait.
- Codes de réduction : création, limites et désactivation.
- Contenu des fiches : options, caractéristiques, photos, vidéo, mots-clés, produits associés et mis en avant.
- Modération des avis.

**Hors V1 :** applications natives Android et iOS, commande hors connexion, envoi automatique d'offres et de rappels de panier, recherche par image, messagerie intégrée, connexion Apple, paiement intégré à la plateforme (Mobile Money), comptes revendeuses avancés, tableaux de statistiques.

## Architecture

```
  Téléphone ou ordinateur
  Boutique (PWA) et administration
       |              |                    |
       | pages et     | connexion Google,  | lien wa.me, envoyé
       | demandes     | signal catalogue,  | par le client
       v              | notifications      v
  Application         |                 WhatsApp
  Laravel (PHP) ----> | ----> MySQL (données du commerce)
       |              |
       v              v
  Firebase : Authentication · Cloud Messaging · Firestore (signal)
```

- **Laravel décide :** prix, stock, commandes, paiements, droits d'accès et notifications sont traités sur le serveur. Le navigateur envoie des demandes ; il ne décide jamais d'un prix.
- **Le navigateur n'écrit rien directement dans Firestore.** Il y lit seulement un signal de mise à jour du catalogue. Les photos sont servies par le serveur de l'application.
- **MySQL fait foi** pour le catalogue, le stock, les commandes et les paiements. Firestore ne contient qu'un signal de mise à jour : aucune donnée du commerce n'est dupliquée.
- **Source de vérité :** la commande enregistrée dans l'administration fait foi, pas le message WhatsApp, que le client peut modifier avant de l'envoyer.

## Technologies

| Couche | Choix |
| --- | --- |
| Application et logique serveur | Laravel 13, PHP 8.4.1 ou plus récent |
| Écrans | Blade, Livewire, Tailwind CSS, Vite |
| Application mobile | PWA : manifeste et service worker |
| Base de données principale | MySQL, avec les migrations et Eloquent |
| Signal du catalogue | Cloud Firestore (écriture par l'API REST, à valider) |
| Liaison avec Firebase | `kreait/laravel-firebase` (bibliothèque communautaire) |
| Authentification | Firebase Authentication et session Laravel |
| Photos | Serveur de l'application (disque `photos` de Laravel) |
| Notifications | Firebase Cloud Messaging |
| Tâches de fond | Planificateur, file de tâches Laravel et tâche cron du serveur |
| Hébergement | Serveur compatible PHP et MySQL (**à choisir**) |
| Commande | Lien WhatsApp `wa.me` avec récapitulatif |

## Structure prévue du dépôt

```
Gaby-Business-Service/
├── README.md
├── docs/
├── firebase.json
├── firestore.rules
├── storage.rules
└── web/                       # Application Laravel
    ├── app/                   # Contrôleurs, composants et services métier
    ├── database/              # Migrations et données de test
    ├── resources/             # Vues, CSS, JavaScript
    ├── routes/
    ├── public/                # Manifeste, service worker, icônes
    ├── tests/
    └── .env.example
```

## Feuille de route

| Phase | Contenu | Passage à la suite |
| --- | --- | --- |
| **0. Cadrage** | Réussir l'essai technique, choisir l'hébergement, préparer le catalogue, fixer budget et calendrier | Essai technique réussi, informations réunies |
| **1. V1** | Voir l'ordre de réalisation ci-dessous | Tests réussis, puis essai avec quelques clients |
| **2. Mesure et croissance** | [Fonctions prévues juste après la V1](docs/apres-v1.md), suivi hebdomadaire, offre revendeuses, catalogue partageable | Critères de réussite atteints |
| **3. Paiement** | Mobile Money (MTN, Orange Money) via un agrégateur local branché sur Laravel, factures PDF | À définir |
| **4. Extensions** | Application native si la PWA ne suffit pas (avec connexion Apple sur iOS), statistiques | À définir |
| **5. Gaby Spices** | Boutique dédiée, coffrets cadeaux, vente à la diaspora | À définir |

**Ordre de réalisation proposé pour la V1**

1. Migrations SQL, services métier Laravel, règles Firebase et tests.
2. Administration essentielle : rôles, catalogue, stock et lots, commandes, paiements et paramètres.
3. Boutique : parcours client complet et espace client.
4. Alertes, livraisons, retours et reçus.
5. Contenus, import, PWA et notifications.
6. Avis, favoris, vidéo et comparateur.
7. Tests d'ensemble et essai avec quelques clients.

Cet ordre place en dernier les fonctions dont la vente peut se passer au besoin. La V1 est **grande** : estimer sa charge avant de fixer une date.

## Identité visuelle

| Couleur | Code | Usage |
| --- | --- | --- |
| Vert profond | `#174A2F` | Confiance et sérieux |
| Or | `#E8A317` | Mise en avant et actions importantes |
| Crème | `#FFF8EC` | Fond clair et lisible |
| Rouge épice | `#7A2416` | Univers Gaby Spices |

Police : Montserrat.

## Contact

**Gaby Business & Services** · Yaoundé, Cameroun
WhatsApp : `[VOTRE NUMÉRO]` · Adresse : `[VOTRE ADRESSE]`
