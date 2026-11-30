# Application Laravel — Gaby Business & Services

[← Retour au README du projet](../README.md) · [Installation](../docs/installation.md)

## État

Première brique du back-end. Il n'y a **pas encore d'écran**.

| Fait et testé | Pas encore fait |
| --- | --- |
| Tables : comptes, catégories, produits, variantes, zones, points de retrait, commandes, mouvements de stock | Paniers, paiements, codes de réduction, lots, retours, avis et autres tables |
| Calcul du prix de détail, de gros et des frais de livraison | Connexion Firebase dans l'application |
| `CreateOrder` : validation, verrous, doublons, limite, stock | Confirmation, annulation, expiration, paiements |
| Refus de démarrer en production avec une variable d'émulateur | Écrans de la boutique et de l'administration |
| Règles Firebase (à la racine du dépôt) | Leurs tests automatisés |

`CreateOrder` suppose que l'appelant a **déjà vérifié la session et la connexion Google**. Les plafonds de lignes et de quantités de `config/shop.php` sont **provisoires**.

## Préparer

1. PHP 8.3+ avec `pdo_mysql` et `sodium`, Composer, MySQL.
2. Installer les dépendances avec `composer install`.
3. Copier `.env.example` vers `.env`, renseigner les variables `DB_*`, puis lancer `php artisan key:generate` et `php artisan migrate`.

## Tests

Créer un fichier `.env.testing` (non suivi par Git) à partir de `.env.example`, avec `APP_ENV=testing`, une clé `APP_KEY` et une base dont le nom est `gaby_test`.

**Les tests effacent cette base.** Ils refusent de démarrer sur une base dont le nom ne finit pas par `_test`.

```powershell
php artisan test
```

Les tests de concurrence lancent de vrais processus simultanés et durent environ une minute.

## Organisation

| Dossier | Contenu |
| --- | --- |
| `app/Domain/Pricing` | Calculs en FCFA |
| `app/Domain/Orders` | Création de commande |
| `app/Support` | Protections de démarrage |
| `tests/Unit` | Prix et protection contre les émulateurs |
| `tests/Feature` | Commandes et concurrence, sur MySQL |
