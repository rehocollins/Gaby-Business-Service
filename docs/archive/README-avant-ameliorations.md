# Gaby Business & Services

> Vos achats, notre expertise.

Plateforme de commerce en ligne pour **Gaby Business & Services**, enseigne basée à Yaoundé (Cameroun). La version 1 se compose d'une **boutique web** (React + TypeScript + Tailwind CSS), d'une **application mobile** (Flutter) et d'une **administration web**, toutes reliées au même back-end **Firebase**. Les commandes sont envoyées sur **WhatsApp** avec un récapitulatif.

> **État du projet :** en cours de développement. Ce README décrit la cible de la version 1 ; les commandes d'installation et de déploiement ne fonctionneront qu'une fois les fichiers correspondants créés.

---

## Sommaire

1. [Présentation de l'entreprise](#1-présentation-de-lentreprise)
2. [Objectifs](#2-objectifs)
3. [Périmètre de la version 1](#3-périmètre-de-la-version-1)
4. [Architecture](#4-architecture)
5. [Technologies](#5-technologies)
6. [Structure du dépôt](#6-structure-du-dépôt)
7. [Modèle de données Firestore](#7-modèle-de-données-firestore)
8. [Panier et règles de calcul](#8-panier-et-règles-de-calcul)
9. [Sécurité](#9-sécurité)
10. [Configuration Firebase](#10-configuration-firebase)
11. [Installation et lancement](#11-installation-et-lancement)
12. [Déploiement](#12-déploiement)
13. [Feuille de route](#13-feuille-de-route)
14. [Identité visuelle](#14-identité-visuelle)
15. [Contact](#15-contact)

---

## 1. Présentation de l'entreprise

| Activité | Description |
| --- | --- |
| Supermarché | Équipements de maison, soins de peau, sous-vêtements femmes, hommes et enfants |
| Achat de marchandises | Pour particuliers et professionnels, achat à la demande |
| Vente en gros et au détail | Prix de détail et prix de gros par quantité |
| Approvisionnement | Boutiques et revendeuses |
| Gaby Spices | Marque d'épices africaines (poivre de Penja, djansang, pèbè, gingembre, piment, mélanges) |
| Livraison | Commandes et livraisons à Yaoundé |

**Promesse :** de bons produits, des prix compétitifs et un service sérieux.

---

## 2. Objectifs

1. Offrir une vitrine en ligne claire, rapide et utilisable sur téléphone.
2. Permettre à l'administrateur de gérer le catalogue sans développeur.
3. Publier un produit en un clic, visible tout de suite côté client.
4. Gérer deux niveaux de prix : **détail** et **gros** (quantité minimale).
5. Recevoir les commandes simplement (WhatsApp d'abord, paiement en ligne ensuite).
6. Valider la demande avec un volume réel avant d'ajouter de la complexité technique.

---

## 3. Périmètre de la version 1

| Fonction | Web | Mobile |
| --- | :---: | :---: |
| Catalogue, recherche, catégories | ✅ | ✅ |
| Fiche produit (photos, prix détail, prix de gros, stock) | ✅ | ✅ |
| Panier avec prix de gros automatique | ✅ | ✅ |
| Choix du quartier de livraison et total | ✅ | ✅ |
| Commande envoyée sur WhatsApp avec récapitulatif | ✅ | ✅ |
| Notifications de nouveaux produits | ✅ | ✅ |
| Connexion client (Google) | ✅ | ✅ |
| Historique des commandes | ✅ | ✅ |
| Administration : produits, catégories, commandes, stock, paramètres | ✅ | ⏳ |

L'administration se fait **sur le web uniquement** dans la V1 : un tableau de bord se gère mieux sur grand écran, et cela évite de dupliquer les formulaires.

**Hors V1 :** connexion Apple, paiement Mobile Money, comptes revendeuses avancés, statistiques, administration mobile, serveur dédié.

### Interface client

- Accueil avec bannière, catégories et produits mis en avant.
- Recherche par mot-clé, filtres par catégorie, prix et disponibilité.
- Panier disponible pour tout visiteur, connecté ou non ; connexion Google requise pour valider la commande.
- Catalogue mis à jour **en temps réel**.

### Interface administrateur

- Connexion Firebase Authentication, accès contrôlé par le document `admins/{UID}`.
- Création, modification, suppression et **publication / dépublication** des produits.
- Gestion des catégories (suppression bloquée si elles contiennent des produits).
- Gestion des commandes : nouvelle, confirmée, en livraison, livrée, annulée.
- Gestion du stock avec alerte de seuil bas.
- Paramètres : numéro WhatsApp, quartiers de livraison et tarifs.

---

## 4. Architecture

```
  Boutique web (React)        Application mobile (Flutter)
          \                              /
           \                            /
            ------  Firebase  ----------
            Firestore · Authentication · Storage
            Cloud Functions · Cloud Messaging
                         |
                  WhatsApp (commande)
```

Principe : **un seul cerveau, deux écrans**. Toute la logique sensible (prix, stock, création des commandes, notifications) s'exécute dans des **Cloud Functions**. Les applications web et mobile affichent les données et envoient des demandes ; elles ne décident jamais d'un prix.

### Publier un produit, visible tout de suite

```
Administrateur (web)          Firestore                Clients (web + mobile)
        |                         |                              |
        |-- enregistre produit -->|                              |
        |   published = true      |-- écoute temps réel -------->|
        |                         |                              |-- la carte produit
        |                         |-- Cloud Function ----------->|   apparaît
        |                         |   notification push          |
        |                         |   (1re publication)          |
```

Firestore fournit la synchronisation en temps réel : aucun serveur WebSocket n'est à construire.

---

## 5. Technologies

| Couche | Choix |
| --- | --- |
| Boutique web et administration | React, TypeScript, Tailwind CSS, Vite |
| Application mobile | Flutter (Android d'abord, iOS ensuite) |
| État mobile | Riverpod |
| Navigation mobile | go_router |
| Base de données | Cloud Firestore |
| Authentification | Firebase Authentication |
| Logique serveur | Cloud Functions (TypeScript) |
| Photos | Firebase Storage |
| Notifications | Firebase Cloud Messaging |
| Hébergement web | Firebase Hosting |
| Commande | Lien WhatsApp `wa.me` avec récapitulatif |

**Évolutions possibles, selon le volume de commandes :**

| Étape | Technologie | Déclencheur suggéré |
| --- | --- | --- |
| Paiement | Agrégateur Mobile Money local (MTN, Orange Money), branché via Cloud Function | À définir selon le nombre de commandes |
| Serveur dédié | Node ou Dart + PostgreSQL | Seulement si Firestore devient limitant |

---

## 6. Structure du dépôt

```
Gaby-Business-Service/
├── README.md
├── firebase.json
├── firestore.rules            # Règles de sécurité Firestore
├── storage.rules              # Règles de sécurité Storage
├── storefront-web/            # Boutique et administration (React/TS/Tailwind)
│   ├── src/
│   └── .env.example
├── lib/                       # Application Flutter
├── android/, ios/             # Cibles mobiles Flutter
└── functions/                 # Cloud Functions (TypeScript)
```

---

## 7. Modèle de données Firestore

### `products/{productId}`

| Champ | Type | Rôle |
| --- | --- | --- |
| `name` | texte | Nom du produit |
| `categoryId` | texte | Catégorie |
| `description` | texte | Description |
| `price` | entier | Prix de détail (FCFA) |
| `wholesalePrice` | entier | Prix de gros (FCFA) |
| `minWholesaleQty` | entier | Quantité minimale pour le prix de gros |
| `stock` | entier | Quantité disponible |
| `images` | liste de textes | Jusqu'à 5 photos |
| `published` | booléen | Visible côté client ou non |
| `createdAt`, `updatedAt` | horodatage | Suivi |
| `notifiedAt` | horodatage | Date d'envoi de la notification, écrite uniquement par la Cloud Function |

### Autres collections

| Collection | Contenu |
| --- | --- |
| `categories/{id}` | `name`, `order` |
| `deliveryZones/{id}` | `name` (quartier), `fee`, `freeAbove` |
| `settings/store` | `whatsappNumber`, `currency` (lecture publique : aucune donnée privée) |
| `admins/{uid}` | `active: true` (non modifiable depuis les applications) |
| `orders/{id}` | `number`, `userId`, `items`, `deliveryZone`, `deliveryFee`, `subtotal`, `total`, `status`, `createdAt` |
| `carts/{userId}` | `items` (`productId`, `quantity`), `updatedAt` |
| `deviceTokens/{id}` | jeton FCM, plateforme, `userId` éventuel |

Chaque ligne de commande (`items`) contient `productId`, `productName`, `unitPrice` **figé**, `quantity` et `total`. Une modification de prix ultérieure ne change donc pas les commandes passées.

**Statuts d'une commande :** `pending` → `confirmed` → `delivering` → `delivered`. Une commande non livrée peut passer à `cancelled`.

**Annulation :** seul un administrateur annule une commande, via la Cloud Function `cancelOrder`. Dans une même transaction, elle vérifie que la commande n'est ni livrée ni déjà annulée, passe son statut à `cancelled` et rétablit le stock. Le stock n'est donc rétabli qu'une seule fois. `cancelled` est un statut définitif. Pour une commande en cours de livraison, l'annulation se fait après le retour de la marchandise.

---

## 8. Panier et règles de calcul

Le panier est ouvert à tout visiteur.

**Parcours client**

1. Sur la fiche produit, le client choisit la quantité et ajoute au panier.
2. Le compteur du panier se met à jour immédiatement.
3. Dans le panier, il modifie les quantités, retire un article ou vide le panier.
4. Il choisit son quartier de livraison à Yaoundé et voit le total.
5. Il valide, après s'être connecté avec Google si ce n'est pas déjà fait : la commande est enregistrée, le panier est vidé et WhatsApp s'ouvre avec le récapitulatif.

**Règles**

| Règle | Détail |
| --- | --- |
| Prix unitaire | Prix de gros si la quantité atteint `minWholesaleQty`, sinon prix de détail |
| Sous-total | Somme de `prix unitaire × quantité` pour chaque ligne |
| Économie gros | Différence avec le prix de détail, affichée au client |
| Livraison | Tarif fixé par quartier, gratuite au-dessus d'un montant à définir |
| Total | Sous-total + livraison |

Exemple : poivre de Penja, détail 2 500 FCFA, gros 2 000 FCFA dès 12 unités.

| Quantité | Prix unitaire | Total | Économie |
| --- | --- | --- | --- |
| 5 | 2 500 | 12 500 | 0 |
| 12 | 2 000 | 24 000 | 6 000 |

**Cohérence et sécurité**

- La quantité est plafonnée au stock disponible, avec un message clair.
- Un produit dépublié, supprimé ou en rupture est signalé dans le panier et retiré à la validation.
- Le panier affiché dans l'application est une **estimation** : la Cloud Function `createOrder` **recalcule tous les prix et contrôle le stock** à la validation. Les montants envoyés par l'application ne sont jamais crus.
- Le stock est décrémenté dans la même transaction que la création de la commande, pour éviter de vendre deux fois le dernier article.

**Persistance**

- Visiteur non connecté : panier gardé sur l'appareil (`localStorage` sur le web, `shared_preferences` sur mobile).
- Client connecté : panier enregistré dans `carts/{userId}` et retrouvé sur tous ses appareils.
- À la connexion, le panier local est **fusionné** avec le panier enregistré (quantités additionnées, dans la limite du stock).

**Message WhatsApp généré à la validation**

```
Bonjour, je souhaite commander chez Gaby Business & Services :
- 12 × Poivre de Penja 100 g (2 000 FCFA) = 24 000 FCFA
- 2 × Savon au karité (1 500 FCFA) = 3 000 FCFA
Livraison (Bastos) : 1 000 FCFA
Total : 28 000 FCFA
Commande n° GBS-000123
```

---

## 9. Sécurité

- **Règles Firestore** : lecture publique des produits publiés, des catégories, des quartiers et de `settings/store` ; écriture du catalogue, des quartiers et des paramètres réservée aux UID présents dans `admins` avec `active: true`. Les administrateurs lisent toutes les commandes et ne peuvent en modifier directement que le statut. Les paniers suivent les règles ci-dessous.
- Chaque client écrit uniquement son propre panier.
- Le champ `notifiedAt` d'un produit ne peut pas être écrit depuis les applications.
- L'annulation passe uniquement par la Cloud Function `cancelOrder`, qui vérifie le rôle administrateur. Les règles interdisent d'écrire le statut `cancelled` directement ou de modifier une commande annulée.
- Le document `admins/{UID}` ne peut pas être modifié depuis les applications ; une connexion sociale ne donne jamais le rôle administrateur automatiquement.
- Création de commande uniquement via la Cloud Function `createOrder` (validation des données, prix et stock côté serveur).
- `createOrder` refuse les visiteurs non connectés et les comptes anonymes ; `userId` est tiré du jeton d'authentification, jamais des données envoyées par l'application.
- Un client ne lit que ses propres commandes et son propre panier.
- Taille et type des images contrôlés avant l'envoi (règles Storage).
- HTTPS obligatoire en production (inclus avec Firebase Hosting).
- **Aucun mot de passe ni secret dans le dépôt.** Les fichiers `.env.local` et les clés privées sont exclus par `.gitignore`.
- Les règles de sécurité doivent être **testées** (émulateur Firebase) avant la mise en ligne.

---

## 10. Configuration Firebase

### Authentification

1. Dans Firebase Console > **Authentication > Sign-in method**, activez **E-mail/Mot de passe** et **Google** (et **Anonyme** pour l'enregistrement des jetons de notification).
2. Ajoutez les domaines du site dans **Authentication > Settings > Authorized domains** (y compris `localhost` en développement).
3. Créez le compte administrateur, puis ajoutez dans Firestore le document `admins/{UID}` avec `active: true`.
4. Android : enregistrez les empreintes SHA-1 et SHA-256 de signature dans les paramètres de l'application Firebase, puis récupérez le fichier `google-services.json` à jour.

### Web

Copiez `storefront-web/.env.example` vers `storefront-web/.env.local` et renseignez les valeurs de l'application Web Firebase :

```
VITE_FIREBASE_API_KEY=
VITE_FIREBASE_AUTH_DOMAIN=
VITE_FIREBASE_PROJECT_ID=
VITE_FIREBASE_STORAGE_BUCKET=
VITE_FIREBASE_MESSAGING_SENDER_ID=
VITE_FIREBASE_APP_ID=
VITE_FIREBASE_VAPID_KEY=
VITE_WHATSAPP_NUMBER=[VOTRE NUMÉRO]
```

`VITE_WHATSAPP_NUMBER` s'écrit au format international, sans `+` ni espaces. Le numéro peut aussi être modifié depuis l'administration (`settings/store`) et il est alors partagé en temps réel entre web et mobile.

### Notifications

1. Configurez **Cloud Messaging** pour Android.
2. Web : créez une clé Web Push (VAPID) dans Cloud Messaging et renseignez `VITE_FIREBASE_VAPID_KEY`. Le site doit être servi en HTTPS.
3. Une notification est envoyée à la première publication d'un produit (`published: true` et `notifiedAt` vide). La Cloud Function renseigne `notifiedAt` : dépublier puis republier ne renvoie rien. Une pression ouvre la fiche produit.
4. Android 13 et ultérieur demande l'autorisation à l'utilisateur.

### Facturation

Les **Cloud Functions** et **Firebase Storage** nécessitent le forfait **Blaze** (paiement à l'usage, carte bancaire requise). Vérifiez la tarification actuelle sur le site de Firebase.

---

## 11. Installation et lancement

### Prérequis

- Node.js (version LTS) et npm
- [Flutter SDK](https://docs.flutter.dev/get-started/install) (inclut Dart)
- Firebase CLI : `npm install -g firebase-tools`
- Un projet Firebase configuré (section 10)

### Boutique web

```powershell
cd storefront-web
npm install
npm run dev
```

La boutique est accessible sur **http://localhost:5173** (port par défaut de Vite ; le port 8080 reste libre pour l'émulateur Firestore).

### Application mobile (Android)

```powershell
flutter pub get
flutter run -d <ID_DE_VOTRE_APPAREIL>
```

### Cloud Functions

```powershell
cd functions
npm install
npm run build
```

### Émulateurs Firebase (tests locaux)

```powershell
firebase emulators:start
```

---

## 12. Déploiement

```powershell
# Règles de sécurité
firebase deploy --only firestore:rules,storage

# Cloud Functions
firebase deploy --only functions

# Boutique web
cd storefront-web
npm run build
cd ..
firebase deploy --only hosting
```

Pour les premiers tests mobiles, un fichier APK peut être partagé directement. La publication sur le Play Store demande un compte développeur Google et un délai de validation.

---

## 13. Feuille de route

| Phase | Contenu |
| --- | --- |
| **1. Base (V1)** | Firestore et règles, Cloud Functions (commande, notifications), administration web, boutique web, application Flutter, commande WhatsApp |
| **2. Croissance** | Offre revendeuses et boutiques, catalogue partageable, suivi hebdomadaire (commandes, panier moyen, part gros/détail) |
| **3. Paiement** | Mobile Money (MTN, Orange Money), factures PDF, connexion Apple |
| **4. Extension** | Administration mobile, statistiques, serveur dédié si nécessaire |
| **5. Gaby Spices** | Boutique dédiée, coffrets cadeaux, vente à la diaspora |

**Seuils de décision à fixer** (exemple) : ajouter Mobile Money à un certain nombre de commandes par semaine, reconsidérer un serveur dédié à un volume supérieur. Les valeurs exactes sont à définir selon l'activité réelle.

---

## 14. Identité visuelle

| Couleur | Code | Usage |
| --- | --- | --- |
| Vert profond | `#174A2F` | Confiance et sérieux |
| Or | `#E8A317` | Mise en avant et actions importantes |
| Crème | `#FFF8EC` | Fond clair et lisible |
| Rouge épice | `#7A2416` | Univers Gaby Spices |

Police : Montserrat.

---

## 15. Contact

**Gaby Business & Services** · Yaoundé, Cameroun
WhatsApp : `[VOTRE NUMÉRO]` · Adresse : `[VOTRE ADRESSE]`
