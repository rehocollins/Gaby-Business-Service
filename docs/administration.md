# Administration : équipe, alertes et contenus

[← Retour au README](../README.md) · [Sécurité](securite.md) · [Décisions](decisions.md)

Les rôles, les canaux d’alerte, le suivi par WhatsApp et l’import des lignes valides sont **confirmés** ([décisions](decisions.md)) ; les autres détails sont des propositions.

## Rôles du personnel

Chaque personne a son propre compte (e-mail et mot de passe) et **un seul rôle**.

| Action | Propriétaire | Gérant | Préparateur-vendeur | Livreur |
| --- | :---: | :---: | :---: | :---: |
| Gérer le personnel et les rôles (inviter par e-mail, changer ou retirer) | ✅ | — | — | — |
| Annonce de la boutique, numéro WhatsApp, moyens de paiement annoncés et e-mail des commandes | ✅ | — | — | — |
| Autres paramètres, zones et points de retrait | ✅ | ✅ | — | — |
| Catalogue, prix, catégories, codes, imports | ✅ | ✅ | — | — |
| Ajuster le stock et les lots | ✅ | ✅ | — | — |
| Consulter le stock | ✅ | ✅ | ✅ | — |
| Voir et confirmer les commandes, changer les statuts | ✅ | ✅ | ✅ | Les siennes, livraison seulement |
| Modifier ou annuler une commande | ✅ | ✅ | — | — |
| Prévenir un client | ✅ | ✅ | ✅ | — |
| Attribuer un livreur | ✅ | ✅ | ✅ | — |
| Enregistrer paiements, remboursements et reports | ✅ | ✅ | — | — |
| Créer une demande de retour | ✅ | ✅ | ✅ | — |
| Accepter, recevoir un retour | ✅ | ✅ | — | — |
| Modérer les avis | ✅ | ✅ | — | — |
| Bannières et pages | ✅ | ✅ | — | — |
| Exports | ✅ | ✅ | — | — |

- Le **livreur** voit uniquement les commandes qui lui sont attribuées et encore à traiter : nom, numéros, adresse, repère, note, articles et montant à encaisser.
- Sur ses commandes, le livreur peut les passer à « en livraison » puis à « livrée ». Il ne confirme, n'attribue et n'annule rien (**interprétation retenue dans le code**, à valider).
- Il reste toujours **au moins un propriétaire** actif.
- Le premier propriétaire est créé par une commande Artisan sur le serveur. Les autres personnes sont **invitées par e-mail** depuis les Réglages, avec les droits de gérant au plus (**choix confirmé**) : lien à usage unique valable 7 jours, et adresse confirmée. Un propriétaire ne se modifie pas depuis la boutique.
- Les exports des commandes sont un **relevé PDF**.
- Un changement de rôle ou une désactivation prend effet immédiatement et ferme les sessions.
- Les actions sensibles (rôles, prix, stock, paiements, annulations, retours, exports) sont **journalisées** : auteur, date, avant et après.
- Une double authentification pour le personnel est souhaitable : vérifier ce que permet l'offre Firebase choisie.

Dans les autres documents, « administrateur » désigne un membre du personnel **dont le rôle autorise l'action**.

## Accueil de l'administration

Il montre ce qu'il faut traiter, selon le rôle :

| Bloc | Contenu |
| --- | --- |
| Nouvelles commandes | En attente, les plus proches de l'expiration en premier |
| Clients à prévenir | Changements pas encore marqués comme communiqués |
| À préparer, à livrer, à retirer | Par statut, avec les échecs de livraison |
| Argent | Soldes à encaisser, sommes à rembourser, encaissements des livreurs à vérifier |
| Retours | Demandes et marchandises attendues |
| Stock | Seuils bas, lots proches de la péremption |
| Avis | En attente de modération |
| Santé | Tâches de fond en échec ou arrêtées |

## Alerte de nouvelle commande

Elle ne dépend **pas** du message WhatsApp du client.

| Canal | Détail |
| --- | --- |
| Écran d'accueil | La liste s'actualise toutes les 30 à 60 secondes, avec un signal sonore activable |
| Notification push | Aux appareils du personnel concerné qui l'ont acceptée, jamais par le sujet public des nouveautés |
| E-mail au personnel | Secours, vers une liste d'adresses réglable ; demande un service d'envoi d'e-mails |

- L'alerte contient le numéro, le montant et un lien protégé, **sans nom, téléphone ni adresse**.
- Elle part par la file de tâches après l'enregistrement : son échec ne bloque jamais la commande.
- **Rappel** quand une commande en attente et sans paiement est à moins de 12 heures de l'expiration, une seule fois.
- Aucun canal n'est garanti : quelqu'un consulte l'accueil pendant les horaires définis.

## Informer le client

En V1, le personnel envoie les messages par **WhatsApp**, depuis un bouton avec texte prérempli, vers le numéro WhatsApp de la commande. La plateforme n'envoie rien automatiquement au client.

| Événement | Contenu du message |
| --- | --- |
| Confirmée | Confirmation, montant et, pour un paiement d'avance, instructions de paiement |
| En livraison | Annonce et montant restant à payer |
| Prête au retrait | Point de retrait, horaires et montant restant |
| Échec de livraison | Proposition d'une nouvelle date |
| Modifiée | Nouveau récapitulatif |
| Annulée ou expirée | Motif et somme à rembourser s'il y en a une |
| Retour ou remboursement | Décision et montant |

- Après l'envoi, la personne appuie sur **Marquer comme prévenu** ; l'auteur et la date sont enregistrés. La plateforme ne peut pas vérifier l'envoi réel.
- Les modèles de messages sont modifiables par le propriétaire et le gérant. Les numéros d'encaissement viennent des paramètres, réservés au propriétaire.
- Le client voit aussi le statut dans [son espace](espace-client.md).

## Accueil de la boutique et pages

### Bannières

Image, texte alternatif, titre facultatif, lien, ordre, dates de début et de fin, active ou non. Aperçu avant publication. Sans bannière active, la section est masquée.

### Mise en avant

Choix et ordre des catégories et des produits affichés sur l'accueil.

### Pages

À propos, contact, questions fréquentes, conditions de vente, confidentialité, retours et remboursements, livraison.

- Brouillon, aperçu et publication.
- Mise en forme limitée (titres, listes, liens, gras), **sans HTML libre** ; le contenu est nettoyé par le serveur.
- Chaque publication des conditions de vente crée une **version**. La commande conserve la version acceptée à la validation.
- Les coordonnées de contact viennent des paramètres, pour ne les saisir qu'une fois.

## Import et duplication de produits

1. Télécharger le **modèle** Excel (.xlsx) ou CSV.
2. Remplir une ligne par variante, avec une **référence produit** (commune aux variantes d'un même produit), une référence unique **SKU**, les catégories (la première est la principale), les options, les prix et le stock initial.
3. Envoyer le fichier et lire l'**aperçu** : créations, mises à jour et erreurs ligne par ligne.
4. Confirmer. **Les lignes valides sont importées** ; les lignes en erreur sont ignorées et listées avec leur motif, dans un fichier à corriger.

Chaque ligne est enregistrée en entier ou pas du tout. Un nouveau produit dont certaines variantes sont en erreur est créé, non publié, avec les seules variantes valides et signalé **incomplet**. Réimporter le fichier corrigé ajoute les variantes manquantes sans doubler les autres.

| Règle | Détail |
| --- | --- |
| Nouveau produit | Créé **non publié** |
| SKU existant | Met à jour les textes et les prix ; **le stock est ignoré**, pour ne pas le compter deux fois |
| Stock initial | Enregistré comme mouvement de stock ; pour un produit suivi par lot, numéro et date de péremption obligatoires |
| Catégories | Doivent exister : l'import n'en crée pas |
| Photos et vidéo | Ajoutées ensuite dans l'administration |
| Sécurité | Taille et nombre de lignes limités ; formules et macros jamais exécutées |

**Dupliquer un produit** copie la fiche, les options, les variantes et les prix, mais **ni le stock, ni les avis, ni les références SKU** ; la copie est non publiée.

## Tests à réussir

- [ ] Chaque rôle : actions permises et interdites, y compris par appel direct
- [ ] Un livreur ne voit pas les commandes des autres
- [ ] Impossible de retirer le dernier propriétaire
- [ ] Alerte reçue sans message WhatsApp ; commande enregistrée même si l'alerte échoue
- [ ] Aucune donnée personnelle dans les notifications ; rappel envoyé une seule fois
- [ ] Message correct pour chaque événement ; suivi « prévenu » enregistré
- [ ] Page avec code malveillant neutralisée
- [ ] Import avec erreurs : lignes valides importées, erreurs listées, produit incomplet signalé et non publié
- [ ] Même fichier, ou fichier corrigé, importé de nouveau : aucun doublon ni stock doublé, y compris après une interruption
