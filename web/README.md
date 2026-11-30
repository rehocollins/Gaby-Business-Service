# Application Laravel — Gaby Business & Services

[← Retour au README du projet](../README.md) · [Installation](../docs/installation.md)

## État

Cœur des commandes. Il n'y a **pas encore d'écran**.

| Fait et testé | Pas encore fait |
| --- | --- |
| Tables : comptes, catégories, produits, variantes, zones, points de retrait, commandes, historique, paiements, mouvements de stock | Paniers, codes de réduction, lots, retours, avis et autres tables |
| Calcul du prix de détail, de gros et des frais de livraison | Connexion Firebase dans l'application |
| `CreateOrder` : validation, verrous, doublons, limite, stock | Modification d'une commande |
| `UpdateOrderStatus` et droits par rôle ; `AssignCourier` | Date prévue, tentatives de livraison, encaissements des livreurs |
| `CancelOrder` : annulation et remise en stock une seule fois | Frais retenus à l'annulation (conditions de vente non publiées) |
| `orders:expire` : expiration après 48 h, planifiée toutes les 15 minutes | Alertes, rappel avant expiration, messages au client |
| `RecordPayment` et `Balance` : encaissements, remboursements et soldes | Report entre commandes, reçus, déclarations des livreurs, modèle de retour |
| Refus de démarrer en production avec une variable d'émulateur | Écrans de la boutique et de l'administration |
| Règles Firebase (à la racine du dépôt) | Leurs tests automatisés |

- `CreateOrder` suppose que l'appelant a **déjà vérifié la session et la connexion Google**.
- Les autres services reçoivent l'identifiant de l'auteur **depuis la session**, et relisent eux-mêmes son rôle.
- Les plafonds et les moyens de paiement de `config/shop.php` sont **provisoires**.
- `RecordPayment` **ne déplace aucun argent** : il enregistre ce que l'équipe déclare avoir reçu ou rendu. La réception réelle se vérifie sur le compte ou en main propre.
- L'expiration n'a lieu en production que si la tâche cron `schedule:run` est installée ([guide](../docs/installation.md#tâches-de-fond)). En local : `php artisan orders:expire`.

## Aperçu des écrans

Accueil, catégories, recherche, fiche article, **panier** et **page de livraison** sont visibles avec un **catalogue, des zones et un point de retrait fictifs** ([DemoCatalog](app/Preview/DemoCatalog.php)), sans base de données. Favoris, comparateur, codes de réduction, compte et WhatsApp sont désactivés. Ces pages sont **introuvables hors développement**.

- Le panier ne garde sur l'appareil que les articles et les quantités ; **les prix viennent du serveur**.
- La page de livraison contrôle la saisie avec les mêmes règles que `CreateOrder`, puis montre le message WhatsApp. **Rien n'est enregistré ni envoyé.**
- Les cases « sauvegarder » et « offres » sont affichées mais sans effet. L'acceptation des conditions n'est pas enregistrée : elles ne sont pas rédigées. Les écrans utilisent Blade et Tailwind CSS ; Livewire viendra avec les écrans interactifs.

```powershell
npm install
npm run build
```

Dans l'application Claude, la configuration `gaby-web` de `.claude/launch.json` lance l'aperçu sur http://127.0.0.1:8000. Autrement : `php artisan serve`, avec `SESSION_DRIVER=file` et `CACHE_STORE=array` tant qu'aucune base n'est configurée.

## Préparer

**Sous Windows, avec MySQL 8.4 :** après la configuration du serveur, deux scripts aident à préparer le poste.

| Script | Rôle | Droits |
| --- | --- | --- |
| [securiser-mysql.ps1](../scripts/securiser-mysql.ps1) | Limite MySQL à cet ordinateur et désactive les règles de pare-feu « Port 3306 » et « Port 33060 » | Administrateur |
| [preparer-base.ps1](../scripts/preparer-base.ps1) | Crée `gaby_dev`, `gaby_test` et le compte `gaby_app`, puis écrit `.env` et `.env.testing` | Normal ; MySQL demande le mot de passe `root` |

Ils sont réservés à un poste de **développement**. Le mot de passe de `gaby_app` est écrit en clair dans les fichiers `.env`, ignorés par Git : ne les partagez pas. Relancer `preparer-base.ps1` génère un nouveau mot de passe. Ensuite, lancez `php artisan migrate`.

**Sinon, à la main :**

1. PHP 8.3+ avec `pdo_mysql` et `sodium`, Composer, MySQL.
2. Installer les dépendances avec `composer install`.
3. Copier `.env.example` vers `.env`, renseigner les variables `DB_*`, puis lancer `php artisan key:generate` et `php artisan migrate`.

## Tests

Créer un fichier `.env.testing` (non suivi par Git) à partir de `.env.example`, avec `APP_ENV=testing`, une clé `APP_KEY` et une base dont le nom est `gaby_test`.

**Les tests effacent cette base.** Ils refusent de démarrer sur une base dont le nom ne finit pas par `_test`.

```powershell
php artisan test
```

Les tests de concurrence lancent de vrais processus simultanés ; l'ensemble dure environ quatre minutes.

## Organisation

| Dossier | Contenu |
| --- | --- |
| `app/Domain/Pricing` | Calculs en FCFA |
| `app/Domain/Orders` | Création, statuts, livreur, annulation, expiration |
| `app/Domain/Payments` | Paiements, remboursements et solde |
| `app/Domain/Staff` | Rôles |
| `app/Support` | Protections de démarrage |
| `tests/Unit` | Prix et protection contre les émulateurs |
| `tests/Feature` | Commandes et concurrence, sur MySQL |
