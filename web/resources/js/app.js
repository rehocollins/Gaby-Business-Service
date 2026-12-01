// Amélioration progressive de l'aperçu. Les montants calculés ici sont une
// ESTIMATION : seul le serveur fixe les prix d'une commande.

import { t } from './traduction.js';
import { ajouter, initialiser } from './panier';
import { initialiserComparateur } from './comparateur';
import { initialiserPanierDuCompte } from './panier-compte';
import { initialiserInstallation } from './installation';

initialiser();
initialiserPanierDuCompte();
initialiserInstallation();
// Défini plus bas : la déclaration de fonction est disponible dès ici.
initialiserComparateur((texte) => annoncer(texte));

// Reçus et détails de commande : le navigateur propose d'imprimer ou d'enregistrer en PDF.
document.querySelectorAll('[data-imprimer]').forEach((bouton) => bouton.addEventListener('click', () => window.print()));

// Messages brefs après un ajout au panier.
function annoncer(texte) {
    const zone = document.querySelector('[data-annonce]');
    if (!zone) return;
    zone.querySelector('[data-annonce-texte]').textContent = texte;
    zone.hidden = false;
    clearTimeout(annoncer.minuteur);
    annoncer.minuteur = setTimeout(() => (zone.hidden = true), 5000);
}

document.querySelectorAll('[data-ajouter]').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        const n = ajouter(bouton.dataset.produit, Number(bouton.dataset.variante), 1, Number(bouton.dataset.stock));
        annoncer(n ? t('Article ajouté au panier.') : t('Tout le stock disponible est déjà dans votre panier.'));
    });
});

// Galerie : toucher une miniature affiche la photo en grand.
document.querySelectorAll('[data-galerie]').forEach((galerie) => {
    const grande = galerie.querySelector('[data-photo-principale]');
    const vignettes = galerie.querySelectorAll('[data-vignette]');
    vignettes.forEach((vignette) => {
        vignette.addEventListener('click', (evenement) => {
            evenement.preventDefault();
            grande.src = vignette.getAttribute('href');
            vignettes.forEach((v) => v.removeAttribute('aria-current'));
            vignette.setAttribute('aria-current', 'true');
        });
    });
});

// Menu des catégories (<details>) : Échap ou un clic à l'extérieur le referme.
const menu = document.querySelector('[data-menu-categories]');
if (menu) {
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    document.addEventListener('click', (e) => {
        if (menu.open && !menu.contains(e.target)) menu.open = false;
    });
}

const fcfa = (n) => `${new Intl.NumberFormat('fr-FR').format(n)} FCFA`;

// Onglets : sans JavaScript, tous les contenus restent visibles.
document.querySelectorAll('[data-onglets]').forEach((root) => {
    const boutons = [...root.querySelectorAll('[data-onglet]')];
    const panneaux = [...root.querySelectorAll('[data-panneau]')];
    const ouvrir = (nom) => {
        boutons.forEach((b) => {
            const actif = b.dataset.onglet === nom;
            b.setAttribute('aria-selected', String(actif));
            b.tabIndex = actif ? 0 : -1;
            b.classList.toggle('border-vert', actif);
            b.classList.toggle('font-bold', actif);
        });
        panneaux.forEach((p) => (p.hidden = p.dataset.panneau !== nom));
    };
    boutons.forEach((b) => b.addEventListener('click', () => ouvrir(b.dataset.onglet)));
    // Flèches, Début et Fin déplacent l'onglet actif, comme attendu d'un groupe d'onglets.
    root.addEventListener('keydown', (e) => {
        const i = boutons.indexOf(document.activeElement);
        if (i === -1) return;
        const cible = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: boutons.length - 1 }[e.key];
        if (cible === undefined) return;
        e.preventDefault();
        const suivant = boutons[(cible + boutons.length) % boutons.length];
        ouvrir(suivant.dataset.onglet);
        suivant.focus();
    });
    if (boutons.length) ouvrir(boutons[0].dataset.onglet);
});

// Panneau « options et quantités » (élément <dialog> natif).
const panneau = document.querySelector('[data-quantites]');
if (panneau) {
    document.querySelectorAll('[data-ouvrir-quantites]').forEach((b) => b.addEventListener('click', () => panneau.showModal()));

    const recalculer = () => {
        let articles = 0;
        let total = 0;
        panneau.querySelectorAll('[data-ligne]').forEach((ligne) => {
            const champ = ligne.querySelector('input');
            const stock = Number(ligne.dataset.stock);
            const quantite = Math.max(0, Math.min(stock, Math.floor(Number(champ.value) || 0)));
            if (champ.value !== '' && Number(champ.value) !== quantite) champ.value = quantite;

            const detail = Number(ligne.dataset.prix);
            const gros = Number(ligne.dataset.gros) || null;
            const seuil = Number(ligne.dataset.seuil) || null;
            const auGros = gros !== null && seuil !== null && quantite >= seuil;
            const unitaire = auGros ? Math.min(gros, detail) : detail;

            let message = '';
            if (quantite > 0) {
                message = `${fcfa(unitaire)} × ${quantite} = ${fcfa(unitaire * quantite)}`;
                if (auGros) message += ' (prix de gros)';
                else if (gros !== null && seuil <= stock) message += ` · ${t('encore :n pour le prix de gros', { n: seuil - quantite })}`;
            }
            ligne.querySelector('[data-resultat]').textContent = message;
            articles += quantite;
            total += unitaire * quantite;
        });
        panneau.querySelector('[data-articles]').textContent = String(articles);
        panneau.querySelector('[data-total]').textContent = fcfa(total);
        panneau.querySelector('[data-ajouter-selection]').disabled = articles === 0;
    };
    panneau.addEventListener('input', recalculer);
    recalculer();

    panneau.querySelector('[data-ajouter-selection]').addEventListener('click', () => {
        let ajoutes = 0;
        let demandes = 0;
        panneau.querySelectorAll('[data-ligne]').forEach((ligne) => {
            const champ = ligne.querySelector('input');
            const quantite = Number(champ.value) || 0;
            if (quantite < 1) return;
            demandes += quantite;
            ajoutes += ajouter(panneau.dataset.produit, Number(ligne.dataset.variante), quantite, Number(ligne.dataset.stock));
            champ.value = '0';
        });
        recalculer();
        panneau.close();
        annoncer(
            ajoutes === demandes
                ? t(':n article(s) ajouté(s) au panier.', { n: ajoutes })
                : t(':n article(s) ajouté(s) : quantité limitée par le stock disponible.', { n: ajoutes }),
        );
    });
}
