# Présentation des produits et fiche article

[← Retour au README](../README.md) · [Modèle de données](modele-donnees.md) · [Décisions](decisions.md)

La disposition s'inspire de celle d'une fiche article et des carrousels de produits d'Alibaba, d'après des captures d'écran sur ordinateur. **On reprend la structure, pas la marque, les images, les textes ni les promesses.** Les couleurs et la police sont celles de Gaby.

**Non observés :** la page de résultats de recherche, le panneau de choix des quantités et la version sur téléphone. Les parties correspondantes sont des **propositions**.

## En-tête commun

| Ligne | Contenu, de gauche à droite |
| --- | --- |
| 1 | Logo Gaby, **grande barre de recherche** avec bouton « Rechercher », « Livraison : Yaoundé », panier, WhatsApp, mes commandes, compte |
| 2 | « Toutes les catégories » (menu sur [trois niveaux](categories.md)), favoris, achat à la demande, aide |

L'en-tête reste visible quand on fait défiler la page. Il n'y a pas de choix de langue ni de devise : la boutique est en français et en FCFA. Sur téléphone : logo, panier et compte, puis la recherche sur toute la largeur.

## Carte produit

La même carte est utilisée partout : accueil, catégories, recherche et carrousels.

```
┌──────────────────┐
│ ♡                │
│   photo carrée   │  fond gris clair, coins arrondis
│                  │
└──────────────────┘
Nom du produit sur deux
lignes au maximum…
33 000 FCFA                  prix en gras, ou fourchette « 33 000 – 36 000 FCFA »
Gros : dès 12 à 30 000 FCFA  si un prix de gros existe
★ 4,5 (8 avis)               seulement s'il y a des avis publiés
☐ Comparer
```

- La carte entière ouvre la fiche ; le cœur et « Comparer » agissent séparément.
- La fourchette couvre les prix de détail des variantes actives. Avec des prix de gros différents, la carte affiche « Gros : à partir de … FCFA ».
- Un produit épuisé affiche « Rupture de stock ».
- Pas de « MOQ » : la vente au détail commence à **une unité**. Le seuil affiché concerne seulement le prix de gros.

## Listes de produits (proposition)

| Écran | Disposition |
| --- | --- |
| Grand écran | Filtres à gauche, grille de 4 à 5 cartes par ligne |
| Tablette | 3 cartes par ligne, filtres repliables |
| Téléphone | 2 cartes par ligne, boutons « Filtrer » et « Trier » |

Au-dessus de la grille : fil d'Ariane, sous-catégories s'il y en a, nombre de résultats et tri. Les résultats sont paginés. Les carrousels défilent avec des flèches sur ordinateur et au doigt sur téléphone.

## Fiche article sur ordinateur

Fil d'Ariane en haut, puis **trois colonnes** :

```
┌────────────────────────────┬─────────────────────────┬──────────────────┐
│ Miniatures │ Grande photo  │ Nom du produit          │ Livraison        │
│ verticales │ ♡        >    │ Note et avis            │ Paiement         │
│            │     Comparer  │ ─────                   │ Retours          │
│            │ Photos | Vidéo│ Prix détail et gros     │ ───              │
│                            │ ─────                   │ [Ajouter au      │
│ Bloc vendeur Gaby          │ Options (couleur, …)    │  panier]         │
│                            │ ─────                   │ [Discuter sur    │
│                            │ Caractéristiques clés   │  WhatsApp]       │
└────────────────────────────┴─────────────────────────┴──────────────────┘
```

La colonne de droite **reste visible** pendant le défilement du haut de la fiche, avec ses deux boutons toujours accessibles.

### Galerie (colonne gauche)

- Miniatures verticales, avec une flèche pour voir les suivantes.
- Grande photo avec flèches, agrandissement au clic.
- Sur la photo : cœur **Favoris** et bouton **Comparer**.
- Sous la photo : onglets **Photos** et **Vidéo** ; l'onglet Vidéo n'apparaît que si le produit en a une.
- Choisir une couleur affiche sa photo.
- **Bloc vendeur :** « Vendu par Gaby Business & Services · Yaoundé » et un lien de contact. Aucun badge « vérifié », ancienneté ou classement qui ne serait pas prouvé.

### Informations (colonne centrale)

1. **Nom**, puis la note moyenne et le nombre d'avis, ou « Aucun avis pour l'instant ».
2. **Prix** en grand : prix de détail de la variante choisie, ou fourchette avant le choix. En dessous : « Prix de gros : 30 000 FCFA dès 12 unités ».
3. **Options :** le nom de l'option suivi de la valeur choisie (« Couleur : Noir »). Les couleurs sont des vignettes avec photo, les autres valeurs des boutons. Une combinaison inexistante ou épuisée est grisée.
4. **Stock disponible** de la variante choisie.
5. Bouton **Choisir les options et la quantité**.
6. **Achat à la demande :** un encadré avec un bouton WhatsApp, à la place du bloc de personnalisation d'un fabricant.
7. **Caractéristiques clés :** une grille de 3 colonnes, six au maximum (nom en petit, valeur en gras).

Les prix de cette page sont des exemples.

### Choix des options et des quantités (proposition)

Le bouton ouvre un panneau sur le côté (sur téléphone, depuis le bas) :

- le client choisit les options, puis la quantité de **chaque variante** voulue ;
- chaque ligne affiche le stock, le prix unitaire appliqué et son total ;
- le prix de gros se calcule **par variante** : une indication précise combien d'unités il manque ; des variantes différentes ne s'additionnent pas ;
- en bas : nombre d'articles, sous-total et **Ajouter au panier**.

### Panneau de droite

| Bloc | Contenu |
| --- | --- |
| Livraison | « À Yaoundé, tarif selon la zone », lien « Voir les zones et tarifs », retrait en boutique s'il est disponible |
| Paiement | Moyens réellement acceptés (**à confirmer**) et « Aucun paiement n'est effectué sur ce site » |
| Retours et remboursement | Résumé des conditions de Gaby (**à définir**) et lien complet |
| Bouton principal | **Ajouter au panier** ; désactivé si rien n'est disponible. Si plusieurs options existent et qu'aucune variante n'est choisie, il ouvre le panneau de choix |
| Bouton secondaire | **Discuter sur WhatsApp**, avec un message prérempli contenant le nom et le lien du produit |

## Bas de la fiche

Dans cet ordre :

1. **Dans la même catégorie :** carrousel de cartes.
2. **Onglets**, qui restent accessibles pendant le défilement de leur contenu :

| Onglet | Contenu |
| --- | --- |
| Caractéristiques | Tableau « nom / valeur », deux paires par ligne sur ordinateur, une sur téléphone |
| Avis | Note moyenne, répartition par étoiles et commentaires |
| Vendeur | Présentation de Gaby, contact, livraison et retrait |
| Description | Texte et images de description |

3. **Fréquemment achetés ensemble :** carrousel.
4. **Populaires chez Gaby :** carrousel.
5. **Recherches similaires :** pastilles cliquables.

| Section | Origine des produits |
| --- | --- |
| Dans la même catégorie | Produits publiés appartenant à la [catégorie principale](categories.md#plusieurs-catégories-et-catégorie-principale) |
| Fréquemment achetés ensemble | Au début, produits associés choisis par l'administrateur ; plus tard, calcul à partir des commandes livrées, quand elles sont assez nombreuses |
| Populaires chez Gaby | Au début, produits mis en avant ; ensuite, les plus vendus dans les commandes livrées. Le titre « Populaires » ne s'emploie que dans ce second cas, sinon « Notre sélection » |
| Recherches similaires | Mots-clés du produit saisis par l'administrateur et catégories voisines |

Une section sans résultat est masquée.

## Pied de page et boutons flottants

- **Colonnes :** À propos de Gaby · Commandes et livraison · Gros et achat à la demande · Aide et conditions · Nous suivre.
- Moyens de paiement acceptés seulement, sans logos de moyens ou de certifications non utilisés.
- Un bouton **Installer l'application** (PWA) remplace les badges des magasins d'applications.
- En bas à droite : **WhatsApp** et **retour en haut**, sans cacher les boutons d'achat.

## Fiche article sur téléphone (proposition)

Une seule colonne : galerie à faire glisser, nom et note, prix, options, caractéristiques clés, livraison, paiement et retours, vendeur, puis le bas de la fiche. **Une barre fixe en bas** garde « WhatsApp » et « Ajouter au panier ». Les onglets défilent horizontalement.

## Fonctions incluses dans la V1

Les quatre fonctions sont dans la V1. Sont **confirmés** : les avis réservés aux acheteurs livrés et modérés avant publication, les limites de la vidéo et les 4 produits du comparateur. Les autres détails sont des **propositions**.

### Avis clients

- Seul un client ayant une **commande livrée** contenant le produit peut donner un avis.
- Un avis par client et par produit : une note de 1 à 5 et un commentaire facultatif, sans photo en V1.
- Chaque avis est **modéré avant publication**. Modifié, il repasse en modération.
- L'administrateur publie, refuse ou masque, avec un motif ; **il ne modifie jamais le texte**. Un avis négatif n'est pas refusé pour ce seul motif.
- Affichage : prénom et initiale du nom, date, mention « Achat vérifié ». Le formulaire prévient le client de ce qui sera visible.
- La note moyenne ne compte que les avis publiés. Aucun avis n'est inventé ni importé.

### Favoris

- Le cœur demande la connexion Google à un visiteur.
- La page **Mes favoris** retrouve les produits sur tous les appareils du client.
- Un produit dépublié y apparaît comme indisponible, sans ses détails, et peut être retiré.

### Vidéo produit

- Une vidéo par produit, au format MP4 (H.264), avec une image d'aperçu.
- Limites : **30 Mo et 60 secondes**. La V1 ne convertit pas les vidéos : l'administrateur fournit un fichier compatible.
- Pas de lecture ni de téléchargement automatiques : la vidéo se charge quand le client appuie sur lecture, avec son poids affiché.

### Comparateur

- Jusqu'à **4 produits**, gardés sur l'appareil, sans compte.
- Une barre en bas montre la sélection et le bouton **Comparer** (à partir de 2 produits).
- Tableau : photo, nom, prix de détail, prix de gros et seuil, disponibilité, note et caractéristiques. Une valeur absente affiche « — » ; les différences sont mises en évidence.
- Comparer des produits de catégories différentes reste possible, avec un avertissement.
- Sur téléphone, deux produits sont visibles à la fois ; les autres se font défiler.

## Ce qui est adapté ou écarté

| Élément d'Alibaba | Chez Gaby |
| --- | --- |
| Quantité minimale de commande (MOQ) | Vente dès une unité ; seuil pour le prix de gros seulement |
| « Envoyer demande » et « Discuter ici » | « Ajouter au panier » et « Discuter sur WhatsApp » |
| Frais d'expédition à négocier | Tarif fixé par zone à Yaoundé |
| Protection des commandes, paiements sécurisés et logos | Moyens de paiement et conditions réels de Gaby, sans promesse non assurée |
| Profil et vérification du fournisseur | Bloc vendeur Gaby, sans badge non prouvé |
| Capacité de personnalisation | Encadré « Achat à la demande » |
| Dropshipping, fabricants, vendre sur la plateforme | Écartés : un seul vendeur |
| Messagerie intégrée | WhatsApp |
| Recherche par image | Hors V1 : demanderait un service spécialisé |
| Pays de livraison, langue et devise | Yaoundé, français, FCFA |

## Tests à réussir

- [ ] Cartes : prix unique, fourchette, prix de gros, rupture, avec et sans avis
- [ ] Choix d'options : bonne photo, bon prix et bon stock ; combinaison impossible refusée aussi par le serveur
- [ ] Plusieurs variantes ajoutées en une fois ; prix de gros calculé séparément
- [ ] Boutons d'achat toujours accessibles, sur ordinateur et petit téléphone
- [ ] Avis refusé sans commande livrée ; un seul par produit ; invisible avant modération ; moyenne correcte
- [ ] Favoris : invisibles pour les autres clients ; produit dépublié sans fuite d'informations
- [ ] Vidéo : format ou taille non conformes refusés ; aucun chargement avant lecture
- [ ] Comparateur : cinquième produit refusé ; produit dépublié retiré
- [ ] Sections vides masquées ; page utilisable sur une connexion lente
