# Installation et déploiement

[← Retour au README](../README.md)

> Le code est [en cours d'écriture](../web/README.md). Hormis l'[essai technique](#résultats-de-lessai) et les tests décrits dans le README de l'application, ces étapes n'ont pas encore été testées.

## Prérequis

- PHP **8.4.1** ou plus récent (les composants Symfony 8 de l'application l'exigent ; `composer.json` annonce encore `^8.3`), avec les extensions demandées par Laravel, dont `pdo_mysql`, **`sodium`** (exigée par la bibliothèque Firebase), **`gd`** avec JPEG, PNG et WebP, et **`exif`** (photos des produits)
- [Composer](https://getcomposer.org/)
- Serveur **MySQL**, dans une version prise en charge par Laravel
- Node.js (version LTS) et npm, pour construire les fichiers CSS et JavaScript
- Firebase CLI : `npm install -g firebase-tools`
- Java (JDK) **21 ou plus récent**, nécessaire aux émulateurs Firestore et Storage avec les versions récentes de Firebase CLI
- Deux projets Firebase : **développement** et **production**

Utiliser la **même version majeure** de MySQL en développement, en test et en production. L'hébergeur doit proposer MySQL, et non seulement MariaDB.

## Étape 0 : essai technique

**À faire avant de développer.** La liaison Laravel–Firebase passe par [`kreait/laravel-firebase`](https://packagist.org/packages/kreait/laravel-firebase), une bibliothèque communautaire : vérifier la version compatible au moment de l'installation.

- [x] Créer un projet Laravel d'essai, relié à MySQL
- [x] Deux demandes simultanées sur le dernier article : une seule réussit
- [x] Installer la bibliothèque sans l'extension `grpc`
- [x] Vérifier un jeton Firebase Authentication (**émulateur**)
- [x] Envoyer une photo dans Storage (**émulateur**)
- [x] Écrire le document `public/catalog` dans Firestore **par l'API REST** ([documentation](https://firebase.google.com/docs/firestore/use-rest-api)), sans l'extension `grpc` (**émulateur**)
- [ ] Refaire ces trois essais sur le **projet Firebase de développement**, avec un compte de service
- [ ] Envoyer une notification d'essai (impossible avec les émulateurs)
- [ ] Vérifier que l'hébergeur envisagé répond aux besoins ci-dessous

Le client Firestore principal pour PHP [exige l'extension gRPC](https://docs.cloud.google.com/php/docs/reference/cloud-firestore/latest/FirestoreClient). Comme Laravel n'écrit qu'un seul document, l'API REST devrait permettre de s'en passer : **l'essai doit le confirmer**, ainsi que l'installation des bibliothèques sans cette extension.

### Résultats de l'essai

Essai local du 30 novembre 2026 sous Windows : PHP 8.5.13, Laravel 13.44.1, `kreait/laravel-firebase` 7.3.0, MySQL 8.4.9 (isolation `REPEATABLE READ`). Chaque tentative tournait dans un processus séparé, sur un schéma simplifié : une variante, des clients et des commandes. Le code d'essai est jetable et ne fait pas partie du dépôt.

| Scénario | Résultat |
| --- | --- |
| 2 clients sur le dernier article | Une seule commande, stock à 0, à chacun des 20 tours |
| 8 clients sur le dernier article | Une seule commande à chacun des 5 tours |
| Même demande envoyée 5 fois en même temps | Une seule commande à chacun des 5 tours |
| 6 demandes simultanées d'un même client | Exactement 3 commandes à chacun des 5 tours |
| Témoin sans verrou | Dernier article vendu **deux fois** à chacun des 5 tours : le test détecte bien la faille |
| Lecture ordinaire avant le verrou du client | **6 commandes au lieu de 3** à chacun des 5 tours : voir [la règle](modele-donnees.md#transactions-et-concurrence) |

- La bibliothèque Firebase s'installe sans l'extension `grpc`. Le paquet PHP `grpc/grpc`, installé comme dépendance, n'est pas cette extension.
- `sodium` est indispensable : un PHP qui ne la propose pas ne convient pas.

#### Liaison Firebase, sur les émulateurs

Projet fictif `demo-gaby`, Java 21, Firebase CLI 15.36.0, règles conformes à la [page de sécurité](securite.md). Les **22 contrôles** du dernier passage ont réussi.

| Contrôle | Résultat |
| --- | --- |
| Jeton e-mail et connexion Google **simulée** | Vérifiés ; le mode de connexion est lisible |
| Jeton d'un autre projet ou expiré | Refusé |
| Jeton révoqué | Refusé **seulement si le contrôle de révocation est demandé** ; sinon encore accepté |
| Faux jeton, **avec** `FIREBASE_AUTH_EMULATOR_HOST` | **Accepté** : la signature n'est pas vérifiée |
| Faux jeton, **sans** cette variable (sans signature, ou signé avec une clé inconnue) | Refusé |
| Photo envoyée puis relue | Identique avec l'envoi reprenable |
| Visiteur sur Storage | Lit une photo de produit ; ne lit pas d'autre fichier et n'envoie rien |
| `public/catalog` par l'API REST | Écriture et incrément réussis |
| Visiteur et utilisateur connecté sur Firestore | Écritures et lectures interdites refusées ; le visiteur lit `public/catalog` |

Trois règles en découlent :

1. **L'application refuse de démarrer en production** si une variable d'émulateur est définie ([sécurité](securite.md#connexion)).
2. La vérification d'une connexion demande **toujours le contrôle de révocation**.
3. **Envoi des fichiers vers Storage en mode reprenable** (`resumable`), puis contrôle de l'intégrité. Avec l'envoi par défaut, une image de 70 octets est revenue avec 2 octets ajoutés au début, donc corrompue, sur l'émulateur. Le comportement du vrai service n'est pas connu. En mode reprenable, des fichiers de 70 octets et d'environ 1 Mo sont revenus identiques. L'essai a utilisé directement le client `google/cloud-storage` pour viser l'émulateur.

**Certificats HTTPS :** le PHP installé par `winget` sous Windows n'en avait aucun de configuré, et la connexion aux clés publiques de Google échouait. Renseignez `curl.cainfo` et `openssl.cafile` dans `php.ini` avec un fichier de certificats à jour. **Ne désactivez jamais la vérification HTTPS.** Sur le poste d'essai, le fichier fourni par Git pour Windows a été utilisé.

**Non testés :** le vrai service Firebase (dont l'authentification du serveur par compte de service, nécessaire à l'écriture REST), la vraie connexion Google dans un navigateur, les notifications, l'hébergeur, et le code complet d'une commande (prix, réductions, lots, retours). Les tests de la [page de qualité](exploitation.md) restent à écrire.

## Base de données locale

Avec un compte administrateur MySQL, créez une base de développement et une **base de test séparée** :

```sql
CREATE DATABASE gaby_dev CHARACTER SET utf8mb4;
CREATE DATABASE gaby_test CHARACTER SET utf8mb4;
```

Créez ensuite un compte dédié à ces bases, avec un mot de passe que vous choisissez. Ne mettez pas ce mot de passe dans le dépôt.

**Les tests automatisés effacent leur base.** Configurez-les sur `gaby_test` uniquement, jamais sur la base de développement ou de production.

## Configuration Firebase

À faire pour chacun des deux projets.

### Services à activer

- **Authentication :** fournisseurs **Google** (clients) et **E-mail/Mot de passe** (administrateurs).
- **Firestore :** il ne contiendra que `public/catalog`.
- **Storage** et **Cloud Messaging**.

Ajoutez les domaines du site dans **Authentication > Settings > Authorized domains** (`localhost` et `127.0.0.1` seulement pour le projet de développement).

La connexion Google par redirection demande une configuration particulière lorsque le site n'est pas hébergé chez Firebase : suivre la documentation Firebase en vigueur et tester la PWA installée.

### Compte de service

Le serveur a besoin d'un compte de service du projet, **même pour la seule connexion** : sans lui, la bibliothèque refuse de créer son module d'authentification sur le vrai service. Les tests avec l'émulateur d'authentification s'en passent. Une clé, si elle est utilisée, se range **hors du dépôt et hors de `public`** (voir [Sécurité](securite.md#accès-et-secrets)).

**En développement, sans fichier de clé.** Google peut interdire la création de clés dans une organisation ; ne levez pas cette protection pour autant. Le poste utilise alors l'identité du compte de service avec [Google Cloud CLI](https://docs.cloud.google.com/docs/authentication/set-up-adc-local-dev-environment), et `FIREBASE_CREDENTIALS` reste vide :

1. Installer l'outil, puis `gcloud init` avec le compte qui gère Firebase, sur le projet de développement.
2. Activer l'API `iamcredentials.googleapis.com`.
3. Donner à votre compte le rôle **Créateur de jetons du compte de service** (`roles/iam.serviceAccountTokenCreator`), **sur le seul compte de service** `firebase-adminsdk-…`, et non sur tout le projet. Quelques minutes peuvent être nécessaires avant qu'il prenne effet.
4. `gcloud auth application-default login --impersonate-service-account=ADRESSE_DU_COMPTE_DE_SERVICE`

Le fichier local d'identifiants (`%APPDATA%\gcloud\application_default_credentials.json` sous Windows) contient un accès **durable lié à votre compte Google** : ne le partagez pas, et utilisez un ordinateur personnel de confiance. Cette méthode **ne vaut pas pour la production**, dont la méthode reste à choisir avec l'hébergeur.

## Variables

Copiez `web/.env.example` vers `web/.env`. Principales valeurs (les noms propres à la bibliothèque sont à confirmer avec la version installée) :

```
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8001

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=gaby_dev
DB_USERNAME=
DB_PASSWORD=

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

FIREBASE_PROJECT_ID=
FIREBASE_CREDENTIALS=
FIREBASE_STORAGE_DEFAULT_BUCKET=
SHOP_WHATSAPP_NUMBER=

VITE_FIREBASE_API_KEY=
VITE_FIREBASE_AUTH_DOMAIN=
VITE_FIREBASE_PROJECT_ID=
VITE_FIREBASE_STORAGE_BUCKET=
VITE_FIREBASE_MESSAGING_SENDER_ID=
VITE_FIREBASE_APP_ID=
VITE_FIREBASE_VAPID_KEY=
```

- Le **numéro WhatsApp** se règle dans l'espace équipe, page **Réglages** (propriétaire). `SHOP_WHATSAPP_NUMBER` sert seulement de secours tant que rien n'y est enregistré ; il peut rester vide.

## E-mails au personnel

Chaque nouvelle commande est envoyée par e-mail à l'adresse enregistrée par le propriétaire (**Équipe > Réglages**). Il faut un **service d'envoi d'e-mails** (SMTP ou API) : renseignez les variables `MAIL_*` de Laravel dans `web/.env`, sans les ajouter au dépôt, et configurez les enregistrements du domaine demandés par le service. Avec `MAIL_MAILER=log` (réglage de départ), **rien n'est envoyé**. La V1 n'envoie pas d'e-mails aux clients.

Exemple avec Gmail pour un essai :

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
```

- `MAIL_PASSWORD` est un [mot de passe d'application Google](https://support.google.com/accounts/answer/185833?hl=fr) (la validation en deux étapes doit être activée), jamais le mot de passe habituel. Google le déconseille en général, car il donne accès au compte : utilisez **une boîte réservée à la boutique** pour l'envoi, et supprimez ce mot de passe dès qu'il ne sert plus.
- `MAIL_USERNAME` et `MAIL_FROM_ADDRESS` : l'adresse de cette boîte. Le destinataire, lui, se règle dans l'espace équipe.
- Vérifiez ensuite avec le bouton **M'envoyer un e-mail d'essai**.
- L'envoi part juste après la réponse au client, **sans nouvelle tentative** en cas de panne : l'échec est écrit dans le journal du serveur, et la commande reste visible dans l'espace équipe.

L'import Excel demande une bibliothèque de lecture à choisir, avec les extensions PHP qu'elle exige.

## Photos des produits

Les photos sont rangées sur le serveur, dans `web/storage/app/public/photos`, et servies à l'adresse `/storage/photos`.

1. Dans `php.ini` : `upload_max_filesize = 10M` et `post_max_size = 90M` (8 photos à la fois). Réglez aussi la limite du serveur web, puis **redémarrez** PHP.
2. Créer le lien une fois : `php artisan storage:link`.
3. Chez l'hébergeur, vérifiez que ce dossier **survit à une mise à jour** de l'application, et **sauvegardez-le** avec la base : sans les fichiers, la base ne suffit pas.
4. Vérifiez que le serveur web n'exécute aucun script dans le dossier des photos.

Le serveur relit chaque image et la réécrit en WebP, en deux tailles : le fichier envoyé n'est pas gardé, ni les informations cachées comme le lieu de la prise de vue. La mémoire PHP est portée à 384 Mo pendant ce travail : l'hébergeur doit le permettre.

## Envoi des vidéos

Le rangement des vidéos reste à décider.

Pour accepter les vidéos produit (jusqu’à 30 Mo), réglez les limites d'envoi de PHP (`upload_max_filesize = 32M`, `post_max_size = 90M`) et celles du serveur web. Vérifiez que l'hébergeur les autorise. La lecture des vidéos consomme du trafic : suivez ce coût là où elles seront rangées.

## PWA

- Ajoutez un manifeste (nom, couleurs, icônes, mode d'affichage) et un service worker dans `web/public/`.
- La PWA exige HTTPS en production ; `localhost` suffit pour les essais sur ordinateur.
- Sur Android, le navigateur peut proposer l'installation. Sur iPhone et iPad, le client utilise **Ajouter à l'écran d'accueil**.
- Prévoyez la mise à jour du service worker pour que les clients ne gardent pas une ancienne version.

## Notifications web

1. Dans Cloud Messaging, créez une clé Web Push (VAPID) et renseignez `VITE_FIREBASE_VAPID_KEY`.
2. Faites travailler la PWA et la messagerie avec le même service worker.
3. Ne demandez l'autorisation qu'après une action du client.
4. La prise en charge dépend du navigateur. Sur iPhone et iPad, le site doit notamment être ajouté à l'écran d'accueil. La boutique doit rester pleinement utilisable sans notifications.

## Facturation

**Firebase Storage** demande le forfait **Blaze** (paiement à l'usage, moyen de paiement requis). L'**hébergement Laravel et MySQL** est un coût séparé. Vérifiez les tarifs actuels et configurez des **alertes de budget**. Une alerte ne plafonne pas la dépense.

## Lancement local

Une fois l'application créée dans `web/`, MySQL démarré et les variables renseignées :

```powershell
cd web
```

```powershell
composer install
```

```powershell
npm install
```

Pour une première installation seulement, générez la clé de l'application :

```powershell
php artisan key:generate
```

Créez les tables. Les tables des sessions, du cache et de la file de tâches font partie des migrations :

```powershell
php artisan migrate
```

La création des paramètres initiaux et du premier propriétaire passera par des commandes du projet, à écrire et documenter.

Lancez ensuite chacune de ces commandes dans son propre terminal. Les quatre premières depuis `web/` :

```powershell
php artisan serve --port=8001
```

```powershell
npm run dev
```

```powershell
php artisan queue:listen
```

```powershell
php artisan schedule:work
```

La cinquième depuis la racine du dépôt :

```powershell
firebase emulators:start
```

La boutique est accessible sur **http://127.0.0.1:8001**. Vite (port 5173) sert uniquement les fichiers CSS et JavaScript.

Reliez Laravel (y compris l'appel REST vers Firestore) et le JavaScript aux émulateurs. **Vérifiez qu'aucun essai n'écrit dans le projet de production.**

## Déploiement

### Choisir l'hébergement

Firebase Hosting seul **n'exécute pas PHP**. L'hébergeur doit offrir :

- PHP 8.4.1 ou plus récent, avec les extensions nécessaires ;
- MySQL, avec des sauvegardes possibles ;
- HTTPS et une racine web pointant vers `web/public` ;
- des connexions sortantes vers les services Firebase ;
- une tâche planifiée chaque minute et le traitement de la file de tâches.

Un serveur privé (VPS) ou un hébergement mutualisé peut convenir s'il remplit réellement ces conditions.

### Règles Firebase

Depuis la racine du dépôt, associez les alias `dev` et `prod` aux deux projets :

```powershell
firebase use --add
```

Validez sur `dev`, exécutez les [tests](exploitation.md), puis déployez en production :

```powershell
firebase deploy --only firestore:rules,storage --project prod
```

### Application Laravel

**Sauvegardez la base avant chaque migration en production.** Testez d'abord la migration sur une copie sans données personnelles réelles, et prévoyez comment revenir en arrière : annuler une migration peut détruire des données.

Sur le serveur, dans `web/`, avec la configuration de production (`APP_ENV=production`, `APP_DEBUG=false`) :

```powershell
composer install --no-dev --optimize-autoloader
```

```powershell
npm ci
```

```powershell
npm run build
```

```powershell
php artisan migrate --force
```

```powershell
php artisan optimize
```

```powershell
php artisan queue:restart
```

La clé `APP_KEY` de production est générée une seule fois, puis conservée.

### Tâches de fond

Ajoutez la tâche cron suivante sur un serveur Linux, en remplaçant le chemin. Elle lance le planificateur, qui exécute `ExpireOrders` toutes les 15 minutes :

```
* * * * * cd /chemin/vers/web && php artisan schedule:run >> /dev/null 2>&1
```

Une commande peut donc expirer jusqu'à environ 15 minutes après son échéance.

La file de tâches (notifications, signal du catalogue) doit aussi être traitée :

- sur un VPS, garder `php artisan queue:work` actif avec un superviseur de processus ;
- sinon, planifier chaque minute `queue:work --stop-when-empty` sans chevauchement ; les envois peuvent alors être légèrement différés.
