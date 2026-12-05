# Mise en ligne sous cPanel (LWS, depuis le 5 décembre 2026)

[← Mettre la boutique en ligne](mise-en-ligne.md) · [Ancien guide LWS](lws.md)

Le 5 décembre 2026, l'hébergement LWS est passé sous **cPanel**, sur un nouveau compte et un nouveau serveur, **vide**. Le sous-domaine `gabyshop.believerslegacy.online` pointait déjà vers ce compte : la boutique a été reconstruite à partir du PC. Ce guide remplace [lws.md](lws.md) pour l'installation ; la partie « Sauvegardes » de lws.md reste valable pour le déchiffrement.

Aucun nom de compte, mot de passe, adresse e-mail ni réglage Firebase n'est écrit ici : ils restent dans votre gestionnaire de mots de passe et sur le serveur. Sur les captures, cachez le nom du compte affiché par le terminal (`…@web…`) et dans les chemins `/home/…`.

## 0. Ce qui est installé

```
~/gabyshop/                  le code Laravel (hors du web), avec .env (600)
~/gaby-secrets/              firebase.json et sauvegarde.mdp (dossier 700, fichiers 600)
~/public_html/gabyshop/      vrai dossier, avec un .htaccess qui refuse tout autre nom que la boutique
~/public_html/gabyshop/public -> ~/gabyshop/public   (lien)
```

Racine du sous-domaine dans cPanel (Domaines) : `public_html/gabyshop/public`.

## 1. PHP (vous)

Dans « Sélectionner une version de PHP » : **8.5**, puis Appliquer. Le terminal suit ce réglage. Vérification :

```bash
echo "$(php -v | grep -m1 -o 'PHP [0-9.]*')"; for e in bcmath ctype curl dom fileinfo gd intl mbstring openssl pdo_mysql sodium tokenizer xml zip exif; do php -m | grep -qix "$e" && echo "OK $e" || echo "MANQUE $e"; done
```

Il faut au moins PHP 8.4.1 (bibliothèques Symfony). `sodium` est indispensable aux sauvegardes ; `pdo_mysql` correspond à la case `nd_pdo_mysql`.

## 2. Code (vous)

1. Paquet préparé sur le PC : le contenu de `web/` enregistré dans Git (sans `.env`, `tests`, `vendor`, `node_modules`), avec `public/build` refait par `npm run build`.
2. Le charger **dans le dossier de départ** (pas dans `public_html`), sans le décompresser. Le gestionnaire de fichiers ouvre parfois un autre dossier : vérifier où le fichier est arrivé (`find ~ -maxdepth 3 -name 'nom-du-paquet*.zip'`).
3. Dans le Terminal :

```bash
cd ~ && unzip -q gabyshop-cpanel.zip && rm gabyshop-cpanel.zip && cd gabyshop && composer install --no-dev --optimize-autoloader --no-interaction && find . -type d -exec chmod 755 {} + && find . -type f -exec chmod 644 {} + && cp .env.example .env && chmod 600 .env && php artisan key:generate --force
```

**Piège vu :** un paquet fabriqué sous Windows arrive avec des droits **777**. Le serveur refuse alors de servir le dossier (erreur 500). Les deux `find … chmod` ci-dessus corrigent cela ; à refaire après chaque décompression.

## 3. Base de données (vous)

« Bases de données MySQL » : créer la base, puis un utilisateur au mot de passe long, puis l'ajouter à la base avec **tous les privilèges**. cPanel ajoute un préfixe aux deux noms : c'est le nom complet qui va dans `.env`. Serveur : `localhost`. `DB_CONNECTION` vaut `mariadb` si `mysql --version` dit MariaDB, sinon `mysql`.

## 4. Fichier `.env` (vous)

Mêmes valeurs que dans [lws.md](lws.md) §4, avec ces différences :

| Réglage | Valeur sous cPanel |
|---|---|
| `DB_HOST` | `localhost` |
| `DB_DATABASE`, `DB_USERNAME` | noms complets, avec le préfixe |
| `MAIL_HOST` | le « serveur sortant » de la boîte (Comptes de messagerie > Connect Devices), **pas** le port |
| `MAIL_PORT`, `MAIL_SCHEME` | `465`, `smtps` |
| `FIREBASE_CREDENTIALS` | `/home/<compte>/gaby-secrets/firebase.json` |
| `TRUSTED_PROXIES` | `10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,127.0.0.1` (le frontal de l'hébergeur est un relais) |
| `SHOP_ONLINE` | `false` pendant l'installation, `true` à l'ouverture |

Saisir les mots de passe avec `read -rs` (rien ne s'affiche), jamais dans une commande visible. Après toute modification : `php artisan optimize`.

## 5. Racine du sous-domaine (vous)

**cPanel oblige la racine à rester dans `public_html`** : en écrivant `gabyshop/public`, il enregistre `public_html/gabyshop/public`. On fabrique donc ce chemin :

```bash
cd ~ && rm -rf public_html/gabyshop && mkdir public_html/gabyshop && ln -s ~/gabyshop/public public_html/gabyshop/public
cat > ~/public_html/gabyshop/.htaccess <<'FIN'
# La boutique ne s'ouvre que par gabyshop.believerslegacy.online.
<If "%{HTTP_HOST} != 'gabyshop.believerslegacy.online'">
    Require all denied
</If>
FIN
```

(Le `rm` ne vise que le dossier vide créé par cPanel : vérifier d'abord qu'il ne contient que `cgi-bin`, `.htaccess`, `php.ini`, `.user.ini`.) Puis dans Domaines, racine du sous-domaine : `gabyshop/public`, et vérifier qu'elle s'affiche `public_html/gabyshop/public` :

```bash
uapi DomainInfo single_domain_data domain=gabyshop.believerslegacy.online | grep documentroot | sed "s#$HOME#~#"
```

Le `public/.htaccess` du dépôt convient tel quel : **ne pas** y ajouter la ligne `RewriteBase /public/` de l'ancien LWS.

## 6. Données, propriétaire, photos (vous)

```bash
cd ~/gabyshop && php artisan migrate --force
read -p "User UID Firebase du propriétaire : " U && php artisan staff:role "$U" owner --name="Gaby"
ln -sfn ../storage/app/public public/storage && php artisan optimize
```

Le **User UID** se lit dans la console Firebase, Authentication > Users. Le catalogue se remet ensuite soit depuis une sauvegarde `.gaby` (lws.md §11, « Restaurer »), soit par l'import CSV de l'espace équipe. Le lien des photos est **relatif** (voir lws.md §6).

## 7. Clé du serveur Firebase (vous)

La clé du compte de service `gaby-serveur` ne se recopie pas d'un serveur à l'autre si l'ancien est perdu : en créer une nouvelle (lws.md §8 : rouvrir quelques minutes la règle d'organisation, créer la clé JSON, **supprimer l'ancienne**, remettre la règle sur « On »).

Pour la poser : la charger dans `gaby-secrets` avec le gestionnaire de fichiers, ou, si le chargement échoue, l'ouvrir au Bloc-notes sur le PC et la coller dans `cat > ~/gaby-secrets/firebase.json` (Entrée, puis Ctrl+D), sans capture d'écran pendant ce temps. Ensuite :

```bash
clear; chmod 600 ~/gaby-secrets/firebase.json && php -r '$j = json_decode(file_get_contents(getenv("HOME")."/gaby-secrets/firebase.json")); echo "Type : ", $j->type ?? "INVALIDE", PHP_EOL;'
cd ~/gabyshop && php artisan tinker --execute='try { (new Kreait\Firebase\Factory)->withServiceAccount(config("services.firebase.credentials"))->withProjectId(config("services.firebase.project_id"))->createAuth()->getUser("verification-gaby"); } catch (Kreait\Firebase\Exception\Auth\UserNotFound $e) { echo "Firebase : OK\n"; } catch (Throwable $e) { echo "Firebase : ERREUR ", get_class($e), "\n"; }'
```

Attendu : `Type : service_account`, puis `Firebase : OK`. Supprimer ensuite la clé du PC et vider la corbeille.

**Clé API web.** Les réglages `VITE_FIREBASE_*` du `.env` sont publics, mais la clé API web peut devenir invalide (supprimée ou recréée dans Google Cloud). Symptôme : « La connexion a échoué. Réessayez. » pour Google **et** pour l'espace équipe, sans aucune erreur dans `storage/logs`. Remède : recopier la « Clé API Web » de la console Firebase (Paramètres du projet > Général) dans `VITE_FIREBASE_API_KEY` du serveur et de `web/.env.production` du PC, puis `php artisan optimize`. La page de connexion lit cette valeur sur le serveur : pas besoin de refaire le build.

## 8. HTTPS (vous)

« SSL/TLS Status » > « Run AutoSSL ». Le certificat arrive en quelques minutes, une fois le sous-domaine pointé sur le serveur.

## 9. Tâches planifiées et sauvegardes (vous)

Le mot de passe des sauvegardes (gestionnaire de mots de passe d'abord), puis les trois tâches, posées par le terminal :

```bash
read -rs -p "Mot de passe des sauvegardes : " P; echo; printf '%s' "$P" > ~/gaby-secrets/sauvegarde.mdp; unset P; chmod 600 ~/gaby-secrets/sauvegarde.mdp
PHPBIN=$(command -v php) && (crontab -l 2>/dev/null | grep -v gabyshop; echo "* * * * * cd $HOME/gabyshop && $PHPBIN artisan schedule:run >/dev/null 2>&1"; echo "* * * * * cd $HOME/gabyshop && $PHPBIN artisan queue:work --stop-when-empty >/dev/null 2>&1"; echo "0 3 * * * cd $HOME/gabyshop && $PHPBIN scripts/sauvegarde.php --mdp=$HOME/gaby-secrets/sauvegarde.mdp >> $HOME/gabyshop/storage/logs/cron.log 2>&1") | crontab - && crontab -l | grep -c gabyshop
php ~/gabyshop/scripts/sauvegarde.php --mdp=$HOME/gaby-secrets/sauvegarde.mdp
```

Attendu : `3`, puis `Sauvegarde : gaby-….gaby`. Le lendemain : `tail -2 ~/gabyshop/storage/logs/cron.log`. Chaque semaine, télécharger le dernier `.gaby` de `~/gabyshop/storage/app/sauvegardes` hors du serveur.

## 10. Vérifications avant d'ouvrir

1. `php artisan shop:pret` : tout en `[OK]`.
2. Depuis Internet : `/up` répond 200, `/.env` répond 403, et `https://believerslegacy.online/gabyshop/public/up` répond 403.
3. `SHOP_ONLINE=true`, `php artisan optimize`.
4. Sur un téléphone : produits et photos, connexion Google, espace équipe, « M'envoyer un e-mail d'essai » dans Réglages.

## 11. Mettre à jour le code plus tard

Le paquet ne contient ni `.env` ni `vendor` : on peut le décompresser par-dessus.

```bash
cd ~ && unzip -oq gabyshop-cpanel.zip && rm gabyshop-cpanel.zip && cd gabyshop && composer install --no-dev --optimize-autoloader --no-interaction && find . -type d -not -path './vendor/*' -exec chmod 755 {} + && find . -type f -not -path './vendor/*' -not -name .env -exec chmod 644 {} + && php artisan migrate --force && php artisan optimize
```

## Ce qui a été perdu le 5 décembre 2026

L'ancien serveur n'était plus accessible : les comptes clients créés en ligne et les commandes d'essai du 4 décembre n'ont pas été repris. Le catalogue (13 produits, Secrets à 1 500 FCFA), les réglages, les zones, les points de retrait et les pages ont été remis depuis le PC. Les clients retrouvent leur compte en se reconnectant avec Google ; les rôles de l'équipe se redonnent avec `staff:role`.
