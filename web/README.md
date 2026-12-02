# Application Laravel — Gaby Business & Services

[← Retour au README du projet](../README.md) · [Installation](../docs/installation.md)

## État

Commandes en ligne et suivi par l’équipe (en développement), paiements enregistrés, boutique lisant la base, connexion, favoris, espace client de base, et administration du catalogue, des photos et du stock.

| Fait et testé | Pas encore fait |
| --- | --- |
| Tables : comptes, catégories, produits, options, caractéristiques, variantes, zones, points de retrait, commandes, historique, paiements, mouvements de stock | Paniers enregistrés, codes de réduction, lots, retours, avis et autres tables |
| Calcul du prix de détail, de gros et des frais de livraison | Connexion en production et chez l'hébergeur |
| `CreateOrder` : validation, verrous, doublons, limite, stock, codes de réduction, lots ; `Lots` : péremption et rappel | Suivi de qui a été joint lors d'un rappel |
| `UpdateOrderStatus` et droits par rôle ; `AssignCourier` ; `UpdateOrder` : modification d’une commande en attente ou confirmée | Date prévue, tentatives de livraison, encaissements des livreurs |
| `CancelOrder` : annulation et remise en stock une seule fois | Frais retenus à l'annulation (conditions de vente non publiées) |
| `orders:expire` : expiration après 48 h, et `orders:remind` : rappel par e-mail à moins de 12 h, planifiés toutes les 15 minutes ; signal à l’écran d’une nouvelle commande ; « Marquer comme prévenu » | Notification sur le téléphone (écran fermé), modèles de messages modifiables |
| `RecordPayment` et `Balance` : encaissements, remboursements et soldes ; `ValidateCollection` : vérification de l'argent des livreurs ; `ProcessReturn`, `TransferCredit` : retours et reports | Frais d'annulation (aucun n'est prévu par les conditions) |
| Refus de démarrer en production avec une variable d'émulateur ; interrupteur d'ouverture (fermé par défaut) et contrôle `php artisan shop:pret` | Boutique ouverte au public : voir [mise en ligne](../docs/mise-en-ligne.md) |
| Règles Firebase (à la racine du dépôt) | Leurs tests automatisés |
| Connexion Google et équipe, sessions ; premier propriétaire par `staff:role`, autres personnes invitées par e-mail depuis les Réglages ; relevé des commandes en PDF | Modification du mot de passe de l'équipe à l'écran |
| Favoris ; sur « Mon compte » : commandes, détail avec suivi, reçus, retours, suggestions, panier retrouvé, coordonnées, accords, suppression | Envoi d'offres (non prévu en V1) |
| Commande du client depuis la boutique ; écran des commandes de l'équipe ; date de livraison prévue, échecs de livraison, argent déclaré puis vérifié | Récapitulatif exportable de l'argent des livreurs |
| Administration : catégories, produits, variantes, prix, publication, stock ; journal `audit_logs` | Photo propre à une couleur ; changer les choix d'un produit existant ; le supprimer ; alerte de lots sur l'accueil de l'équipe |

- `CreateOrder` suppose que l'appelant a **déjà vérifié la session** : compte Google, ou repère d'un visiteur sans compte.
- Les autres services reçoivent l'identifiant de l'auteur **depuis la session**, et relisent eux-mêmes son rôle.
- Les plafonds et les moyens de paiement de `config/shop.php` sont **provisoires**.
- `RecordPayment` **ne déplace aucun argent** : il enregistre ce que l'équipe déclare avoir reçu ou rendu. La réception réelle se vérifie sur le compte ou en main propre.
- L'expiration n'a lieu en production que si la tâche cron `schedule:run` est installée ([guide](../docs/installation.md#tâches-de-fond)). En local : `php artisan orders:expire`.

## Aperçu des écrans

Accueil, catégories, recherche, fiche article, panier et page de livraison **lisent la base de données** : un changement apparaît au rechargement de la page. Les produits, zones et point de retrait fournis sont des **données d'essai inventées** ([DemoCatalogSeeder](database/seeders/DemoCatalogSeeder.php)). Les images sont neutres. Ces pages sont **introuvables hors développement**.

```powershell
php artisan migrate
php artisan db:seed --class=DemoCatalogSeeder
```

Le chargement est refusé hors développement, ou si le catalogue, les zones ou les points de retrait contiennent déjà des données.

- [CatalogReader](app/Domain/Catalog/CatalogReader.php) ne montre que les produits publiés, non supprimés, ayant une variante active ; une branche de catégories sans produit visible est masquée. Recherche, filtres, tri et pagination sont faits par MySQL, sans cache pour le moment.
- Le panier ne garde sur l'appareil que les articles et les quantités ; [CartQuote](app/Domain/Cart/CartQuote.php) calcule avec les prix et le stock actuels, sans rien réserver.
- La page de livraison **enregistre la commande** (voir [Commandes](#commandes)).
- Comparateur et codes de réduction sont désactivés. Les cases « sauvegarder » et « offres » sont désactivées.
- Le catalogue et les photos se saisissent dans l'[administration](#administration-du-catalogue-et-du-stock). Un produit sans photo montre une image neutre.

```powershell
npm install
npm run build
```

Dans l'application Claude, la configuration `gaby-web` de `.claude/launch.json` lance l'aperçu sur http://127.0.0.1:8001. Autrement : `php artisan serve --port=8001`, avec `SESSION_DRIVER=file` et `CACHE_STORE=array` tant qu'aucune base n'est configurée.

## Préparer

**Sous Windows, avec MySQL 8.4 :** après la configuration du serveur, deux scripts aident à préparer le poste.

| Script | Rôle | Droits |
| --- | --- | --- |
| [securiser-mysql.ps1](../scripts/securiser-mysql.ps1) | Limite MySQL à cet ordinateur et désactive les règles de pare-feu « Port 3306 » et « Port 33060 » | Administrateur |
| [preparer-base.ps1](../scripts/preparer-base.ps1) | Crée `gaby_dev`, `gaby_test` et le compte `gaby_app`, puis écrit `.env` et `.env.testing` | Normal ; MySQL demande le mot de passe `root` |

Ils sont réservés à un poste de **développement**. Le mot de passe de `gaby_app` est écrit en clair dans les fichiers `.env`, ignorés par Git : ne les partagez pas. Relancer `preparer-base.ps1` génère un nouveau mot de passe. Ensuite, lancez `php artisan migrate`.

**Sinon, à la main :**

1. PHP 8.4.1+ avec `pdo_mysql` et `sodium`, Composer, MySQL.
2. Installer les dépendances avec `composer install`.
3. Copier `.env.example` vers `.env`, renseigner les variables `DB_*`, puis lancer `php artisan key:generate` et `php artisan migrate`.

**Configuration web Firebase :** renseignez `FIREBASE_PROJECT_ID` dans `.env` avec le projet de **développement**, puis lancez [config-firebase.ps1](../scripts/config-firebase.ps1). Il lit le bloc `firebaseConfig` copié depuis la console, vérifie qu'il correspond à ce projet et remplit les lignes `VITE_FIREBASE_*`. Il refuse une clé de compte de service.

## Connexion

| Page | Pour qui |
| --- | --- |
| `/connexion` | Clients, avec Google. Le compte est créé à la première connexion. |
| `/equipe/connexion` | Personnel, avec e-mail et mot de passe. Aucun compte n'est créé. |
| `/compte` | Profil ; pour un client : ses commandes et des suggestions d'après ses favoris |
| `/favoris` | Favoris du client. Le cœur est sur la fiche article. |
| `/equipe` | Accueil du personnel, avec les écrans permis par son rôle |

Après la connexion, un client revient à **l'accueil** (ou à la page qui l'avait demandée) ; l'icône ronde en haut ouvre son compte. Il reste connecté tant qu'il revient ([durées](../docs/securite.md#connexion)).

Les suggestions proposent des articles disponibles des mêmes catégories que les favoris.

Comme la boutique, ces pages sont **introuvables hors développement** pour le moment. Les règles sont dans [Sécurité](../docs/securite.md#connexion).

**Sur le vrai service Firebase**, le serveur doit pouvoir agir au nom du [compte de service](../docs/installation.md#compte-de-service). En développement, les identifiants créés par `gcloud` suffisent, avec `FIREBASE_CREDENTIALS` vide. Sans identifiants, la connexion répond « momentanément indisponible ». La demande Google inclut l'adresse e-mail. Sur le vrai service, elle peut ne figurer que dans la méthode Google du compte et manquer dans le jeton : le serveur la reprend alors depuis la fiche Firebase.

**Ajouter une personne à l'équipe** (propriétaire) : **Équipe > Réglages > Personnes de l'équipe**. Saisissez son nom, son e-mail et ses droits (gérant, préparateur-vendeur ou livreur). La boutique montre **une seule fois** un lien d'invitation, valable 7 jours et utilisable une fois ; envoyez-le avec « Envoyer par e-mail » (votre messagerie) ou « Envoyer par WhatsApp ». La personne ouvre ce lien, choisit son mot de passe, confirme son adresse avec l'e-mail envoyé par Firebase, puis se connecte **depuis le même lien**. Les droits se changent ou se retirent dans la même liste, avec effet immédiat.

- Il faut les **deux** : le lien **et** l'adresse confirmée. L'adresse seule ne donne rien.
- La boutique ne voit jamais le mot de passe. Firebase doit laisser **créer des comptes** par e-mail et mot de passe (réglage par défaut).
- Essayé avec l'**émulateur** seulement, pas encore avec le vrai service.

**Créer le premier propriétaire** (ou un autre propriétaire) : ajoutez son compte e-mail et mot de passe dans la console Firebase (Authentication), copiez son **User UID**, puis lancez :

```powershell
php artisan staff:role IDENTIFIANT owner --name="Nom de la personne"
```

Rôles : `owner`, `manager`, `preparer`, `courier`, et `customer` pour retirer les droits. Le dernier propriétaire actif ne peut pas être retiré.

**Essayer sans le vrai service :** lancez l'émulateur depuis la racine du dépôt, puis l'aperçu avec la configuration `gaby-web-emulateur` de `.claude/launch.json` (projet fictif `demo-gaby`).

```powershell
firebase emulators:start --only auth --project demo-gaby
```

Pour un compte d'équipe fictif **dans l'émulateur seulement**, utilisez par exemple `equipe-essai@example.test` avec le mot de passe `essai-emulateur-seulement`. La connexion Google simulée ouvre une seconde fenêtre : le navigateur intégré de l'application Claude ne le permet pas, utilisez un navigateur ordinaire.

## Administration du catalogue et du stock

Après la connexion de l'équipe, introuvable hors développement pour le moment.

| Écran | Rôles | Contenu |
| --- | --- | --- |
| `/equipe/categories` | Propriétaire, gérant | Créer, renommer, déplacer, réordonner et supprimer ([règles](../docs/categories.md)) |
| `/equipe/produits` | Propriétaire, gérant | Fiche, catégories, caractéristiques, prix par variante, publication |
| `/equipe/stock` | Propriétaire, gérant ; préparateur en lecture | Quantités, stocks bas, entrées, retraits, corrections et historique |

- **Photos :** 8 au plus par produit, en JPEG, PNG ou WebP, 10 Mo chacune au plus ; la première est la principale. Elles sont réécrites en WebP, sans leurs informations cachées ([installation](../docs/installation.md#photos-des-produits)). Une photo reste visible par qui connaît son adresse, même pour un produit non publié.
- **Images des catégories :** une par catégorie, ajoutée sur la page de la catégorie. Elle sort en **bannière** sur l'accueil et en haut de la page de la catégorie ; sans image, la catégorie garde une simple case. Mêmes contrôles que les photos (réécriture en 1600 et 800 pixels au plus). Image conseillée **en largeur** (environ 1600 × 600), sujet au centre : les bords sont rognés selon l'écran. Seules les catégories ayant un produit publié apparaissent.
- Un nouveau produit est **non publié**, avec un stock à 0. Ses variantes sont toutes les combinaisons de ses choix (3 choix et 100 variantes au plus), au même prix de départ.
- Le **stock** ne change que par un mouvement. Un même formulaire n'est appliqué qu'une fois ; une correction après comptage est refusée si le stock a changé entre-temps.
- Les droits sont vérifiés à l'entrée de chaque écran, puis **de nouveau par chaque service**, au moment d'écrire.
- Créations, changements de prix, publications, catégories, stock et rôles sont inscrits dans `audit_logs`. L'application ne fait qu'y ajouter des lignes ; le propriétaire les lit dans **Réglages > Voir le journal des actions** (`/equipe/journal`).
- **Import** (`/equipe/produits/importer`, propriétaire et gérant) : fichier **CSV** (pas de .xlsx, choix confirmé), modèle à télécharger, aperçu sans écriture, puis confirmation. Les lignes valides sont importées, les autres listées dans un fichier à corriger. 1 Mo et 500 lignes au plus. Nouveau produit non publié ; SKU connu : textes et prix mis à jour, **stock ignoré** ([règles](../docs/administration.md#import-et-duplication-de-produits)).
- **Dupliquer** (bas de la fiche) : fiche, choix et prix, sans stock, références ni photos ; non publié.
- **Désactiver un compte** (Réglages > Personnes de l'équipe) : la personne ne peut plus se connecter du tout ; réactivable.

**Choix retenus dans le code, à valider :** prix de détail obligatoire et jusqu'à 100 000 000 FCFA ; prix de gros au plus égal au détail ; un mouvement de stock d'au plus 1 000 000 d'unités ; le préparateur consulte le stock sans le modifier.

**Pas encore possible :** ajouter ou retirer une valeur de choix (une taille, par exemple) après la création, et supprimer un produit. On peut désactiver une variante ou dépublier un produit.

## Codes de réduction, avis et comparateur

- **Codes** (`/equipe/codes`, propriétaire et gérant) : montant fixe ou pourcentage (90 % au plus), dates, minimum d'articles, nombre total et par client. Sur les articles seulement ; la livraison gratuite se calcule avant la réduction. Le serveur revérifie à la commande ; l'utilisation est libérée une fois si la commande est annulée ou expire. Une modification recalcule avec les conditions figées, et retire le code si son minimum n'est plus atteint. Sans compte, « par client » se compte par numéro WhatsApp, donc contournable avec un autre numéro.
- **Avis** : un par client Google et par produit **reçu**, note de 1 à 5. Visible après modération (`/equipe/avis`), avec prénom et initiale et « Achat vérifié ». La boutique ne modifie jamais le texte.
- **Comparateur** : jusqu'à 4 produits, gardés sur l'appareil ; le bouton « Comparer » est sur la fiche produit (pas sur les cartes des listes).

## Vidéos et bannières

- **Vidéo** (fiche produit de l'équipe) : une par produit, MP4 H.264, 60 s et 30 Mo au plus, avec une image d'aperçu ; rangée sur le serveur (**choix confirmé**) ; chargée seulement à la lecture. La boutique lit la durée et le format dans le fichier, sans le convertir.
- **Limite du serveur :** PHP doit accepter les envois. Pour 30 Mo, mettre dans `php.ini` : `upload_max_filesize = 32M` et `post_max_size = 90M`, puis redémarrer. L'écran affiche la limite réelle.
- **Bannières** (`/equipe/bannieres`, propriétaire et gérant) : 10 au plus, image, description, titre et lien **vers la boutique seulement**, ordre et dates. Aucune à montrer : section masquée. La mise en avant des produits reste la case « Mis en avant » de leur fiche.

## Compte du client

- **Panier** : gardé par la boutique pour un client connecté, fusionné à la connexion (la plus grande quantité, dans la limite du stock), et effacé de l'appareil à la déconnexion.
- **Coordonnées** et **accords** pour les offres : seulement si le client coche la case (toujours décochée) ; modifiables et effaçables dans « Mon compte ». Aucune offre n'est envoyée.
- **Suppression** : refusée tant qu'une commande ou un retour est en cours, ou qu'une somme reste due ; demande une connexion de moins de 15 minutes et le mot « SUPPRIMER ». Les commandes et paiements restent, sans données personnelles. Le compte Firebase est ensuite supprimé ; en cas de panne, `accounts:purge` (toutes les heures) reprend. Sur le vrai service, il faut des identifiants serveur qui en ont le droit : **pas encore essayé**.

## Lots et péremption

**Stock > une variante > Lots et dates de péremption.** Suivi activé produit par produit, en répartissant tout le stock, sans commande en cours. Règle tenue par le code : **stock en vente = somme des lots en vente**.

- Le lot qui périme le plus tôt part d'abord ; la fiche de commande indique les lots à prendre.
- Un lot qui n'a plus la durée minimale réglée sort de la vente : tâche `lots:expire` chaque jour (cron requis), et vérification au moment de commander.
- **Bloquer** un lot le retire tout de suite ; les commandes en cours qui en contiennent ne partent pas. La page du lot liste les commandes concernées, avec un message de rappel préparé.
- **Retour revendable :** la boutique ne sait pas de quel lot vient l'article ; par prudence il est attribué d'abord à un lot bloqué ou périmé, et ne revient alors pas en vente.
- Le stock d'un produit suivi ne se change que par ses lots. L'import ne crée pas de lots.

## Application installable

La boutique s'installe sur le téléphone (bouton quand le navigateur le propose ; sur iPhone, « Partager » puis « Sur l'écran d'accueil »). Il faut une adresse **HTTPS** (ou `localhost`). [sw.js](public/sw.js) ne garde **aucune page** : seulement les fichiers de style et de script et la page « hors ligne ». Pour changer ce qu'il garde, augmentez son numéro de version.

**Pas encore fait :** les notifications sur le téléphone, écran fermé. Il faut une clé « Web Push » de Firebase et des identifiants serveur autorisés à envoyer : à décider avec l'hébergeur.

## Produits les plus demandés

`/equipe/demande`, pour le propriétaire et le gérant : par produit, les **unités livrées**, les **unités commandées** (commandes non annulées) et les **favoris**, sur 30 jours, 90 jours ou depuis le début. Uniquement des totaux, sans nom de client.

Tant qu'aucune commande n'est enregistrée, seuls les favoris donnent un indice. Les ventes en boutique ou par WhatsApp ne sont pas comptées, les retours pas encore déduits, et les consultations de pages ne sont pas mesurées.

## Commandes

**Client.** La connexion est **facultative**. La page `/commande` enregistre la commande avec [CreateOrder](app/Domain/Orders/CreateOrder.php) : prix et stock recalculés par le serveur, une seule commande même en cas de double envoi, 3 commandes en attente au plus (par compte, ou par numéro WhatsApp). Sans compte : 10 commandes par heure et par adresse Internet au plus, et récapitulatif visible 48 h dans le même navigateur. Il arrive ensuite sur un récapitulatif, visible de lui seul, avec le message WhatsApp à envoyer ou à copier. Le panier de l'appareil est vidé à ce moment-là.

- **Numéro de la boutique :** le propriétaire le change dans **Équipe > Réglages** (`/equipe/reglages`), avec un bouton pour le tester. Tant que rien n'y est enregistré, la ligne `SHOP_WHATSAPP_NUMBER` du fichier `.env` sert de secours. Jamais dans le code ni dans Git. Sans numéro, le client peut seulement copier le message.
- L'application n'envoie **aucun message au client** et ne sait pas s'il a envoyé le récapitulatif : surveillez les commandes en attente.
- **E-mail à la boutique :** chaque nouvelle commande part à l'adresse saisie dans **Équipe > Réglages**, si l'envoi est configuré ([guide](../docs/installation.md#e-mails-au-personnel)). Avec `MAIL_MAILER=log`, rien n'est envoyé.
- **Garder une copie :** en bas de `/equipe/commandes`, le propriétaire et le gérant téléchargent un **PDF** (30 jours, 90 jours, tout, ou entre deux dates) : en-tête avec le logo, résumé des montants, puis les commandes jour par jour avec les dates de chaque étape. Toujours en français, **200 commandes au plus** par fichier (au-delà, choisir des dates). Mise en page : [export/commandes.blade.php](resources/views/export/commandes.blade.php), avec la bibliothèque [dompdf](https://github.com/dompdf/dompdf). Il contient des données de clients. Il remplace l'ancien fichier pour Excel. Ce n'est **pas** une sauvegarde de la boutique : pour cela, voir [Sauvegarder la base et les photos](#sauvegarder-la-base-et-les-photos).

### Suivi par l'équipe

- **Modifier** (propriétaire et gérant, commande en attente ou confirmée) : quantités, retrait, ajout ou remplacement d'articles, coordonnées, livraison, expédition ou retrait. « Voir le nouveau total » calcule sans rien enregistrer ; « Enregistrer » demande un motif et l'accord du client. Les articles gardés conservent leurs prix, un article ajouté prend celui du jour, le stock suit dans la même transaction, et le délai de 48 h ne recommence pas ([règles](../docs/commandes.md#modification-dune-commande)). La facturation n'est pas modifiable.
- **Client à prévenir** : après une confirmation, une étape, une modification ou une annulation, la commande le reste jusqu'à « Marquer comme prévenu » (tous sauf le livreur). Le message WhatsApp est préparé ; la boutique ne peut pas vérifier son envoi. Une commande remise au client n'attend plus de message.
- **Rappel** : `orders:remind` écrit à l'adresse des commandes, une seule fois, quand une commande en attente et sans paiement est à moins de 12 h de l'annulation (numéro, montant et lien, sans donnée du client). Il faut l'envoi d'e-mails **et** la tâche cron.
- **Nouvelle commande à l'écran** : l'accueil de l'équipe et la liste des commandes vérifient toutes les 45 secondes ; un signal sonore peut être activé. La page doit rester ouverte. Cette vérification **ne prolonge pas** la session de 2 heures.

### Livraisons

- **Date prévue** : saisie avec le livreur ; la changer après coup marque le client « à prévenir ».
- **Échec** : « La livraison a échoué » (absent, refus avec motif, autre avec motif). La commande reste « en livraison », le stock ne bouge pas. Après **deux absences**, un message rappelle que le gérant ou le propriétaire décide ; rien n'est annulé tout seul.
- **Livreur** : sa liste est triée par date prévue, avec quartier, repère, bouton d'appel et, sur la fiche, WhatsApp.
- **Argent** : en livrant, le livreur déclare la somme reçue (0 possible) et le moyen. Ce n'est **pas** un paiement. Le propriétaire ou le gérant vérifie dans **Argent livreurs** : seul le montant réellement reçu est enregistré, une fois ; un écart demande une explication. Récapitulatif par livreur et par jour sur 31 jours ([règles](../docs/livraisons.md#argent-encaissé-par-le-livreur)).

### Retours et reçus

- **Retour** (sur une commande livrée ou retirée) : le préparateur, le gérant ou le propriétaire l'enregistre ; le gérant ou le propriétaire l'accepte ou le refuse avec un motif, puis note la réception : chaque article **revendable** (il revient en stock) ou **non revendable** (par défaut). Le montant, au prix payé, est affiché avant pour être annoncé au client. Frais de livraison au cas par cas, une fois, avec motif. Rien n'est remboursé automatiquement ([règles](../docs/retours.md)).
- **Report** : une somme à rembourser peut passer sur une autre commande du même client (compte, ou même numéro WhatsApp sans compte, à vérifier). **Échange** : retour, puis nouvelle commande.
- **Reçus** : un par encaissement, remboursement ou report, avec la mention « Ce document n'est pas une facture », imprimable ou enregistrable en PDF par le navigateur. Visibles du client concerné (compte, ou navigateur du visiteur pendant 48 h), du propriétaire et du gérant ; aucun lien public.

**Équipe** (`/equipe/commandes`), selon les [rôles](../docs/administration.md#rôles-du-personnel) : les attentes en premier ; confirmation et étapes ; livreur ; encaissements et remboursements, et annulation avec motif (propriétaire et gérant) ; message WhatsApp préparé pour le client. Un livreur ne voit que ses livraisons à faire.

**Avant d'ouvrir à de vrais clients :** remplacer les zones de livraison d'exemple ; compléter, relire et publier les pages (conditions de vente en premier) ; confirmer les moyens de paiement ; installer la tâche cron d'expiration. **Pas encore fait :** notification sur le téléphone quand la page est fermée et échecs de livraison, retours, panier enregistré avec le compte.

## Annonce de la boutique

**Équipe > Réglages**, propriétaire seul : une annonce de 200 caractères au plus, affichée dans la **bande rouge** en haut de toutes les pages de la boutique. Texte simple, sans lien. Version anglaise facultative (sinon le français s'affiche). Champ vide : l'annonce disparaît. Tant que la boutique n'est pas ouverte, l'avertissement « aperçu » reste, sur une bande grise.

## Pages de la boutique

**Équipe > Pages** (`/equipe/pages`), propriétaire et gérant : conditions de vente, confidentialité, retours, livraison, questions fréquentes, à propos et contact. Brouillon, aperçu, publication et retrait. Mise en forme limitée (`## Titre`, listes, `**gras**`), **sans HTML ni lien**. La publication est refusée tant qu'il reste « [À DÉCIDER] » ou « [À COMPLÉTER] ». Chaque publication crée une **version** ; la commande garde celle des conditions acceptées, et une version devenue ancienne est refusée à la validation. Un texte est fourni pour **chacune des sept pages** dans `resources/pages/` (« Partir du modèle ») ; ce n'est pas un avis juridique, et il reste des [faits à compléter](../docs/brouillon-conditions.md). La page **Contact** affiche un bouton WhatsApp avec le numéro des **Réglages** : il n'est écrit ni dans le texte ni dans le code.

**Moyens de paiement annoncés :** le propriétaire les coche dans **Réglages** ; d'ici là la boutique affiche « moyens à confirmer ».

## Français et anglais

- Le **français est la référence** : les textes français sont les clés. L'anglais est dans [`lang/en.json`](lang/en.json), sans service de traduction en ligne.
- En PHP et Blade : `__('Texte français')`. En JavaScript : `t('Texte français')` ([traduction.js](resources/js/traduction.js)). Les parties variables s'écrivent `:nom`. Après un ajout, ajoutez l'anglais : un test signale tout oubli.
- Le choix (boutons **FR / EN**) est gardé un an dans un cookie. Un texte sans traduction reste en français.
- **Traduit :** la boutique côté client, l'espace équipe et leurs messages.
- Les messages **fixes** de refus ou de confirmation sont traduits au moment de l'affichage (`StaffController`, `OrderController`) : il suffit d'ajouter leur anglais. Ceux qui contiennent un nom ou un nombre s'écrivent avec `__('… :nom …', [...])`.
- **Reste en français volontairement :** le récapitulatif envoyé à la boutique, l'e-mail de commande, les messages WhatsApp préparés pour le client, le relevé PDF des commandes, le message d'invitation, le texte et les affiches de partage, la vidéo et le PDF du guide. Les **contenus saisis** (produits, catégories, zones, pages) ne sont pas traduits.

## Livraison

**Équipe > Livraison** (`/equipe/livraison`), pour le propriétaire et le gérant : zones de Yaoundé (quartiers, frais, seuil de gratuité, délai annoncé), **destinations d'expédition** hors de Yaoundé (payées d'avance, expédiées une fois payées) et points de retrait. Rien n'est supprimé, on **masque**. Les commandes passées gardent leurs tarifs. Tant qu'une zone active porte « (exemple) » dans son nom, la page de commande signale des données d'essai. Refaites ensuite le [guide d'achat](#guide-dachat).

## Guide d'achat

La page `/comment-acheter` (lien en haut, en bas, dans le panier et la page de livraison) montre une **vidéo** d'environ une minute, sans son, un **PDF** de 6 pages et les mêmes étapes en texte. Le texte est dans `resources/guide/etapes.json` ; les fichiers fabriqués sont dans `public/guide/`.

**À refaire** quand le parcours d'achat, les zones ou les moyens de paiement changent : les images montrent les zones et tarifs **d'exemple**. Les trois étapes sont expliquées en tête de [fabriquer.mjs](scripts/guide/fabriquer.mjs) ; seul Chrome est nécessaire. Ne lancez les captures que sur une boutique **d'essai** : elles passent une vraie commande.

## Partager un produit sur les réseaux sociaux

Bouton **Partager** de la liste des produits ou de la fiche, pour le propriétaire et le gérant. Réseaux proposés : WhatsApp, Facebook, Instagram et TikTok.

- Le texte reprend le nom, la description, les caractéristiques, le prix à l'unité, le prix de gros avec sa quantité minimale et la **quantité en stock**, pour chaque variante proposée à la vente. Chaque partie peut être retirée et le texte retouché ; les retouches ne sont pas enregistrées. La quantité est celle du moment : une publication en ligne ne se met pas à jour.
- **L'affiche prête** réunit en une seule image la photo choisie, le nom, les caractéristiques, les prix, la quantité et « Livraison à Yaoundé ». Deux formats : **publication** (1080 × 1350) et **statut et story** (1080 × 1920). Elle suit les mêmes cases que le texte, sauf la description (trop longue pour une image), et non les retouches du texte. S'il y a trop de variantes pour la place, l'affiche et la page le disent. Elle est dessinée dans le navigateur (`resources/js/affiche.js`) et n'est pas enregistrée.
- Les photos sont fournies en **JPEG** (certains réseaux refusent le WebP), sur fond blanc si l'image d'origine est transparente. Les photos seules sont facultatives : seule l'affiche est jointe au départ.
- **Rien n'est publié automatiquement** et aucun identifiant de réseau social n'est demandé : la personne publie elle-même dans l'application choisie.
- **Sur un appareil qui sait transmettre des fichiers** (surtout les téléphones, en `https`), un bouton ouvre la liste des applications avec les photos et le texte. Certaines applications ignorent le texte : il est aussi copié, il suffit de le coller.
- **Sinon**, on télécharge les photos, on copie le texte et on ouvre le site du réseau. WhatsApp accepte en plus le texte seul par un lien.
- Le texte ne contient **ni lien vers la boutique** (elle n'est pas encore en ligne) **ni numéro** : à ajouter à la main si besoin.

**Pas encore essayé :** le partage sur un vrai téléphone, vers chacun des quatre réseaux. La publication automatique par les API des réseaux n'est pas prévue ici.

## Essayer sur un téléphone

Un tunnel de développement (par exemple le panneau **Ports** de VS Code, port 8001) rend l'aperçu accessible au téléphone.

- **Gardez le tunnel privé** (*Port Visibility → Private*) et fermez-le après l'essai. **Public, il donne l'aperçu à toute personne qui connaît son adresse.**
- Avec un tunnel, gardez `APP_DEBUG=false` dans `.env` : les pages d'erreur de débogage montrent des détails internes.
- En développement (`APP_ENV=local`), l'application reconnaît l'adresse publique annoncée par le tunnel et indique la taille de ses pages ([LocalTunnel](app/Support/LocalTunnel.php), [LocalContentLength](app/Http/Middleware/LocalContentLength.php)).
- La connexion Google par un tunnel demande d'ajouter son domaine exact aux domaines autorisés de Firebase (**Authentication > Paramètres > Domaines autorisés**), puis de le retirer après l'essai ; **elle n'a pas été essayée jusqu'au bout**. Elle n'est pas nécessaire pour commander. Par un tunnel, tous les téléphones partagent le même plafond de commandes sans compte.

## Sauvegarder la base et les photos

Sur le poste de développement, [sauvegarder.ps1](../scripts/sauvegarder.ps1) crée un fichier `.zip` dans `Sauvegardes-Gaby`, dans votre dossier utilisateur :

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File ..\scripts\sauvegarder.ps1
```

- Il copie la base (sans les sessions ni le cache, qui peut contenir un jeton d'accès Firebase), les photos et les images des catégories. Les fichiers `.env` et les identifiants Google n'y sont pas.
- Il **vérifie** la copie : relecture du fichier, puis restauration dans la base de test et comparaison table par table. **La base de test est vidée** : ne le lancez pas pendant les tests.
- Le fichier contient des **données personnelles**, n'est **pas chiffré** et ne doit aller ni sur GitHub ni dans une messagerie. Gardez-en une copie hors de l'ordinateur, sur un support chiffré.
- En production, les sauvegardes automatiques restent à mettre en place chez l'hébergeur ([exploitation](../docs/exploitation.md)).

## Tests

Créer un fichier `.env.testing` (non suivi par Git) à partir de `.env.example`, avec `APP_ENV=testing`, une clé `APP_KEY` et une base dont le nom est `gaby_test`.

**Les tests effacent cette base.** Ils refusent de démarrer sur une base dont le nom ne finit pas par `_test`.

```powershell
php artisan test
```

Les tests de concurrence lancent de vrais processus simultanés ; l'ensemble dure environ quatre minutes.

Les tests des vrais jetons sont **ignorés** sans l'émulateur. Pour les lancer, depuis la racine du dépôt, avec un PHP qui dispose de `sodium` :

```powershell
firebase emulators:exec --only auth --project demo-gaby "cd web && php artisan test --filter=FirebaseEmulatorTest"
```

## Organisation

| Dossier | Contenu |
| --- | --- |
| `app/Domain/Pricing` | Calculs en FCFA |
| `app/Domain/Orders` | Création, statuts, livreur, annulation, expiration |
| `app/Domain/Payments` | Paiements, remboursements et solde |
| `app/Domain/Staff` | Rôles et leur attribution |
| `app/Domain/Auth` | Vérification du jeton et compte correspondant |
| `app/Http` | Écrans, session et contrôles d'accès |
| `app/Support` | Protections de démarrage |
| `tests/Unit` | Prix et protection contre les émulateurs |
| `tests/Feature` | Commandes et concurrence, sur MySQL |
