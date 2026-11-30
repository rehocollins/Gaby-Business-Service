# Catégories et sous-catégories

[← Retour au README](../README.md) · [Modèle de données](modele-donnees.md) · [Décisions](decisions.md)

## Sous-catégories facultatives

**Une catégorie peut exister sans aucune sous-catégorie.** On crée des sous-catégories seulement quand elles sont utiles. Les trois niveaux sont un **maximum**, pas une obligation, et chaque branche peut avoir une profondeur différente.

```
Épices                         aucune sous-catégorie : les produits y sont placés directement
Soins de peau                  deux niveaux
└── Savons
Sous-vêtements                 trois niveaux
└── Femmes
    └── Soutiens-gorge
```

Ces exemples sont illustratifs.

- Aucun produit n'est obligé d'être dans une sous-catégorie : il peut être placé directement dans une catégorie de niveau 1.
- Une catégorie sans sous-catégorie affiche directement ses produits, sans étape de navigation supplémentaire.
- L'administration ne crée jamais de sous-catégorie automatiquement.

## Trois niveaux au maximum

```
Sous-vêtements                 niveau 1 : catégorie
└── Femmes                     niveau 2 : sous-catégorie
    └── Soutiens-gorge         niveau 3 : sous-sous-catégorie
```

Cet exemple est illustratif. L'administrateur crée sa propre arborescence.

- Une catégorie de niveau 1 ou 2 peut avoir des sous-catégories ; le niveau 3 est le dernier.
- Un produit peut être placé à **n'importe quel niveau**, y compris dans une catégorie qui a des sous-catégories.
- Un produit peut appartenir à **plusieurs catégories** ([détail](#plusieurs-catégories-et-catégorie-principale)).
- Deux catégories placées au même endroit ne peuvent pas porter le même nom. Le même nom reste possible ailleurs (« Femmes » sous deux catégories différentes).

## Plusieurs catégories et catégorie principale

- Un produit appartient à **au moins une** catégorie, et peut en avoir plusieurs, à n'importe quel niveau.
- L'une d'elles est sa **catégorie principale**, obligatoire. La première choisie est proposée par défaut.
- La catégorie principale détermine le **fil d'Ariane de la fiche produit**, identique quel que soit le chemin suivi ou le lien partagé, ainsi que les produits « Dans la même catégorie ».
- La catégorie principale fait toujours partie des catégories du produit. Pour retirer le produit de celle-ci, il faut d'abord en désigner une autre.
- Un produit présent dans plusieurs catégories d'une même branche n'apparaît **qu'une fois** dans la liste, les résultats et les compteurs.
- Le produit reste unique : même fiche, mêmes prix et même stock partout.

## Dans la boutique

- La navigation descend niveau par niveau, avec un **fil d'Ariane** : Sous-vêtements › Femmes › Soutiens-gorge. Sur téléphone, un bouton de retour remonte d'un niveau.
- La page d'une catégorie montre ses sous-catégories, s'il y en a, et les produits **de toute sa branche**.
- Le filtre par catégorie et la recherche incluent aussi les sous-catégories.
- Une branche sans aucun produit publié est masquée aux clients.

## Dans l'administration

L'arborescence est affichée en retrait, avec le nombre de produits de chaque catégorie. **Toutes les catégories, quel que soit leur niveau, peuvent être modifiées ou supprimées.**

### Créer

L'administrateur saisit le nom et choisit la catégorie parente, ou aucune pour une catégorie de niveau 1. Les catégories de niveau 3 ne sont pas proposées comme parentes.

### Modifier

| Modification | Règle |
| --- | --- |
| Renommer | Le nom doit rester libre parmi les catégories voisines. L'adresse de la page ne change pas, pour que les liens déjà partagés fonctionnent |
| Réordonner | Changer la position parmi les catégories voisines |
| Déplacer | Choisir une autre catégorie parente, ou le niveau 1. Les sous-catégories suivent |

Un déplacement est **refusé** si la destination est la catégorie elle-même ou l'une de ses sous-catégories, ou si la branche dépasserait trois niveaux. Par exemple, une catégorie qui a deux niveaux en dessous d'elle ne peut rester qu'au niveau 1.

### Supprimer

**Catégorie vide** (ni produit ni sous-catégorie) : une confirmation suffit.

**Catégorie avec du contenu :** l'administration demande où le déplacer, puis supprime la catégorie. **Aucun produit ni aucune sous-catégorie n'est supprimé.**

1. Elle affiche le nombre de sous-catégories directes et de produits placés directement dans la catégorie.
2. **Pour les produits :** choisir une autre catégorie, qui **remplace** la catégorie supprimée. La catégorie parente est proposée par défaut. Un produit déjà présent à destination n'y est pas ajouté deux fois. Ses autres catégories sont conservées. Si la catégorie supprimée était sa principale, la destination le devient.
3. **Pour les sous-catégories directes :** choisir une nouvelle parente, ou le niveau 1. Elles gardent leurs propres sous-catégories et produits. La parente actuelle de la catégorie supprimée (ou le niveau 1) est proposée par défaut.
4. L'administrateur voit le résumé et confirme.

- Les destinations impossibles ne sont pas proposées : la catégorie supprimée, sa branche, et celles qui feraient dépasser trois niveaux.
- Si un nom existe déjà à destination, la suppression est refusée : renommer d'abord l'une des deux catégories. Il n'y a pas de fusion automatique.
- S'il n'existe aucune autre catégorie pour recevoir les produits, il faut d'abord en créer une.
- Les produits masqués (supprimés auparavant) sont déplacés eux aussi, même s'ils n'apparaissent plus dans la boutique.
- Un produit déplacé garde son état : publié ou non.
- Les anciennes commandes ne changent pas.
- Le lien de la catégorie supprimée affiche une page introuvable, avec un retour vers la boutique.

## Règles côté serveur

Le service Laravel `ManageCategory` gère la création, la modification et la suppression :

- réservé aux administrateurs, avec une vérification à chaque action ;
- il revérifie les niveaux, l'absence de boucle, les noms et les destinations ;
- les déplacements et la suppression se font dans **une seule transaction** : tout réussit ou rien ne change ;
- les modifications de l'arborescence sont traitées une à la fois (verrouillage des catégories), pour que deux actions simultanées ne créent ni boucle ni quatrième niveau ;
- l'enregistrement d'un produit passe par le même verrou et vérifie que ses catégories existent encore et que la principale en fait partie ;
- après un changement, le cache est vidé et le signal du catalogue est envoyé.

La suppression d'une catégorie est définitive. La confirmation l'indique clairement.

## Tests à réussir

- [ ] Une catégorie sans sous-catégorie reçoit des produits et les affiche directement
- [ ] Un produit placé dans une catégorie qui a des sous-catégories reste visible sur sa page
- [ ] Création jusqu'au niveau 3 ; un quatrième niveau est refusé, y compris par un déplacement
- [ ] Une catégorie ne peut pas être placée dans sa propre branche
- [ ] Deux noms identiques au même endroit sont refusés, y compris au niveau 1
- [ ] Produit dans plusieurs catégories : affiché une seule fois par liste, compteurs corrects
- [ ] Fil d'Ariane toujours issu de la catégorie principale ; produit sans principale refusé
- [ ] Suppression d'une catégorie principale ou secondaire : aucun produit sans catégorie, aucun lien en double
- [ ] Renommer garde le lien de la page
- [ ] Suppression d'une catégorie vide, à chacun des trois niveaux
- [ ] Suppression avec produits et sous-catégories : tout est déplacé, rien n'est perdu
- [ ] Produits masqués également déplacés
- [ ] Échec au milieu de la suppression : aucun changement partiel
- [ ] Deux déplacements simultanés ne créent ni boucle ni quatrième niveau
- [ ] La page, le filtre et la recherche d'une catégorie incluent ses sous-catégories
- [ ] Un non-administrateur ne peut rien modifier
