# Installer la boutique chez LWS

[← Mettre la boutique en ligne](mise-en-ligne.md) · [Installation](installation.md#déploiement)

Adresse prévue : **`https://gabyshop.believerslegacy.online`**. Ce pas à pas suit [l'aide LWS « Installer Laravel »](https://help.lws.net/a/1682) (LWS Panel, terminal SSH, e-mails) et les besoins de l'application. L'aide LWS ne dit **rien** de la version de PHP, du type de base de données ni des tâches cron : ce sont les points de l'étape 0.

**« Vous »** : la personne qui gère le compte LWS. **« Technique »** : les commandes (terminal SSH de LWS, ou la personne qui installe).

> **Secrets.** Les identifiants de la base, le mot de passe de la boîte e-mail et la clé Firebase s'écrivent **uniquement** dans le fichier `.env` du serveur, ou dans un fichier rangé hors du site. Jamais dans une conversation, un e-mail, GitHub ni une capture d'écran.

## 0. Vérifier l'offre (vous, 10 minutes)

Dans l'espace client LWS, notez la réponse à chaque ligne. **Si une ligne est « non », ne continuez pas** : écrivez-moi la réponse.

- [ ] **PHP 8.4.1 ou plus récent est choisissable** pour ce site. Pourquoi : les composants Symfony 8 de l'application l'exigent. Sous 8.4.1, `composer install` refuse. *(Version à noter : ____)*
- [ ] **Extensions PHP** présentes : `pdo_mysql`, `sodium`, `openssl`, `mbstring`, `dom`, `xml`, `iconv`, `fileinfo`, `curl`, `gd` **avec WebP**, `exif`. Une page `phpinfo()` temporaire les montre ; supprimez-la aussitôt après.
- [ ] **Base de données :** MySQL ou MariaDB, et sa version. L'application a été testée **seulement sur MySQL 8.4**. Avec MariaDB, il faut un essai avant de continuer. *(Réponse : ____)*
- [ ] **Tâches planifiées (cron)** disponibles, et leur fréquence minimale. L'idéal est chaque minute ; chaque 5 minutes suffit.
- [ ] **Mémoire PHP d'au moins 384 Mo** (le relevé des commandes en PDF), et envoi de fichiers jusqu'à 32 Mo (vidéos).
- [ ] **Terminal SSH** : dans le service, rubrique « Logiciels », « Terminal SSH ». Tapez `composer --version`.
- [ ] **Sauvegardes** : ce que LWS garde, combien de jours, et comment restaurer.
- [ ] **Domaine :** `believerslegacy.online` est-il géré chez LWS ? Sinon, au lieu d'un sous-domaine créé chez LWS, il faut un enregistrement DNS chez celui qui gère le domaine (étape 1).

## 1. Domaine, sous-domaine et HTTPS (vous)

1. Créez le sous-domaine `gabyshop`. Dans le champ **chemin de redirection**, indiquez le dossier `gabyshop/public` (voir l'étape 2 : le site sera dans `gabyshop/`). **Le sous-domaine doit pointer sur `public`, jamais sur le dossier au-dessus** : sinon `.env` et le code seraient lisibles depuis Internet.
2. Si le domaine est géré ailleurs, ajoutez l'enregistrement DNS demandé par LWS pour ce sous-domaine, puis attendez la propagation (de quelques minutes à quelques heures).
3. Activez le **certificat SSL** (HTTPS) du sous-domaine dans le panneau, et attendez qu'il soit actif.

*Si LWS ne permet pas de choisir le dossier :* méthode de l'aide LWS, un fichier `.htaccess` à la racine du sous-domaine. Ajoutez les lignes ci-dessous (non essayées chez LWS), et vérifiez après coup que `https://gabyshop.believerslegacy.online/.env` répond « introuvable » :

```apache
RewriteEngine On
RewriteCond %{REQUEST_URI} !^/public/
RewriteRule ^(.*)$ public/$1 [L]
```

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

3. Préparer le dossier à envoyer : le contenu de `web/` **sans** `.env`, `node_modules`, `.git`, `storage/logs`, ni `tests`, **avec** `public/build`. Pour `vendor`, deux choix : `composer install --no-dev --optimize-autoloader` sur le serveur (étape 5, si Composer y fonctionne et que la mémoire suffit), ou envoyer le `vendor` fabriqué sur le PC avec la même version de PHP.
4. Envoyez le tout dans le dossier `gabyshop/` de l'hébergement (gestionnaire de fichiers LWS, FTP ou SFTP). Un fichier `.zip` envoyé puis décompressé sur place est plus sûr qu'un envoi fichier par fichier.

## 3. Base de données (vous)

1. Créez une base **neuve** et un utilisateur **limité à cette base**, avec un mot de passe long et unique.
2. Notez le nom de la base, l'utilisateur et le serveur **dans votre gestionnaire de mots de passe**. Ne les envoyez à personne.
3. Ne chargez **aucune donnée d'essai** : le vrai catalogue se saisit ensuite dans l'espace équipe.

## 4. Fichier `.env` du serveur (vous ou technique)

Créez `gabyshop/.env` sur le serveur (clone de `.env.example`) avec ces valeurs. Les valeurs entre `<…>` viennent de vos comptes.

```env
APP_NAME="Gaby Business & Services"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://gabyshop.believerslegacy.online
SESSION_SECURE_COOKIE=true
SHOP_ONLINE=false

DB_CONNECTION=mysql
DB_HOST=<serveur de base donné par LWS>
DB_PORT=3306
DB_DATABASE=<nom de la base>
DB_USERNAME=<utilisateur de la base>
DB_PASSWORD=<mot de passe de la base>

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database

MAIL_MAILER=smtp
MAIL_HOST=<serveur de la boîte, donné par LWS>
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=<adresse de la boîte réservée à la boutique>
MAIL_PASSWORD=<mot de passe de cette boîte>
MAIL_FROM_ADDRESS=<la même adresse>
MAIL_FROM_NAME="${APP_NAME}"

FIREBASE_PROJECT_ID=<projet de production>
FIREBASE_CREDENTIALS=<voir étape 7>
```

- **`SHOP_ONLINE=false`** garde la boutique fermée au public jusqu'au dernier contrôle.
- **E-mails :** l'aide LWS écrit `MAIL_ENCRYPTION=ssl` ; ce projet lit **`MAIL_SCHEME`**, d'où `smtps` pour le port 465. La boîte doit exister dans le panneau LWS **avant** l'essai. Utilisez une boîte réservée à la boutique.
- Ne mettez **aucune** variable d'émulateur (`FIREBASE_AUTH_EMULATOR_HOST`) : l'application refuse de démarrer en production avec elle.
- Les droits du fichier `.env` doivent empêcher sa lecture par les autres comptes si le panneau le permet (`600`).

## 5. Commandes sur le serveur (technique)

Dans le terminal SSH, depuis `gabyshop/` :

```bash
php -v
```

La version affichée doit être au moins 8.4.1. Sinon, le terminal utilise une autre version que le site : réglez-la dans le panneau, ou appelez le bon programme PHP.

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

```bash
php artisan storage:link
```

```bash
php artisan optimize
```

```bash
php artisan shop:pret
```

Cette dernière commande liste ce qu'il reste à faire avant l'ouverture. Elle ne modifie rien.

## 6. Tâches planifiées (vous, dans le panneau LWS)

Ajoutez **une** tâche cron, chaque minute (ou chaque 5 minutes si c'est le minimum), en remplaçant le chemin par celui de votre site :

```
cd /chemin/vers/gabyshop && php artisan schedule:run >> /dev/null 2>&1
```

Elle lance l'annulation après 48 heures, le rappel par e-mail, la sortie des lots à leur date et la reprise des suppressions de comptes. Puis une seconde, chaque minute, pour la file de tâches :

```
cd /chemin/vers/gabyshop && php artisan queue:work --stop-when-empty >> /dev/null 2>&1
```

Si le chemin `php` du cron n'est pas la bonne version, utilisez le chemin complet du PHP 8.4 que LWS indique. Vérifiez dans l'espace équipe qu'une commande d'essai expire bien après avoir avancé son échéance.

## 7. Firebase en production (vous, point bloquant à décider)

1. Dans la console Firebase, **Authentication > Paramètres > Domaines autorisés** : ajoutez `gabyshop.believerslegacy.online`.
2. **Le serveur doit prouver son identité à Firebase.** Chez LWS, il n'y a pas d'identité Google automatique comme sur votre PC. Les choix possibles :
   - **A. Une clé de compte de service**, rangée dans un fichier **hors du dossier `public`** (par exemple `gabyshop-secrets/firebase.json`, droits `600`), dont le chemin va dans `FIREBASE_CREDENTIALS`. C'est le plus simple, **mais** votre organisation Google interdit aujourd'hui de créer des clés : lever cette protection est **votre décision**, et je ne la lève pas pour vous. Une clé donne un accès durable : si elle fuit, on la supprime et on en crée une autre.
   - **B. Un projet Firebase de production dans un compte Google sans cette interdiction**, puis le choix A pour ce projet seulement. La production reste séparée des essais.
   - **C. Changer l'application** pour que la connexion n'ait pas besoin de clé. Mais la suppression de compte par le client et la création des personnes invitées utilisent l'accès administrateur de Firebase : ces fonctions ne marcheraient plus sans clé. Un vrai chantier, à décider avant.
3. Ne m'envoyez jamais le fichier de la clé : il se pose sur le serveur, par vous.

Sans cette étape, ni l'équipe ni les clients ne peuvent se connecter.

## 8. Avant d'ouvrir

- [ ] Créer le premier propriétaire (voir [web/README](../web/README.md#connexion)) : `php artisan staff:role IDENTIFIANT owner --name="Nom"`.
- [ ] Dans **Réglages** : bouton « M'envoyer un e-mail d'essai », numéro WhatsApp, adresse des commandes.
- [ ] Saisir le vrai catalogue, les zones, les points de retrait, et retirer les exemples.
- [ ] Sauvegardes quotidiennes de la base **et** des photos (`storage/app/public/photos`), gardées hors du serveur, avec **un essai de restauration**.
- [ ] Essai complet sur de vrais téléphones, puis `SHOP_ONLINE=true` et `php artisan optimize`.
- [ ] En cas de problème : `SHOP_ONLINE=false` puis `php artisan optimize` referme la boutique.

## Ce qui n'est pas vérifié

- Que l'offre LWS propose **PHP 8.4.1+**, les extensions listées, des tâches cron assez fréquentes et la mémoire voulue (étape 0).
- Que l'application fonctionne sur **MariaDB**, si c'est ce que LWS fournit.
- Les lignes `.htaccess` de l'étape 1 et le champ « chemin de redirection » : décrits d'après l'aide LWS et des échanges de la communauté, **pas essayés**.
- Que Composer du terminal LWS ait assez de mémoire pour `composer install` (sinon, envoyer `vendor` fabriqué sur le PC).
