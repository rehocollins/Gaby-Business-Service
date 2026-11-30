# Juste après la V1

[← Retour au README](../README.md) · [Décisions](decisions.md)

Ces fonctions sont **voulues**, mais placées après le premier lancement pour ne pas le retarder (**classement proposé**). Les descriptions sont des points de départ, à préciser avant leur développement.

| Fonction | Ce qu'elle fera | Points de vigilance |
| --- | --- | --- |
| **Prix d'achat et marges** | Coût par variante ou par lot, marge par produit et par commande | Visible du seul propriétaire, jamais envoyé à la boutique ni aux exports courants. Le coût est figé à la vente : les ventes antérieures n'auront pas de marge fiable |
| **Fournisseurs** | Fiches fournisseurs, réceptions de stock rattachées, historique des coûts | Données réservées au personnel autorisé |
| **Export comptable** | Commandes, paiements, remboursements et retours sur une période, en CSV ou Excel | Distinguer reports et encaissements ; neutraliser les formules dans les cellules ; format à valider avec la personne chargée de la comptabilité |
| **Prix promotionnels** | Prix temporaire avec ancien prix barré, dates de début et de fin | L'ancien prix doit avoir été réellement pratiqué ; règles à vérifier. Le client paie le plus bas entre le prix promotionnel et le prix de gros s'il y a droit ; cumul avec les codes à décider |
| **Commander à nouveau** | Remet les articles d'une commande dans le panier | Prix et stock **actuels** ; signaler les articles indisponibles |
| **Référencement** | Plan du site, titres et descriptions, données structurées des produits | Pages privées non indexées ; informations structurées identiques à ce qui est affiché |
| **Version anglaise** | Interface et contenus en français et en anglais | Traduire aussi produits, pages, messages et documents. **Dès la V1**, garder les textes de l'interface dans les fichiers de langue de Laravel |

L'ordre sera décidé après l'essai, selon les besoins observés. Les prix d'achat gagnent à arriver tôt si le suivi des marges est important.
