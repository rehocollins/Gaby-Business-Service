# Sécurité et conformité

[← Retour au README](../README.md) · [Modèle de données](modele-donnees.md)

## Droits d'accès

| Données | Lecture | Écriture directe depuis l'application |
| --- | --- | --- |
| Produits publiés, et variantes de ces produits | Publique | Administrateur, hors champs serveur |
| Produits non publiés et leurs variantes | Administrateur | Administrateur, hors champs serveur |
| Catégories, quartiers, `settings/store` | Publique | Administrateur |
| `admins/{uid}` | L'intéressé | Personne |
| `orders` | Le client pour les siennes ; l'administrateur pour toutes | Personne |
| `orders/{id}/history`, `orders/{id}/payments`, `stockMovements` | Administrateur | Personne |
| `carts/{userId}` | Le client concerné | Le client concerné |
| `deviceTokens`, `counters` | Personne | Personne |

- Les **champs serveur** (`stock`, `priceFrom`, `inStock`, `notifiedAt`, `amountPaid`) ne sont jamais écrits depuis les applications. Une variante est créée avec un stock à 0.
- Un administrateur est un utilisateur présent dans `admins` avec `active: true`. Une connexion sociale ne donne jamais ce rôle automatiquement.
- Les commandes, les paiements et le stock changent uniquement par les Cloud Functions. Le SDK Admin contourne les règles : **chaque fonction vérifie elle-même l'identité, le rôle et les données.**

## Validation des saisies

Les règles et les fonctions contrôlent aussi les saisies de l'administrateur :

- prix et quantités entiers, positifs ou nuls selon le champ ;
- prix de gros inférieur ou égal au prix de détail, avec un seuil d'au moins 2 ;
- longueurs de texte limitées, champs inconnus refusés ;
- type et taille des images contrôlés par les règles Storage ; envoi réservé aux administrateurs.

Les textes saisis par les clients sont affichés comme du texte, jamais interprétés comme du code.

## Commandes et abus

- `createOrder` n'accepte que les comptes **connectés avec Google** : ni visiteurs, ni comptes anonymes, ni comptes créés par e-mail.
- `userId` vient du jeton d'authentification, jamais des données envoyées.
- Maximum 3 commandes en attente par client ; expiration après 48 h sans confirmation ni paiement.
- Numéros d'encaissement communiqués uniquement par l'entreprise ; informer les clients du risque de faux messages demandant un paiement.
- Quantité et nombre de lignes plafonnés par commande (valeurs à définir).
- **Firebase App Check** sur les fonctions appelées par l'application, Firestore et Storage ; l'activer d'abord en observation, puis en blocage. Le web et Android ont chacun leur fournisseur (Play Integrity pour Android). Un APK partagé hors du Play Store peut être refusé selon la configuration : le vérifier avant les essais.

Ces mesures freinent les abus sans les supprimer : plusieurs comptes peuvent encore bloquer du stock. L'administrateur surveille les commandes en attente.

## Accès et secrets

- Validation en deux étapes sur les comptes Google qui gèrent Firebase.
- Mot de passe fort et unique pour chaque administrateur ; aucun compte partagé.
- Retrait immédiat des accès devenus inutiles.
- Aucun mot de passe ni clé privée dans le dépôt : `.env.local` et les clés privées sont exclus par `.gitignore`.
- Les variables `VITE_*` sont **visibles dans le site publié** : n'y mettre aucun secret.
- HTTPS en production (inclus avec Firebase Hosting).
- La clé de signature Android et ses mots de passe restent hors du dépôt, avec une sauvegarde protégée.
- Ne pas écrire les noms, téléphones ou repères des clients dans les journaux.

## Données personnelles

La plateforme collecte le nom, le téléphone, le point de repère, les commandes et l'identité du compte Google.

- Collecter uniquement le nécessaire et expliquer pourquoi.
- Publier une politique de confidentialité avant la mise en ligne.
- Fixer des durées de conservation.
- Permettre la **suppression du compte** depuis la boutique web et l'application mobile. `deleteAccount` est refusée tant qu'une commande est en cours ou qu'un solde reste à payer ou à rembourser ; elle supprime le compte, le panier et les jetons, puis anonymise les données personnelles des commandes et de leur historique, sauf obligation de conservation.

## À vérifier avant le lancement

À faire valider par une personne compétente ; ce document n'est pas un avis juridique.

- [ ] Obligations camerounaises sur les données personnelles et les transferts vers un service hébergé à l'étranger
- [ ] Conditions de vente, informations sur le vendeur et obligations du commerce en ligne
- [ ] Paiement d'avance : conditions d'annulation, délais et modalités de remboursement, reçus
- [ ] Retours et échanges, en particulier pour les sous-vêtements et les cosmétiques
- [ ] Règles applicables aux produits alimentaires (Gaby Spices) et cosmétiques : étiquetage, composition, dates, autorisations
- [ ] Règles en vigueur du Play Store : confidentialité, déclaration des données, suppression de compte (dans l'application et par une page web) et phase de test éventuellement exigée avant publication. **À vérifier tôt**, car elles peuvent retarder la V1
