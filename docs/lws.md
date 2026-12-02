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

Le panneau LWS propose aussi PHP 8.4 (installable) ; ne descendez pas sous la 8.4.

**Reste à vérifier** (une ligne à cocher chacune) :

- [ ] **Base de données** : MySQL ou MariaDB, et sa version (visible dans PhpMyAdmin). L'application n'a été testée que sur **MySQL 8.4**. Si c'est MariaDB (10.11 ou plus, idéalement 11.4), mettre `DB_CONNECTION=mariadb` dans `.env` et faire l'essai de l'étape 9.
- [ ] **Composer** dans le terminal : `composer --version`. Sinon, envoyer `vendor` fabriqué sur le PC (étape 2).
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

1. Dans `web/.env` **de votre PC**, ou dans la session du terminal, renseignez les `VITE_FIREBASE_*` **du projet Firebase de production**. Ces valeurs sont lues **au moment de la fabrication** : un site fabriqué avec celles d'essai se connecterait au mauvais projet. Ce ne sont pas des secrets, mais elles doivent être les bonnes.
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

DB_CONNECTION=mysql   # mettre « mariadb » si LWS ne fournit que MariaDB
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

- **`SHOP_ONLINE=false`** garde la boutique fermée au public jusqu'au dernier contrôle.
- **E-mails :** créez d'abord la boîte (Emails), puis sur sa ligne **Action > Paramètres de configuration**. Le panneau donne le serveur sortant sous **deux noms** : `mail.votredomaine` et `mailNN.lwspanel.com`. Essayez d'abord le second : c'est le nom du serveur lui-même, donc celui dont le certificat de sécurité a le plus de chances de correspondre (non vérifié). Si l'envoi d'essai échoue sur le certificat, essayez le premier. Le port 465 (SSL) est celui du guide ; l'identifiant est l'adresse complète. L'aide LWS écrit `MAIL_ENCRYPTION=ssl` ; ce projet lit **`MAIL_SCHEME`**, d'où `smtps`.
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

**Lien des photos.** `php artisan storage:link` créerait le lien au mauvais endroit (la partie publique n'est pas dans `gaby-app`). Créez-le à la main, avec les **chemins complets** (la commande `pwd` donne le début) :

```bash
ln -s /chemin/complet/home/gaby-app/storage/app/public /chemin/complet/htdocs/gabyshop.believerslegacy.online/storage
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

Ajoutez **une** tâche, chaque minute (ou chaque 5 minutes si c'est le minimum), en remplaçant le chemin :

```
cd /chemin/complet/home/gaby-app && php artisan schedule:run >> /dev/null 2>&1
```

Elle lance l'annulation après 48 heures, le rappel par e-mail, la sortie des lots à leur date et la reprise des suppressions de comptes. Puis une seconde, chaque minute, pour la file de tâches :

```
cd /chemin/complet/home/gaby-app && php artisan queue:work --stop-when-empty >> /dev/null 2>&1
```

Si `php` n'est pas la bonne version dans le cron, utilisez le chemin complet du PHP 8.5 que LWS indique. Vérifiez dans l'espace équipe qu'une commande d'essai expire bien après avoir avancé son échéance.

## 8. Firebase en production (vous, point bloquant à décider)

1. Dans la console Firebase, **Authentication > Paramètres > Domaines autorisés** : ajoutez `gabyshop.believerslegacy.online`.
2. **Le serveur doit prouver son identité à Firebase.** Chez LWS, il n'y a pas d'identité Google automatique comme sur votre PC. Les choix possibles :
   - **A. Une clé de compte de service**, rangée dans un fichier **hors de `htdocs`** (par exemple `home/gaby-secrets/firebase.json`, droits `600`), dont le chemin complet va dans `FIREBASE_CREDENTIALS`. C'est le plus simple, **mais** votre organisation Google interdit aujourd'hui de créer des clés : lever cette protection est **votre décision**, et je ne la lève pas pour vous. Une clé donne un accès durable : si elle fuit, on la supprime et on en crée une autre.
   - **B. Un projet Firebase de production dans un compte Google sans cette interdiction**, puis le choix A pour ce projet seulement. La production reste séparée des essais.
   - **C. Changer l'application** pour que la connexion n'ait pas besoin de clé. Mais la suppression de compte par le client et la création des personnes invitées utilisent l'accès administrateur de Firebase : ces fonctions ne marcheraient plus sans clé. Un vrai chantier, à décider avant.
3. Ne m'envoyez jamais le fichier de la clé : il se pose sur le serveur, par vous.

Sans cette étape, ni l'équipe ni les clients ne peuvent se connecter.

## 9. Avant d'ouvrir

- [ ] Vérifier que `https://gabyshop.believerslegacy.online/.env` et `…/composer.json` répondent « introuvable » : le code n'est pas dans `htdocs`, donc c'est attendu, mais cela se contrôle.
- [ ] Créer le premier propriétaire (voir [web/README](../web/README.md#connexion)) : `php artisan staff:role IDENTIFIANT owner --name="Nom"`.
- [ ] Dans **Réglages** : bouton « M'envoyer un e-mail d'essai », numéro WhatsApp, adresse des commandes.
- [ ] Saisir le vrai catalogue, les zones, les points de retrait, et retirer les exemples.
- [ ] Sauvegardes quotidiennes de la base **et** des photos (`home/gaby-app/storage/app/public/photos`), gardées hors du serveur, avec **un essai de restauration**.
- [ ] **Si la base est MariaDB :** avant tout client, passer une commande d'essai de bout en bout (confirmation, paiement, annulation, retour, lot, import CSV, relevé PDF) et lire le journal `storage/logs`. Une erreur de requête y apparaît.
- [ ] Essai complet sur de vrais téléphones, puis `SHOP_ONLINE=true` et `php artisan optimize`.
- [ ] En cas de problème : `SHOP_ONLINE=false` puis `php artisan optimize` referme la boutique.

## Ce qui n'est pas vérifié

- **Le fichier d'entrée de l'étape 5** (chemin relatif vers `home`, `usePublicPath`) : écrit d'après le fonctionnement de Laravel, **pas encore essayé chez LWS**. Si LWS restreint PHP à un dossier précis (`open_basedir`), le chemin pourrait être refusé.
- **Le lien des photos** (étape 6) : dépend de l'autorisation des liens symboliques.
- Que l'application fonctionne sur **MariaDB**, si c'est ce que LWS fournit : la lecture du code n'y trouve rien d'incompatible (colonne calculée, JSON, mises à jour groupées), mais aucun test n'a tourné dessus. Sur la **PHP 8.5** du site, c'est la version des tests.
- Que Composer du terminal LWS ait assez de mémoire pour `composer install` (sinon, envoyer `vendor` fabriqué sur le PC).
- L'effet du `.htaccess` de `htdocs` sur la boutique.
