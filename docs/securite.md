# Sécurité et conformité

[← Retour au README](../README.md) · [Modèle de données](modele-donnees.md)

## Principe

Le navigateur n'a **aucun accès à MySQL**. Toutes les données du commerce passent par Laravel : **c'est le code Laravel qui vérifie l'identité, le rôle, la propriété des données et les saisies à chaque action.**

Côté Firebase, le compte de service utilisé par Laravel **contourne les règles**. Les règles protègent contre l'accès direct depuis un navigateur : tout est refusé, sauf ce qui suit.

| Ressource | Accès direct depuis le navigateur |
| --- | --- |
| Firestore `public/catalog` | Lecture seule |
| Tout le reste de Firestore | Refusé |
| Storage | Non utilisé pour les photos ; les règles du dépôt n'autorisent que la lecture de `products/**` |
| Écriture Storage et tout autre fichier | Refusé |

Les photos et vidéos sont envoyées par Laravel. Un fichier, même d'un produit non publié, est accessible à qui connaît son adresse : ne pas y placer de document privé.

## Droits dans Laravel

Dans ce tableau, « Administrateur » désigne le personnel **dont le [rôle](administration.md#rôles-du-personnel) autorise l'action**. Aucun rôle n'a tous les droits, sauf le propriétaire.

| Données | Visiteur | Client connecté | Administrateur |
| --- | --- | --- | --- |
| Produits publiés, variantes actives, prix et stock | Lecture | Lecture | Gestion |
| Produits non publiés | Aucun | Aucun | Gestion |
| Catégories, quartiers, numéro WhatsApp | Lecture | Lecture | Gestion |
| Commandes | Aucun | **Les siennes** : lecture et création | Gestion par les services métier |
| Historique, paiements détaillés, mouvements de stock | Aucun | Aucun | Lecture ; ajout par les services métier |
| Panier | Sur son appareil | Le sien | Aucun |
| Favoris | Aucun | Les siens | Aucun |
| Avis publiés | Lecture | Lecture | Lecture et modération |
| Avis non publiés | Aucun | Les siens ; création après achat livré | Modération, sans modifier le texte |

- Les **valeurs serveur** (`stock`, `notified_at`, `amount_paid`, `returned_amount`, `cancellation_fee`, `role`) ne sont jamais prises dans les formulaires. Les exclure de l'assignation de masse. Le stock ne change que par les services métier.
- Utiliser des **middlewares et des politiques d'autorisation**. Pour les composants Livewire, vérifier les droits **à chaque action**, et considérer les propriétés envoyées par le navigateur comme modifiables.

## Connexion

1. Le navigateur se connecte avec Firebase Authentication : Google pour les clients, e-mail et mot de passe pour les administrateurs.
2. Il envoie le jeton d'identité à Laravel.
3. Laravel vérifie sa signature, son projet, son expiration, sa révocation et le mode de connexion.
4. Il retrouve ou crée l'utilisateur par son `firebase_uid`, ouvre une session et en renouvelle l'identifiant.

> **Danger : variables d'émulateur.** Quand `FIREBASE_AUTH_EMULATOR_HOST` est définie, la bibliothèque **ne vérifie plus la signature des jetons** : un faux jeton a été accepté à l'[essai technique](installation.md#résultats-de-lessai). En production, n'importe qui pourrait se faire passer pour un client ou un membre du personnel.
> - L'application **refuse de démarrer** si l'environnement est la production et qu'une variable d'émulateur (`FIREBASE_AUTH_EMULATOR_HOST`, `FIRESTORE_EMULATOR_HOST`, `FIREBASE_STORAGE_EMULATOR_HOST`, `STORAGE_EMULATOR_HOST`) est définie. Un test automatisé le vérifie.
> - Ces variables ne figurent jamais dans la configuration de production, ni dans celle du serveur.

- La vérification demande **explicitement le contrôle de révocation** : sans lui, un jeton révoqué est encore accepté. Un compte désactivé chez Firebase est aussi refusé.
- Les droits du personnel exigent à la fois un rôle dans MySQL **et** une session ouverte par e-mail et mot de passe.
- Une connexion par e-mail et mot de passe n'est acceptée que pour un membre du personnel **déjà enregistré**, ou pour une personne **invitée** ; sans invitation, elle ne crée aucun compte.
- Un compte du personnel est désigné par son identifiant Firebase. Une adresse e-mail seule ne donne **aucun droit**.
- **Invitation :** les droits ne sont donnés que si la personne a le **lien** remis par le propriétaire **et** que Firebase atteste qu'elle reçoit les e-mails de l'adresse invitée. Les deux sont nécessaires : sans la preuve, un inconnu pourrait créer un compte avec cette adresse ; sans le lien, celui qui l'aurait créé d'avance profiterait du clic de confirmation de la vraie personne. Seule l'empreinte du lien est enregistrée ; il sert une fois, expire après 7 jours, et meurt si on l'annule, si on le remplace ou si celui qui a invité perd ses droits. Il ne change jamais les droits d'une personne déjà dans l'équipe, et ne peut pas créer de propriétaire.

**Choix retenus dans le code, à valider :**
- le jeton doit venir d'une connexion de **moins de 5 minutes** ;
- **client** (Google) : une seule connexion tant qu'il revient ; la session s'arrête après **90 jours sans visite**, et au plus tard **un an** après la connexion ;
- **équipe** (e-mail et mot de passe) : la session s'arrête après **2 heures sans activité**, et au plus tard **12 heures** après la connexion ;
- le cookie de session dure 90 jours (`SESSION_LIFETIME=129600`) ; les limites ci-dessus sont vérifiées par le serveur ([config/shop.php](../web/config/shop.php)) ;
- 20 tentatives de connexion par minute et par adresse IP : à surveiller, car plusieurs clients d'un même opérateur mobile peuvent partager une adresse.

La révocation est contrôlée **à l'ouverture** de la session. Ensuite, Laravel revérifie à chaque requête le compte dans MySQL, mais **n'interroge plus Firebase** : pour couper un accès tout de suite, désactiver le compte ou changer son rôle dans MySQL. Les sessions longues des clients rendent ce point plus important : sur un appareil partagé, il faut se déconnecter.
- Cookies de session sécurisés (`Secure`, `HttpOnly`, `SameSite`), durée limitée, déconnexion qui invalide la session.
- Un membre du personnel a un `role` autre que client et un compte non désactivé dans MySQL, vérifiés **à chaque requête** avec les permissions de ce rôle : un retrait prend effet immédiatement. Une connexion sociale ne donne jamais un rôle du personnel : la connexion du personnel se fait par e-mail et mot de passe.
- Un compte e-mail créé librement dans Firebase reste un compte sans rôle : il n'obtient aucun droit.
- Les actions sensibles sont inscrites dans `audit_logs`, que l'application ne permet pas de modifier.
- Le contenu des pages et des bannières est nettoyé ; les liens dangereux sont refusés.
- Les fichiers importés sont limités en taille, lus sans exécuter de formules ni de macros, puis supprimés après le délai prévu.
- Un compte désactivé ou supprimé ne doit pas conserver une session ouverte. Désactiver un compte dans l'administration renseigne `disabled_at`.

## Validation des saisies

Laravel valide toutes les saisies, y compris celles de l'administrateur :

- prix et quantités entiers, positifs ou nuls selon le champ ;
- prix de gros inférieur ou égal au prix de détail, avec un seuil d'au moins 2 ;
- longueurs de texte limitées, champs inconnus ignorés ou refusés ;
- type et taille des images et vidéos contrôlés par le serveur sur le contenu réel, pas seulement l'extension ; noms de fichiers générés par lui ; envoi réservé aux administrateurs ;
- avis : note et longueur limitées, envois limités en débit. La durée d'une vidéo n'est revérifiée par le serveur que si un outil d'analyse est installé ; sinon seuls le format et la taille le sont.

Les textes saisis par les clients sont affichés échappés (`{{ }}` dans Blade), jamais interprétés comme du code. Les requêtes passent par Eloquent ou des paramètres liés : **ne jamais assembler du SQL avec une saisie**, y compris pour la recherche et le tri.

## Base de données

- MySQL n'est **pas exposé sur Internet** : accès local ou réseau privé, sinon connexion chiffrée et restreinte au serveur de l'application.
- L'application utilise un compte dédié, limité à sa base, jamais `root`.
- Le droit de modifier le schéma est de préférence réservé à un compte de migration distinct.
- Mot de passe fort, propre à chaque environnement.
- Les sauvegardes contiennent des données personnelles : les chiffrer et en limiter l'accès.

## Commandes et abus

- On commande **avec un compte Google ou sans compte**. Les comptes de l'équipe ne commandent pas.
- `user_id` et le repère d'un visiteur viennent de la session, jamais des données envoyées.
- Maximum 3 commandes en attente par compte, ou par numéro WhatsApp sans compte ; expiration après 48 h sans confirmation ni paiement.
- Sans compte, au plus **10 commandes créées par heure et par adresse Internet** (valeur provisoire : beaucoup de clients mobiles partagent la même adresse).
- **Chez l'hébergeur**, si le site est derrière un proxy, déclarer les proxys de confiance : sinon tous les visiteurs auraient la même adresse et partageraient ce plafond.
- Quantité et nombre de lignes plafonnés par commande (valeurs à définir).
- Limiter les essais de **codes de réduction** et ne pas révéler les codes existants.
- Protection **CSRF** sur les actions et **limitation de débit** sur la connexion, la validation des commandes et l'enregistrement des notifications.
- Firebase App Check peut compléter la protection des services Firebase appelés par le navigateur.
- Le **numéro WhatsApp** de la boutique décide où les clients envoient leur commande : **propriétaire seul**, avec confirmation, et ancien et nouveau numéro inscrits au journal.
- L'**adresse e-mail des commandes** reçoit des coordonnées de clients : mêmes protections que le numéro. L'e-mail est en texte simple ; son lien vient d'`APP_URL`, jamais de la requête.
- Le **relevé PDF des commandes** (propriétaire et gérant) emporte les données des clients : chaque téléchargement est inscrit au journal. Ce que les clients ont tapé y reste du simple texte, et la bibliothèque PDF ne peut ni charger une adresse extérieure ni exécuter de code. **Ne pas le déposer sur GitHub ni le partager.**
- La **vérification automatique des nouvelles commandes** ne renvoie que des nombres, est refusée aux livreurs et **ne compte pas comme une activité** : un écran oublié se déconnecte comme les autres.
- Une **modification de commande** (propriétaire et gérant) est refusée si la commande a changé depuis l'affichage de l'écran ; elle garde au journal de la commande l'auteur, le motif, l'ancienne et la nouvelle version.
- Chaque action limitée en débit a **son propre compteur** : sans cela, les recalculs du panier pouvaient bloquer la validation d'une commande.
- Numéros d'encaissement communiqués uniquement par l'entreprise ; informer les clients du risque de faux messages demandant un paiement.

Ces mesures freinent les abus sans les supprimer. **Sans compte obligatoire, une fausse commande est plus facile** : des numéros inventés, depuis plusieurs connexions, peuvent bloquer du stock jusqu'à 48 h. L'équipe vérifie les commandes sans compte avant de les confirmer et annule les fausses (le stock revient). Si les abus deviennent réels, ajouter une vérification anti-robot ou du numéro.

## PWA

- Le service worker met en cache les fichiers statiques et la page hors connexion.
- Il ne met **jamais** en cache les pages personnelles, la validation de commande, la connexion ni l'administration.
- La déconnexion efface les données personnelles gardées sur l'appareil.

## Accès et secrets

- La **clé du compte de service** Firebase donne un accès très large : la garder hors du dépôt et hors du dossier `public`, avec des droits de lecture limités. Si elle fuit, la révoquer immédiatement.
- Sur un hébergement Google Cloud, préférer l'identité attribuée au service à un fichier de clé.
- `.env`, clés privées et fichiers de compte de service sont exclus par `.gitignore`. Ne jamais ajouter au dépôt un export de la base.
- Les variables `VITE_*` sont **visibles dans le navigateur** : n'y mettre aucun secret.
- En production : `APP_DEBUG=false`, HTTPS, et seul le dossier `public` exposé par le serveur web.
- Validation en deux étapes sur les comptes qui gèrent Firebase et le serveur.
- Mot de passe fort et unique pour chaque administrateur ; aucun compte partagé.
- Retrait immédiat des accès devenus inutiles.
- Mettre à jour PHP, Laravel, les dépendances, MySQL et le serveur.
- Ne pas écrire les noms, téléphones, repères ou jetons dans les journaux.

## Données personnelles

La plateforme collecte les noms, le contact, les numéros de téléphone (dont celui d'un proche, s'il est donné), les adresses de livraison et de facturation, les commandes et l'identité du compte Google.

- Les accords pour les offres par e-mail et WhatsApp sont **séparés, facultatifs, décochés par défaut**, datés et retirables depuis le compte. Une case laissée décochée sur une nouvelle commande ne retire pas un accord déjà donné.
- Le numéro d'un proche sert uniquement à la livraison, jamais aux offres.
- La suppression du compte efface aussi les coordonnées sauvegardées, les accords et les favoris. Les avis publiés sont anonymisés ; les avis non publiés sont supprimés.
- Un avis public affiche seulement le prénom et l'initiale du nom.

- Collecter uniquement le nécessaire et expliquer pourquoi.
- Publier une politique de confidentialité avant la mise en ligne.
- Fixer des durées de conservation.
- Permettre la **suppression du compte** depuis la boutique. `DeleteAccount` est refusé tant qu'une commande ou un retour est en cours, ou qu'un solde reste à payer ou à rembourser. Il supprime le compte Firebase, le panier, les jetons et les sessions, puis anonymise la ligne `users` et les données personnelles des commandes et de leur historique, sauf obligation de conservation. Une étape Firebase qui échoue doit pouvoir être reprise.

## À vérifier avant le lancement

À faire valider par une personne compétente ; ce document n'est pas un avis juridique.

- [ ] Obligations camerounaises sur les données personnelles et les transferts vers des services hébergés à l'étranger (Firebase, serveur, base de données et sauvegardes)
- [ ] Conditions de vente, informations sur le vendeur et obligations du commerce en ligne
- [ ] Paiement d'avance : conditions d'annulation, délais et modalités de remboursement, reçus
- [ ] Retours et échanges, en particulier pour les sous-vêtements et les cosmétiques
- [ ] Règles applicables aux produits alimentaires (Gaby Spices) et cosmétiques : étiquetage, composition, dates, autorisations
