# Installer la boutique chez LWS

[← Mettre la boutique en ligne](mise-en-ligne.md) · [Installation](installation.md#déploiement)

Adresse prévue : **`https://gabyshop.believerslegacy.online`**. Offre : **LWS Panel, formule Starter**, avec terminal SSH, tâches cron, MySQL, boîtes e-mail. Sources : [aide LWS « Installer Laravel »](https://help.lws.net/a/1682) et [aide LWS sur les paramètres d'une boîte e-mail](https://aide.lws.fr/a/1283).

**« Vous »** : la personne qui gère le compte LWS. **« Technique »** : les commandes (terminal SSH de LWS, ou la personne qui installe).

> **Secrets.** Les identifiants de la base, le mot de passe de la boîte e-mail et la clé Firebase s'écrivent **uniquement** dans le fichier `.env` du serveur, ou dans un fichier rangé hors du site. Jamais dans une conversation, un e-mail, GitHub ni une capture d'écran.

> **Ce compte héberge déjà d'autres sites** (le site principal et d'autres sous-domaines). Ne modifiez, ne déplacez et ne supprimez rien dans `htdocs` en dehors du dossier de la boutique, et **ne cliquez pas sur « Enregistrer » dans la page de choix de la version de PHP** : ce réglage peut s'appliquer aux autres sites.

## 0. Ce qui est vérifié

Un fichier d'essai posé dans le dossier du sous-domaine (puis supprimé) a montré, pour le site de la boutique lui-même :

- **PHP 8.5.13**, la version des tests du projet ; le sous-domaine fonctionne en HTTPS.
- Extensions présentes : `pdo_mysql`, `sodium`, `openssl`, `mbstring`, `dom`, `xml`, `iconv`, `fileinfo`, `curl`, `gd` (avec **WebP**), `exif`, `zip`.
- `memory_limit` 1024 Mo (il en faut 384), envoi de fichiers jusqu'à 928 Mo (il en faut 32).

Dans le terminal SSH : **Composer 2.8.10** est installé et le PHP du terminal est la **8.5.12** (celui du site : 8.5.13). Reste à voir si `composer install` y tient en mémoire ; sinon, envoyer `vendor` fabriqué sur le PC (étape 2).

La base de données est **MariaDB 11.8.9** (relevée par `SELECT VERSION()` dans PhpMyAdmin). L'application n'a été testée que sur **MySQL 8.4** : mettre `DB_CONNECTION=mariadb` dans `.env` et faire l'essai de l'étape 9. **Créez une base neuve pour la boutique** et **une autre, à part, pour les tests**. La base « Principale » du compte est vide (0 Mo constatés) mais on ne s'en sert pas : elle ne peut pas porter un nom finissant par `_test`, que les tests exigent, et la garder libre évite de mélanger les usages si un autre site s'en sert un jour.

Le panneau LWS propose aussi PHP 8.4 (installable) ; ne descendez pas sous la 8.4.

**Reste à vérifier** (une ligne à cocher chacune) :

- [ ] **Tâches cron** : fréquence minimale (étape 7).
- [ ] **Le `.htaccess` de `htdocs`** s'applique aussi aux sous-dossiers : lire son contenu avant d'ouvrir, pour s'assurer qu'il n'impose pas une autre version de PHP ni une redirection.
- [ ] **Sauvegardes** : ce que LWS garde, combien de jours, et comment restaurer.

## 1. Où mettre quoi

Dans le gestionnaire de fichiers, la racine du compte contient `home`, `htdocs` et `tmp`. **Tout ce qui est dans `htdocs` est visible d'Internet**, `home` ne l'est pas. La boutique est donc coupée en deux :

```
home/gaby-app/                            ← le code, vendor, .env, storage (JAMAIS visible d'Internet)
htdocs/gabyshop.believerslegacy.online/   ← seulement la partie publique (index.php, build, images…)
```

Le sous-domaine existe déjà (« Multi Domaines », domaine indépendant), avec le dossier `htdocs/gabyshop.believerslegacy.online`. Le domaine étant chez LWS, ses réglages DNS sont automatiques. Activez le certificat **SSL** du sous-domaine s'il ne l'est pas.

> Les dossiers de `htdocs` sont aussi lisibles par le site principal (`believerslegacy.online/gabyshop.believerslegacy.online/…`). Ce n'est pas grave tant que **seule la partie publique** y est : jamais le code ni `.env` dans `htdocs`.

## 2. Préparer les fichiers sur votre PC (technique)

Le serveur ne sait pas forcément lancer `npm`, et `public/build` n'est pas dans Git : on fabrique les fichiers sur le PC, puis on les envoie.

1. Dans `web/.env.production` **de votre PC** (fichier ignoré par Git, donc jamais envoyé sur GitHub), renseignez les `VITE_FIREBASE_*` **du projet Firebase de production**. Ces valeurs sont lues **au moment de la fabrication** : un site fabriqué avec celles d'essai se connecterait au mauvais projet. Ce ne sont pas des secrets, mais elles doivent être les bonnes.
2. Fabriquer les fichiers du site :

```powershell
npm ci
```

```powershell
npm run build
```

3. Préparer **deux paquets** :
   - **la partie publique** : le contenu de `web/public`, **sans** `storage` (c'est un lien de développement) ;
   - **le code** : le contenu de `web/` **sans** `public`, `.env`, `node_modules`, `.git`, `storage/logs`, ni `tests`. Pour `vendor`, soit `composer install --no-dev --optimize-autoloader` sur le serveur (étape 6), soit le `vendor` fabriqué sur le PC avec la même version de PHP.
4. Envoyez avec le gestionnaire de fichiers LWS (ou FTP/SFTP) : la partie publique dans `htdocs/gabyshop.believerslegacy.online`, le code dans `home/gaby-app`. Un fichier `.zip` envoyé puis décompressé sur place est plus sûr qu'un envoi fichier par fichier.

## 3. Base de données (vous)

1. Dans « MySQL & PhpMyAdmin », créez une base **neuve** et un utilisateur **limité à cette base**, avec un mot de passe long et unique.
2. Notez le nom de la base, l'utilisateur, le serveur et le mot de passe **dans votre gestionnaire de mots de passe**. Ne les envoyez à personne.
3. Ne chargez **aucune donnée d'essai** : le vrai catalogue se saisit ensuite dans l'espace équipe.

## 4. Fichier `.env` du serveur (vous ou technique)

Créez `home/gaby-app/.env` (clone de `.env.example`) avec ces valeurs. Les valeurs entre `<…>` viennent de vos comptes.

```env
APP_NAME="Gaby Business & Services"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://gabyshop.believerslegacy.online
SESSION_SECURE_COOKIE=true
SHOP_ONLINE=false
LOG_LEVEL=warning

DB_CONNECTION=mariadb   # LWS fournit MariaDB 11.8 ; « mysql » seulement pour un vrai MySQL
DB_HOST=<serveur de base donné par LWS>
DB_PORT=3306
DB_DATABASE=<nom de la base>
DB_USERNAME=<utilisateur de la base>
DB_PASSWORD=<mot de passe de la base>

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=<serveur sortant, voir ci-dessous>
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=<adresse de la boîte réservée à la boutique>
MAIL_PASSWORD=<mot de passe de cette boîte>
MAIL_FROM_ADDRESS=<la même adresse>
MAIL_FROM_NAME="${APP_NAME}"

FIREBASE_PROJECT_ID=<projet de production>
FIREBASE_CREDENTIALS=<voir étape 8>
```

- **`SHOP_ONLINE=false`** garde la boutique fermée au public jusqu'au dernier contrôle. **`APP_ENV` doit rester `production`** : avec `local`, ce verrou ne protège plus rien et les cookies ne sont plus sécurisés (`shop:pret` le détecte, si on le lance).
- **`LOG_LEVEL=warning`** : avec le niveau par défaut (`debug`), une erreur de base de données écrit dans `storage/logs` les requêtes avec les coordonnées des clients.
- **E-mails :** créez d'abord la boîte (Emails), puis sur sa ligne **Action > Paramètres de configuration**. Le panneau donne le serveur sortant sous **deux noms** : `mail.votredomaine` et `mailNN.lwspanel.com`. Essayez d'abord le second : c'est le nom du serveur lui-même, donc celui dont le certificat de sécurité a le plus de chances de correspondre. **Vérifié depuis le PC de développement** : avec `mailNN.lwspanel.com`, le port 465 et `MAIL_SCHEME=smtps`, le bouton « M'envoyer un e-mail d'essai » de Réglages a bien envoyé le message, qui est **arrivé** dans la boîte de réception (reste à le refaire depuis le serveur LWS). Si l'envoi d'essai échoue sur le certificat, essayez le premier nom. Le port 465 (SSL) est celui du guide ; l'identifiant est l'adresse complète. L'aide LWS écrit `MAIL_ENCRYPTION=ssl` ; ce projet lit **`MAIL_SCHEME`**, d'où `smtps`.
- Ne mettez **aucune** variable d'émulateur (`FIREBASE_AUTH_EMULATOR_HOST`) : l'application refuse de démarrer en production avec elle.
- Si le panneau le permet, réglez les droits du fichier `.env` sur `600`.

## 5. Le fichier d'entrée (technique)

Le `index.php` de Laravel suppose que le code est juste au-dessus de `public`. Ici, il est ailleurs : remplacez le contenu de `htdocs/gabyshop.believerslegacy.online/index.php` par ceci :

```php
<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Le code est hors de htdocs : home/gaby-app, deux niveaux au-dessus de ce dossier puis home.
$app = __DIR__.'/../../home/gaby-app';

if (file_exists($maintenance = $app.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $app.'/vendor/autoload.php';

$laravel = require_once $app.'/bootstrap/app.php';
$laravel->usePublicPath(__DIR__); // la partie publique est ici, pas dans gaby-app/public
$laravel->handleRequest(Request::capture());
```

Le reste de la partie publique (`.htaccess`, `build`, `images`, `sw.js`, `manifest.webmanifest`…) reste tel quel.

## 6. Commandes sur le serveur (technique)

Dans le terminal SSH, depuis `home/gaby-app` :

```bash
php -v
```

La version doit être au moins 8.4.1 (le site web, lui, utilise la 8.5.13 ; vérifiez que le terminal ne prend pas une autre version).

```bash
composer install --no-dev --optimize-autoloader
```

(seulement si vous n'avez pas envoyé `vendor` depuis le PC.)

```bash
php artisan key:generate
```

À faire **une seule fois** : cette clé protège les sessions, elle ne change plus.

```bash
php artisan migrate --force
```

**Lien des photos.** `php artisan storage:link` créerait le lien au mauvais endroit (la partie publique n'est pas dans `gaby-app`). Créez-le à la main, avec les **chemins complets**. Chez LWS, le terminal voit le compte comme le dossier `/home` : `pwd` dans `htdocs` donne `/home/htdocs` (vérifié). Le dossier `home` du gestionnaire de fichiers est donc `/home/home` (déduit : confirmez avec `ls /home`).

```bash
ln -s /home/home/gaby-app/storage/app/public /home/htdocs/gabyshop.believerslegacy.online/storage
```

Si LWS refuse les liens symboliques, il faudra une autre méthode : dites-le avant d'ouvrir, car les photos des produits en dépendent.

```bash
php artisan optimize
```

```bash
php artisan shop:pret
```

Cette dernière commande liste ce qu'il reste à faire avant l'ouverture. Elle ne modifie rien.

## 7. Tâches planifiées (vous, dans « Tâches cron »)

Le formulaire LWS (Minute, Heure, Jour du mois, Mois, Jour de la semaine, puis Commande) donne comme exemple de commande `php /htdocs/monfichier.php` : **le cron voit la racine du compte comme `/`** (là où se trouvent `htdocs` et `home`), alors que le terminal la voit comme `/home`. Le code, rangé dans le dossier `home` du gestionnaire de fichiers, serait donc `/home/gaby-app` pour le cron (et `/home/home/gaby-app` pour le terminal). **À vérifier avant de s'y fier** : la commande n'a pas besoin de `cd`, car `artisan` retrouve son dossier tout seul.

Ajoutez **une** tâche, chaque minute (ou chaque 5 minutes si c'est le minimum : minute `*/5`, les autres champs `*`), avec cette commande :

```
php /home/gaby-app/artisan schedule:run
```

Elle lance l'annulation après 48 heures, le rappel par e-mail, la sortie des lots à leur date et la reprise des suppressions de comptes. Puis une seconde, chaque minute, pour la file de tâches :

```
php /home/gaby-app/artisan queue:work --stop-when-empty
```

Si `php` n'est pas la bonne version dans le cron, utilisez le chemin complet du PHP 8.5 que LWS indique (le terminal montre `/usr/base/opt/php8.5/bin/php`). Vérifiez dans l'espace équipe qu'une commande d'essai expire bien après avoir avancé son échéance.

## 8. Firebase en production (vous)

**Choix retenu : un projet Firebase de production neuf**, créé depuis un compte Google personnel, séparé du projet d'essai.

1. **Projet** : formule gratuite (Spark), sans carte bancaire. Dans **Authentication**, activer **Google** et **E-mail / mot de passe**. Dans **Paramètres > Domaines autorisés**, ajouter `gabyshop.believerslegacy.online`.
2. **Réglages publics du site** : dans Paramètres du projet, ajouter une application **Web** et noter les six valeurs (`apiKey`, `authDomain`, `projectId`, `storageBucket`, `messagingSenderId`, `appId`). Elles vont dans `web/.env.production` **du PC**, sous les noms `VITE_FIREBASE_*` (étape 2 de ce guide). Ce ne sont pas des secrets.
3. **Le serveur doit prouver son identité à Firebase.** À chaque connexion, `FirebaseIdentityVerifier` demande à Firebase si le jeton est **révoqué** et si le compte est **désactivé** (`verifyIdToken(…, true)` et `getUser`). C'est ce qui fait marcher « désactiver un compte » et la déconnexion forcée ; ces appels exigent l'accès administrateur. **Une clé de compte de service est donc indispensable** (se passer de clé retirerait ces protections). Chez LWS, il n'y a pas d'identité Google automatique comme sur le PC. La clé doit être **limitée** :
   - créer un **compte de service dédié** (par exemple `gaby-serveur`) avec **le seul rôle « Administrateur Firebase Authentication »**, et non le compte `firebase-adminsdk` par défaut, aux droits bien plus larges ;
   - créer une clé JSON pour ce compte, la ranger dans un fichier **hors de `htdocs`** (par exemple `home/gaby-secrets/firebase.json`, droits `600`), et mettre son chemin complet dans `FIREBASE_CREDENTIALS` ;
   - si la console refuse de créer la clé (interdiction de l'organisation), **ne pas lever la protection** sans décision écrite du propriétaire ; le projet neuf d'un compte personnel n'est normalement pas concerné (à vérifier : ligne « Organisation » de la console Google Cloud).
4. Une clé donne un accès durable : si elle fuit, on la supprime dans la console et on en crée une autre. **Ne jamais l'envoyer** à qui que ce soit, assistant compris : elle se pose sur le serveur, par vous.

Sans cette étape, ni l'équipe ni les clients ne peuvent se connecter.

## 9. Avant d'ouvrir

- [ ] Vérifier que `https://gabyshop.believerslegacy.online/.env` et `…/composer.json` répondent « introuvable » : le code n'est pas dans `htdocs`, donc c'est attendu, mais cela se contrôle.
- [ ] **Forcer HTTPS** : ouvrir `http://gabyshop.believerslegacy.online` (sans le `s`) ; la page doit passer toute seule en `https`. Sinon, activer l'option de redirection HTTPS du panneau LWS si elle existe, ou ajouter dans le `.htaccess` public, **après avoir testé qu'il n'y a pas de boucle** : `RewriteCond %{HTTPS} off` puis `RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]`. Sans cela, une personne sur un Wi-Fi public peut modifier la page de connexion de l'équipe. L'application envoie déjà les autres en-têtes de sécurité et l'en-tête HSTS (30 jours, en HTTPS et en production seulement).
- [ ] **Adresse IP vue par l'application** : les limites contre les abus (10 commandes par heure, essais de codes) comptent par adresse. Si LWS place un relais devant PHP, tous les visiteurs auraient la même adresse et les limites deviendraient celles de toute la boutique. Poser un fichier PHP temporaire dans le dossier public qui affiche `$_SERVER['REMOTE_ADDR']` et `$_SERVER['HTTP_X_FORWARDED_FOR'] ?? 'aucun'`, l'ouvrir depuis un téléphone en 4G **puis** depuis le PC, et le supprimer. Deux adresses différentes : rien à faire. Toujours la même, ou une adresse de LWS : il faut déclarer le relais comme fiable dans l'application (`trustProxies`) avant d'ouvrir. Sur un réseau mobile, plusieurs personnes peuvent légitimement partager une adresse.
- [ ] **Firebase, connexion de l'équipe** : dans la console, activer une politique de mot de passe forte et, si possible, la validation en deux étapes ; l'équipe se connecte par mot de passe seul.
- [ ] Créer le premier propriétaire (voir [web/README](../web/README.md#connexion)) : `php artisan staff:role IDENTIFIANT owner --name="Nom"`.
- [ ] Dans **Réglages** : bouton « M'envoyer un e-mail d'essai », numéro WhatsApp, adresse des commandes.
- [ ] Saisir le vrai catalogue, les zones, les points de retrait, et retirer les exemples.
- [ ] Sauvegardes quotidiennes de la base **et** des photos (`home/gaby-app/storage/app/public/photos`), gardées hors du serveur, avec **un essai de restauration**.
- [ ] **La base est MariaDB :** avant tout client, passer une commande d'essai de bout en bout (confirmation, paiement, annulation, retour, lot, import CSV, relevé PDF) et lire le journal `storage/logs`. Une erreur de requête y apparaît.
- [ ] Essai complet sur de vrais téléphones, puis `SHOP_ONLINE=true` et `php artisan optimize`.
- [ ] En cas de problème : `SHOP_ONLINE=false` puis `php artisan optimize` referme la boutique.

## 10. Essai de la suite de tests sur MariaDB, chez LWS (technique)

Les tests n'ont jamais tourné sur MariaDB (MariaDB 11.8.9 se fige au démarrage sur le PC de développement). On les lance donc **sur le serveur LWS lui-même**, dans une base **à part** qui finit par `_test`. Cette base sera **vidée au début de la suite de tests** : ne la donnez jamais pour la vraie boutique. Le projet refuse de tourner sur une base dont le nom ne finit pas par `_test`.

1. **Vous, dans le panneau** (« MySQL & PhpMyAdmin ») : créez une base dont le nom **finit par `_test`**, avec son propre utilisateur limité à elle seule.
2. **Terminal** (dossier du code, hors de `htdocs` ; le dépôt est public, aucun identifiant n'est demandé ; l'adresse HTTPS à mettre à la place de `<adresse HTTPS du dépôt GitHub>` se copie sur la page GitHub du dépôt, bouton vert « Code », onglet « HTTPS ») :

```bash
cd /home/home
git --version
git clone <adresse HTTPS du dépôt GitHub> depot
cd depot/web
COMPOSER_MEMORY_LIMIT=-1 composer install --no-interaction
```

Sans `git` ou sans accès sortant : envoyer à la place une archive faite sur le PC avec `git archive --format=zip -o depot.zip HEAD:web`.

3. **Fichier `.env.testing`** dans `depot/web` (créé avec le gestionnaire de fichiers, **jamais dans une conversation** : il contient le mot de passe de la base de test). Il se remplit ainsi ; la clé s'obtient avec `php artisan key:generate --show` :

```env
APP_ENV=testing
APP_KEY=<la clé affichée par la commande>
DB_HOST=<serveur de base donné par LWS>
DB_PORT=3306
DB_DATABASE=<la base de test, nom finissant par _test>
DB_USERNAME=<son utilisateur>
DB_PASSWORD=<son mot de passe>
```

4. **Un fichier de réglage pour MariaDB** : celui du projet impose MySQL et un nom de base fixe. Cette commande en fabrique une copie qui utilise MariaDB et le nom de `.env.testing` :

```bash
sed -e 's/name="DB_CONNECTION" value="mysql"/name="DB_CONNECTION" value="mariadb"/' -e '/name="DB_DATABASE"/d' phpunit.xml > phpunit.mariadb.xml
```

5. **Lancer d'abord un test, puis le reste** :

```bash
php artisan test --configuration=phpunit.mariadb.xml tests/Feature/OrderLifecycleTest.php
```

```bash
php artisan test --configuration=phpunit.mariadb.xml
```

La suite complète a pris environ 10 minutes sur le PC (409 tests, 7 ignorés). Chez LWS, les limites du compte peuvent l'interrompre : dans ce cas, la lancer fichier par fichier. **Certains tests lancent un sous-processus PHP** (`tests/Support/RunsWorkers.php`) : si LWS interdit cela, ils échoueront pour une raison sans rapport avec MariaDB.

6. **Lire le résultat** : chaque échec donne un message ; ce qui m'intéresse, ce sont les erreurs de requête SQL. Ne m'envoyez jamais le contenu de `.env.testing`.

## Ce qui n'est pas vérifié

- **Le fichier d'entrée de l'étape 5** (chemin relatif vers `home`, `usePublicPath`) : écrit d'après le fonctionnement de Laravel, **pas encore essayé chez LWS**. Si LWS restreint PHP à un dossier précis (`open_basedir`), le chemin pourrait être refusé.
- **Le lien des photos** (étape 6) : dépend de l'autorisation des liens symboliques.
- Que l'application fonctionne sur **MariaDB 11.8** (celle de LWS) : la lecture du code n'y trouve rien d'incompatible (colonne calculée, JSON, mises à jour groupées), mais aucun test n'a tourné dessus. Sur la **PHP 8.5** du site, c'est la version des tests.
- Que Composer du terminal LWS ait assez de mémoire pour `composer install` (sinon, envoyer `vendor` fabriqué sur le PC).
- L'effet du `.htaccess` de `htdocs` sur la boutique.
