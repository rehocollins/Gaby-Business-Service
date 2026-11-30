# Gaby Business & Services

> Vos achats, notre expertise.

Plateforme de commerce en ligne pour **Gaby Business & Services**, enseigne basée à Yaoundé (Cameroun). La version 1 se compose d'une **boutique web** pensée aussi pour le téléphone, d'une **application mobile Flutter** (Android) et d'une **administration web**, toutes reliées au même back-end **Firebase**. Les commandes sont enregistrées dans la plateforme, puis envoyées par le client sur **WhatsApp** avec un récapitulatif.

> **État du projet :** conception. Le code reste à écrire : ce README et les documents liés décrivent la cible. Les commandes d'installation fonctionneront une fois les fichiers créés.
>
> **Décisions :** les choix confirmés, la question encore ouverte et les informations manquantes sont dans [Décisions](docs/decisions.md).

## Documentation

| Document | Contenu |
| --- | --- |
| [Décisions](docs/decisions.md) | Choix confirmés, points ouverts et pilotage |
| [Commandes et panier](docs/commandes.md) | Calculs, parcours, statuts, paiements, stock et WhatsApp |
| [Modèle de données](docs/modele-donnees.md) | Collections Firestore et Cloud Functions |
| [Sécurité et conformité](docs/securite.md) | Règles d'accès, abus, données personnelles |
| [Installation et déploiement](docs/installation.md) | Configuration Firebase, lancement, mise en ligne |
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

### Côté client (web et Android)

Les deux applications proposent les mêmes fonctions, sauf mention contraire.

- Accueil avec bannière, catégories et produits mis en avant.
- Recherche par mot-clé, filtres par catégorie, prix et disponibilité.
- Fiche produit : photos, **variantes** (taille, couleur, poids, conditionnement), prix de détail et de gros, stock.
- Panier ouvert à tous, avec prix de gros automatique.
- Connexion Google pour commander.
- Paiement avant la livraison ou à la réception, hors de la plateforme ; état du paiement visible sur la commande.
- Saisie du nom, du téléphone, du quartier et d'un point de repère.
- Page de confirmation avec un bouton **Envoyer sur WhatsApp**, disponible aussi depuis l'historique.
- Historique des commandes.
- Aperçu (photo, nom) des liens produit partagés ; ces liens ouvrent la boutique web.
- Catalogue mis à jour en temps réel.
- Notifications des nouveaux produits, si le client les autorise (sur le web, si le navigateur les prend en charge).
- Bouton **Demande d'achat** : message WhatsApp prérempli pour l'achat à la demande.
- Suppression du compte, politique de confidentialité et conditions de vente.

### Côté administrateur

- Accès contrôlé par Firebase Authentication et le document `admins/{UID}`.
- Produits et variantes : création, modification, publication et dépublication ; suppression.
- Catégories (suppression bloquée si elles contiennent des produits).
- Commandes : confirmation, modification avec accord du client, livraison, annulation, historique.
- Paiements : enregistrement des encaissements et remboursements, soldes restants.
- Stock en ligne, **séparé du magasin** : ajouts à la réserve, retraits, corrections, alerte de seuil bas.
- Paramètres : numéro WhatsApp, quartiers de livraison et tarifs.

**Hors V1 :** application iOS, administration mobile, connexion Apple, paiement intégré à la plateforme (Mobile Money), comptes revendeuses avancés, tableaux de statistiques, serveur dédié.

## Architecture

```
  Boutique et administration (React)   +   Application Android (Flutter)
       |                       |
       | données et demandes   | lien wa.me, envoyé par le client
       v                       v
  Firebase                  WhatsApp
  Hosting · Authentication · Firestore · Storage
  Cloud Functions · Cloud Messaging
```

**La logique sensible reste côté serveur :** prix, stock, commandes et notifications sont traités par des Cloud Functions, communes au web et au mobile. Les applications affichent les données et envoient des demandes ; elles ne décident jamais d'un prix. L'administration écrit directement le catalogue et les paramètres, sous le contrôle des règles de sécurité.

**Source de vérité :** la commande enregistrée dans l'administration fait foi, pas le message WhatsApp, que le client peut modifier avant de l'envoyer.

## Technologies

| Couche | Choix |
| --- | --- |
| Boutique et administration | React, TypeScript, Tailwind CSS, Vite |
| Application mobile | Flutter, Riverpod, go_router (Android en V1, iOS ensuite) |
| Base de données | Cloud Firestore |
| Authentification | Firebase Authentication |
| Logique serveur | Cloud Functions (TypeScript) |
| Photos | Firebase Storage |
| Notifications | Firebase Cloud Messaging |
| Protection | Firebase App Check |
| Hébergement | Firebase Hosting |
| Commande | Lien WhatsApp `wa.me` avec récapitulatif |

## Structure prévue du dépôt

```
Gaby-Business-Service/
├── README.md
├── docs/
├── firebase.json
├── firestore.rules
├── firestore.indexes.json
├── storage.rules
├── storefront-web/            # Boutique et administration
│   ├── src/
│   └── .env.example
├── functions/                 # Cloud Functions (TypeScript)
└── mobile/                    # Application Flutter
```

## Démarrage rapide

Une fois le code créé et Firebase configuré ([guide complet](docs/installation.md)) :

```powershell
cd storefront-web
npm install
npm run dev
```

La boutique sera accessible sur **http://localhost:5173**. Pour l'application Android, voir le [guide d'installation](docs/installation.md#application-mobile-android).

## Feuille de route

| Phase | Contenu | Passage à la suite |
| --- | --- | --- |
| **0. Cadrage** | Préparer le catalogue, compléter les informations manquantes, fixer budget et calendrier | Informations réunies |
| **1. V1** | Voir l'ordre de réalisation ci-dessous | Tests web et Android réussis, puis essai avec quelques clients |
| **2. Mesure et croissance** | Suivi hebdomadaire, offre revendeuses, catalogue partageable | Critères de réussite atteints |
| **3. Paiement** | Mobile Money (MTN, Orange Money) via un agrégateur local branché sur une Cloud Function, factures PDF | À définir |
| **4. Extensions** | Application iOS (avec connexion Apple), statistiques, administration mobile, serveur dédié (Node ou Dart avec PostgreSQL) si Firestore devient limitant | À définir |
| **5. Gaby Spices** | Boutique dédiée, coffrets cadeaux, vente à la diaspora | À définir |

**Ordre de réalisation proposé pour la V1**

1. Back-end : modèle de données, règles, Cloud Functions et leurs tests.
2. Administration web : catalogue, stock, commandes et paramètres.
3. Boutique web : parcours client complet.
4. Application Android : même parcours, sur les mêmes fonctions déjà validées.
5. Tests d'ensemble et essai avec quelques clients.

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
