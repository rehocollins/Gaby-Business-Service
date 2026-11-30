# Installation et déploiement

[← Retour au README](../README.md)

> Ces étapes supposent que le code et les fichiers de configuration ont été créés. Elles n'ont pas encore été testées.

## Prérequis

- PHP 8.3 ou plus récent, avec les extensions demandées par Laravel, dont `pdo_mysql`
- [Composer](https://getcomposer.org/)
- Serveur **MySQL ou MariaDB**, dans une version prise en charge par Laravel
- Node.js (version LTS) et npm, pour construire les fichiers CSS et JavaScript
- Firebase CLI : `npm install -g firebase-tools`
- Java (JDK), nécessaire aux émulateurs Firestore et Storage
- Deux projets Firebase : **développement** et **production**

Choisir **un seul moteur**, MySQL ou MariaDB, avec la même version majeure en développement, en test et en production.

## Étape 0 : essai technique

**À faire avant de développer.** La liaison Laravel–Firebase passe par [`kreait/laravel-firebase`](https://packagist.org/packages/kreait/laravel-firebase), une bibliothèque communautaire : vérifier la version compatible au moment de l'installation.

- [ ] Créer un projet Laravel d'essai, relié à MySQL ou MariaDB
- [ ] Deux demandes simultanées sur le dernier article : une seule réussit
- [ ] Installer la bibliothèque et vérifier un jeton Firebase Authentication
- [ ] Envoyer une photo dans Storage et une notification d'essai
- [ ] Écrire le document `public/catalog` dans Firestore **par l'API REST** ([documentation](https://firebase.google.com/docs/firestore/use-rest-api)), sans l'extension `grpc`
- [ ] Vérifier que l'hébergeur envisagé répond aux besoins ci-dessous

Le client Firestore principal pour PHP [exige l'extension gRPC](https://docs.cloud.google.com/php/docs/reference/cloud-firestore/latest/FirestoreClient). Comme Laravel n'écrit qu'un seul document, l'API REST devrait permettre de s'en passer : **l'essai doit le confirmer**, ainsi que l'installation des bibliothèques sans cette extension.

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

Le serveur a besoin d'un compte de service du projet. En local avec les émulateurs, vérifiez ce que la bibliothèque exige ; en production, rangez la clé **hors du dépôt et hors de `public`** (voir [Sécurité](securite.md#accès-et-secrets)).

## Variables

Copiez `web/.env.example` vers `web/.env`. Principales valeurs (les noms propres à la bibliothèque sont à confirmer avec la version installée) :

```
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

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
WHATSAPP_NUMBER=[VOTRE NUMÉRO]

VITE_FIREBASE_API_KEY=
VITE_FIREBASE_AUTH_DOMAIN=
VITE_FIREBASE_PROJECT_ID=
VITE_FIREBASE_STORAGE_BUCKET=
VITE_FIREBASE_MESSAGING_SENDER_ID=
VITE_FIREBASE_APP_ID=
VITE_FIREBASE_VAPID_KEY=
```

- Avec MariaDB, utilisez `DB_CONNECTION=mariadb`.
- La table `settings` est la **référence** pour le numéro WhatsApp. `WHATSAPP_NUMBER` sert seulement de secours. Format international, sans `+` ni espaces.

## E-mails au personnel

Les alertes de secours demandent un **service d'envoi d'e-mails** (SMTP ou API). Renseignez les variables `MAIL_*` de Laravel dans `web/.env`, sans les ajouter au dépôt, et configurez les enregistrements du domaine demandés par le service. En local, utilisez `MAIL_MAILER=log`. La V1 n'envoie pas d'e-mails aux clients.

L'import Excel demande une bibliothèque de lecture à choisir, avec les extensions PHP qu'elle exige.

## Envoi des vidéos

Pour accepter les vidéos produit (jusqu'à 30 Mo, proposition), réglez les limites d'envoi de PHP (`upload_max_filesize`, `post_max_size`), celles du serveur web et, le cas échéant, de Livewire. Vérifiez que l'hébergeur les autorise. La lecture des vidéos consomme du trafic Firebase Storage : suivez ce coût.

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
php artisan serve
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

La boutique est accessible sur **http://127.0.0.1:8000**. Vite (port 5173) sert uniquement les fichiers CSS et JavaScript.

Reliez Laravel (y compris l'appel REST vers Firestore) et le JavaScript aux émulateurs. **Vérifiez qu'aucun essai n'écrit dans le projet de production.**

## Déploiement

### Choisir l'hébergement

Firebase Hosting seul **n'exécute pas PHP**. L'hébergeur doit offrir :

- PHP 8.3 ou plus récent, avec les extensions nécessaires ;
- MySQL ou MariaDB, avec des sauvegardes possibles ;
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
