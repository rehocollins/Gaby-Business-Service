# Commandes et panier

[← Retour au README](../README.md) · [Décisions](decisions.md)

## Parcours client

Le parcours est le même dans le navigateur et dans la PWA installée. Une connexion Internet est nécessaire pour commander.

1. Sur la fiche produit, le client choisit une variante et une quantité, puis ajoute au panier.
2. Le compteur du panier se met à jour immédiatement.
3. Dans le panier, il modifie les quantités, retire un article ou vide le panier.
4. La connexion Google est **facultative** : il peut commander sans compte.
5. Sur la [page de livraison](page-livraison.md), il saisit son contact, choisit la **livraison à domicile** ou le **retrait en boutique**, ses coordonnées, le paiement et l'adresse de facturation. Il peut appliquer un code de réduction.
6. Il vérifie le récapitulatif et valide.
7. La commande est enregistrée et le panier vidé.
8. La page de confirmation affiche le numéro de commande, la date limite de confirmation et le bouton **Envoyer sur WhatsApp**.

WhatsApp s'ouvre **sur une action du client** : une ouverture automatique après l'enregistrement risque d'être bloquée par le navigateur. La page permet aussi de copier le récapitulatif et le numéro si WhatsApp ne s'ouvre pas. Le bouton reste disponible dans l'historique. La plateforme ne peut pas savoir si le message a réellement été envoyé : l'administrateur surveille donc les commandes en attente dans l'administration, même sans message.

## Commande sans compte

- Un **repère secret**, gardé dans la session du navigateur, remplace le compte pour ne créer qu'une commande en cas de double envoi.
- La page de confirmation n'est visible **que dans ce navigateur, pendant 48 h** : un téléphone est parfois partagé. Le client note son numéro de commande.
- La commande n'est pas rattachée plus tard à un compte : un numéro ou un e-mail saisi n'est pas vérifié.
- L'écran de l'équipe signale une commande sans compte en attente : **vérifier avec le client avant de confirmer**.

## Expédition hors de Yaoundé

- Les destinations se créent dans **Équipe > Livraison**. Sans destination proposée, le choix n'apparaît pas.
- Une destination peut demander au client d'**écrire sa ville** ; sinon la ville est le nom de la destination, fixé par le serveur.
- Le serveur refuse un tarif de Yaoundé pour une expédition, et l'inverse.
- **Paiement d'avance seulement.** La commande ne passe à « expédiée » qu'**entièrement payée** ; aucun livreur n'est demandé. États : confirmée, expédiée, livrée.
- Comme les autres, une commande sans confirmation ni paiement expire après 48 h.

## Règles de calcul

| Règle | Détail |
| --- | --- |
| Prix unitaire | Prix de gros si la quantité de la variante atteint `min_wholesale_qty`, sinon prix de détail ; les variantes ne s'additionnent pas |
| Sous-total | Somme de `prix unitaire × quantité` pour chaque ligne |
| Économie gros | Différence avec le prix de détail, affichée au client |
| Réduction | Selon le code appliqué ([règles](#codes-de-réduction)) ; zéro sans code |
| Livraison | Tarif de la zone ; gratuite si le sous-total **avant réduction** atteint `free_above` ; jamais gratuite si ce champ est vide. Toujours gratuite pour un retrait |
| Total | Sous-total − réduction + livraison |
| Montants | Nombres entiers en FCFA |

Exemple : poivre de Penja, détail 2 500 FCFA, gros 2 000 FCFA dès 12 unités.

| Quantité | Prix unitaire | Total | Économie |
| --- | --- | --- | --- |
| 5 | 2 500 | 12 500 | 0 |
| 12 | 2 000 | 24 000 | 6 000 |

## Codes de réduction

Le cumul avec le prix de gros est **confirmé** ; les autres règles sont **proposées** ([état des décisions](decisions.md#détails-encore-proposés)).

- Un seul code par commande, d'un montant fixe ou d'un pourcentage.
- Il réduit les articles, jamais la livraison, et ne dépasse pas le sous-total. Il se cumule avec le prix de gros.
- Un pourcentage est arrondi au franc inférieur.
- Il peut avoir des dates de validité, un sous-total minimum, un nombre total d'utilisations et une limite par client.
- Le serveur le revérifie à la validation. L'utilisation est comptée dans la transaction de la commande et libérée **une seule fois** en cas d'annulation ou d'expiration.
- La commande fige les conditions du code. Lors d'une modification, la réduction est recalculée avec ces conditions ; si le minimum n'est plus atteint, elle est retirée, avec l'accord du client.

## Panier

- Il est ouvert à tout visiteur et contient des couples produit/variante avec leur quantité.
- Visiteur non connecté : panier gardé sur l'appareil (`localStorage`).
- Client connecté : panier enregistré en base SQL et retrouvé sur ses appareils.
- **Fusion à la connexion :** pour une même variante, on garde la **plus grande** des deux quantités, dans la limite du stock. Répéter la fusion ne gonfle donc pas le panier. Le panier local est vidé après un enregistrement réussi.
- La quantité est plafonnée au stock disponible, avec un message clair.
- Les montants affichés sont une **estimation** : le serveur recalcule tout.

## Validation par `CreateOrder`

Le navigateur envoie un identifiant de demande (`request_id`), les articles, le mode de réception, la zone ou le point de retrait, le contact, les coordonnées, l'adresse de facturation, le choix de paiement, les cases cochées, le code de réduction, la note et le total affiché (`expected_total`).

Dans une seule transaction SQL, avec [verrouillage des lignes](modele-donnees.md#transactions-et-concurrence), le service Laravel :

1. **verrouille la ligne du client, avant toute autre lecture** ([pourquoi](modele-donnees.md#transactions-et-concurrence)) ; sans compte, il prend avant la transaction un **verrou sur le numéro WhatsApp** ;
2. vérifie si cette demande a déjà créé une commande ; si oui, il renvoie la même, sans rien déduire de nouveau ;
3. vérifie la limite de 3 commandes en attente, par compte, ou par numéro WhatsApp sans compte (« 699… » et « +237 699… » comptent pour le même numéro) ;
4. contrôle la publication, les variantes, les quantités et le stock ;
5. contrôle la zone ou le point de retrait, le choix de paiement et le code de réduction ;
6. recalcule tous les prix ;
7. crée la commande, attribue son numéro, décrémente le stock, enregistre les mouvements et l'utilisation du code.

Le navigateur réutilise le même `request_id` lors d'une nouvelle tentative (double clic, coupure réseau). Il le conserve sur l'appareil jusqu'à la réponse du serveur, pour qu'une fermeture de la page ne provoque pas de doublon. Si le contenu de la demande change, il en génère un nouveau.

**Si un prix, le stock ou un article a changé**, ou si le total diffère de `expected_total`, aucune commande n'est créée. Le client voit les changements, ajuste son panier et valide de nouveau. **Aucun article n'est retiré sans son accord.**

## Statuts

| Statut | Passages autorisés | Qui |
| --- | --- | --- |
| `pending` (en attente) | `confirmed` | Administrateur |
| | `cancelled` | Administrateur ou expiration automatique |
| `confirmed` (confirmée) | `delivering` (livraison uniquement), `ready` (retrait uniquement), `cancelled` | Administrateur |
| `delivering` (en livraison) | `delivered` | Administrateur |
| | `cancelled`, après le retour de la marchandise | Administrateur |
| `ready` (prête au retrait) | `delivered`, ou `cancelled` si elle n'est pas retirée | Administrateur |
| `delivered` (livrée ou retirée) | Aucun | |
| `cancelled` (annulée) | Aucun | |

Tout autre passage est refusé par le serveur. Qui peut agir dépend du [rôle](administration.md#rôles-du-personnel). Le passage à « en livraison » demande un [livreur attribué](livraisons.md). Après la livraison, la commande garde son statut et les [retours](retours.md) sont suivis séparément.

## Expiration et annulation

- Une tâche planifiée annule les commandes restées `pending` **et sans paiement enregistré** au-delà de **48 h**, avec le motif `expired`. Elle revérifie ces deux conditions dans la transaction.
- `CancelOrder` et l'expiration utilisent la même logique : dans une transaction, vérifier que le passage est autorisé, annuler et rétablir le stock. **Le stock n'est rétabli qu'une seule fois.**
- Si la confirmation et l'expiration arrivent en même temps, la première transaction validée l'emporte.
- Le client voit qu'une commande a expiré et peut en passer une nouvelle.
- Il demande une annulation sur WhatsApp ; un administrateur l'effectue.
- Si la marchandise revenue est abîmée, une correction de stock la retire après l'annulation.
- Pour annuler une commande « en livraison », la personne doit **attester que la marchandise est revenue**.
- Toute annulation par le personnel demande un **motif**, conservé dans l'historique.
- Le passage à « en livraison » exige un livreur **actif**. L'attribution concerne une commande confirmée ou en livraison.

## Modification d'une commande

Après accord du client, un administrateur peut modifier une commande `pending` ou `confirmed` avec `UpdateOrder` : quantité, remplacement, coordonnées, zone, mode de réception ou point de retrait.

- Les lignes conservées gardent leurs conditions figées (prix de détail, prix de gros, seuil).
- Un article ajouté ou une autre variante prend le prix actuel.
- La livraison garde ses conditions figées, sauf changement de zone ou de mode de réception.
- Le total et le stock sont recalculés dans la même transaction.
- L'historique conserve l'auteur, la date, le motif, l'ancienne et la nouvelle version.
- La modification ne relance pas le délai d'expiration.

## Paiements

Le client paie **avant la livraison ou à la réception**, hors de la plateforme. Aucune donnée bancaire ni code de paiement n'y est saisi.

- La commande conserve `amount_paid` : les encaissements moins les remboursements.
- **Solde** = montant dû − `amount_paid`. Le montant dû est `total` − `returned_amount` ; pour une commande annulée, c'est `cancellation_fee`, zéro par défaut ([détail](retours.md#montant-dû-et-solde)).
- Solde positif : reste à payer. Solde nul avec un montant dû : payée. Solde négatif : à rembourser.
- Un administrateur enregistre chaque encaissement ou remboursement avec `RecordPayment` : montant, moyen, référence. Une répétition de la même demande n'est comptée qu'une fois, et `amount_paid` ne devient jamais négatif.
- Un paiement peut être enregistré quel que soit le statut, y compris s'il arrive après une annulation : il apparaît alors comme montant à rembourser.
- Vérifier la réception réelle de l'argent sur le compte ou en main propre : **une capture d'écran envoyée par le client ne suffit pas**.
- Marquer une commande « livrée » ne la marque pas « payée ». L'administration signale les commandes livrées avec un solde restant.
- L'annulation ou la modification d'une commande ne rembourse rien automatiquement. Le montant à rembourser reste signalé jusqu'à son enregistrement.
- Un paiement d'avance n'est demandé **qu'après confirmation** de la commande.

### Choix retenus dans le code, à valider

- Moyens **provisoires** : espèces, Orange Money et MTN MoMo. La **référence est obligatoire pour les deux moyens Mobile Money** et facultative pour les espèces.
- Un même identifiant de demande réutilisé avec un autre montant, moyen ou référence est **refusé**, au lieu d'être ignoré en silence.
- Une commande dont tous les paiements ont été annulés par des remboursements (montant net nul) est de nouveau **« sans paiement »** : si elle est encore en attente et que son échéance est passée, elle peut expirer.
- Un montant est plafonné à 100 000 000 FCFA par écriture, comme garde-fou provisoire contre les fautes de frappe.
- Les écritures ne sont ni modifiées ni supprimées : une erreur se corrige par une écriture inverse.

## Stock en ligne

Le stock en ligne est une **réserve séparée du magasin**. Les ventes en magasin ne sont pas saisies dans la plateforme et ne doivent pas être prélevées sur cette réserve. Il faut la ranger ou l'étiqueter à part.

- **Ajout :** des articles entrent dans la réserve.
- **Retrait :** des articles disponibles repartent au magasin ; ce retrait est saisi **avant** de les déplacer.
- **Correction :** casse, perte ou écart d'inventaire.

Toute variation passe par un service Laravel et crée un mouvement : commande, annulation, retour, ajout, retrait, correction ou péremption. Certains produits sont en plus suivis [par lot](lots-peremption.md). Le stock affiché est la quantité encore disponible : les articles des commandes en cours en sont déjà déduits et restent mis de côté. Il ne devient jamais négatif. En cas d'écart, l'administrateur corrige la réserve puis traite les commandes concernées.

## Message WhatsApp

Il est généré à partir de la commande enregistrée.

```
Bonjour, je souhaite commander chez Gaby Business & Services :
- 12 × Poivre de Penja 100 g (2 000 FCFA) = 24 000 FCFA
- 2 × Savon au karité (1 500 FCFA) = 3 000 FCFA
Livraison à domicile (Yaoundé, Bastos) : 1 000 FCFA
Total : 28 000 FCFA
Paiement : à la livraison
Commande n° GBS-000123
```

Pour un retrait, la ligne de livraison devient « Retrait en boutique : [nom du point] — gratuit ». Une réduction ajoute une ligne avant la livraison. Le message ne reprend ni l'adresse de facturation ni le second numéro.

L'administrateur retrouve la commande par son numéro et **se fie aux données enregistrées**. Après une modification, le bouton reprend la nouvelle version. Les prix et tarifs de cet exemple sont fictifs.
