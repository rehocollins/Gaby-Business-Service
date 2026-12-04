# Mettre la boutique en ligne

[← Retour au README](../README.md) · [Installation](installation.md#déploiement) · [Préparatifs du lancement](lancement.md)

La boutique est **fermée au public** : en production, ses pages sont introuvables tant que `SHOP_ONLINE` n'est pas à `true`. Suivez ces étapes dans l'ordre. **« Vous »** : l'entreprise (comptes, paiements, décisions). **« Technique »** : la personne qui installe.

## 1. Choisir (vous)

- [ ] **Hébergeur.** Il doit offrir les conditions de la page [Installation](installation.md#choisir-lhébergement) : PHP 8.4.1 ou plus récent, MySQL, HTTPS, racine du site sur `web/public`, tâche planifiée chaque minute, connexions sortantes. En plus : **disque conservé** lors des mises à jour (photos), envoi d'e-mails sortant autorisé, mémoire PHP de 384 Mo possible. Comparez les prix et les sauvegardes **au moment de choisir**.
- [ ] **Nom de domaine**, au nom de l'entreprise.
- [ ] Comptes d'hébergement et d'envoi d'e-mails au nom de l'entreprise, avec validation en deux étapes.

Ne communiquez ni mot de passe ni clé à qui n'en a pas besoin, et jamais dans une conversation avec un assistant.

## 2. Installer (technique)

Hébergeur choisi : **LWS**, sous-domaine `gabyshop.believerslegacy.online`. Le pas à pas est dans [Installer chez LWS](lws.md) ; la liste ci-dessous reste la référence de ce qu'il faut avoir fait.

- [ ] Suivre [Application Laravel](installation.md#application-laravel), avec `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true` et **`SHOP_ONLINE=false`**.
- [ ] Une base MySQL **neuve**, avec un compte limité à cette base. **Ne pas** charger les données d'essai : saisir le vrai catalogue, ou transférer celui préparé en vérifiant qu'il ne contient aucune commande d'essai.
- [ ] `php artisan storage:link` et le dossier des photos.
- [ ] **Connexion Firebase de production** : ajouter le domaine du site aux domaines autorisés. Le serveur a besoin d'une identité Firebase ; la méthode **reste à choisir avec l'hébergeur** ([compte de service](installation.md#compte-de-service)). Sans elle, ni l'équipe ni les clients ne peuvent se connecter.
- [ ] Premier propriétaire : `php artisan staff:role` (voir [web/README](../web/README.md#connexion)).
- [ ] **Ajout de personnes :** dans Firebase Authentication, vérifier que la création de compte par e-mail et mot de passe est permise, puis faire un essai complet d'invitation avec une adresse à vous.
- [ ] **Proxys de confiance** si le site est derrière un proxy ou un répartiteur : sinon tous les clients partagent le plafond de commandes sans compte.
- [ ] **Envoi des e-mails** ([guide](installation.md#e-mails-au-personnel)), puis l'essai depuis **Réglages**.

## 3. Automatiser (technique)

- [ ] **Tâches automatiques :** la tâche cron de la page [Tâches de fond](installation.md#tâches-de-fond) (`schedule:run`). Elle lance l'annulation après 48 h, le rappel par e-mail, la sortie des lots à leur date et la reprise des suppressions de comptes. Vérifier avec une commande d'essai dont on avance l'échéance.
- [ ] **Vidéos :** PHP et le serveur web doivent accepter 30 Mo (`upload_max_filesize = 32M`, `post_max_size = 90M`).
- [ ] **Sauvegardes** de la base **et** des photos, chaque jour, chiffrées, gardées hors du serveur. **Faire un essai de restauration** : une sauvegarde jamais restaurée n'est pas fiable.

## 4. Remplir (vous)

- [ ] Réglages : numéro WhatsApp (testé) et adresse des commandes.
- [ ] Livraison : vraies zones, tarifs, délais et points de retrait ; masquer les exemples.
- [ ] Catalogue : vrais produits, prix et **stock réellement réservé** ; retirer les produits d'exemple.
- [ ] [Conditions de vente et confidentialité](brouillon-conditions.md) décidées, relues, puis publiées depuis **Équipe > Pages**.
- [ ] Moyens de paiement cochés dans **Réglages**.
- [ ] Refaire le [guide d'achat](../web/README.md#guide-dachat) avec les vraies zones.

## 5. Vérifier, puis ouvrir

- [ ] Sur le serveur : `php artisan shop:pret` ne signale plus rien. La commande ne modifie rien ; elle vérifie que les conditions et la confidentialité sont publiées, mais **pas** leur validité juridique, ni la tâche cron, les sauvegardes, la connexion Firebase ou les proxys.
- [x] Essai complet sur de vrais téléphones : achat, WhatsApp, e-mail, confirmation, annulation, stock. Fait le 4 décembre 2026.
- [ ] Le même essai sur iPhone, s'il n'a pas été fait.
- [ ] Mettre `SHOP_ONLINE=true`, puis `php artisan optimize`. La boutique s'ouvre au public.
- [ ] En cas de problème : remettre `SHOP_ONLINE=false` et relancer `php artisan optimize` ferme les pages.

Ouvrez d'abord à quelques clients ([exploitation](exploitation.md)).
