// Comparateur : au plus 4 produits, gardés sur l'appareil, sans compte.
import { t } from './traduction.js';

const CLE = 'gaby-comparaison';
export const MAXIMUM = 4;
let memoire = [];

export const lireComparaison = () => {
    try {
        const liste = JSON.parse(localStorage.getItem(CLE) || '[]');
        return Array.isArray(liste) ? liste.filter((s) => typeof s === 'string').slice(0, MAXIMUM) : [];
    } catch {
        return memoire;
    }
};
const ecrire = (liste) => {
    memoire = liste;
    try {
        localStorage.setItem(CLE, JSON.stringify(liste));
    } catch {
        /* navigation privée : la sélection dure le temps de la page */
    }
};

export function initialiserComparateur(annoncer) {
    const barre = document.querySelector('[data-barre-comparaison]');
    const page = document.querySelector('[data-page-comparer]');

    const adresse = (liste) => `/comparer?produits=${liste.map(encodeURIComponent).join(',')}`;
    const afficher = () => {
        const liste = lireComparaison();
        if (barre) {
            barre.hidden = liste.length === 0 || page !== null;
            barre.querySelector('[data-nombre-comparaison]').textContent = String(liste.length);
            const lien = barre.querySelector('[data-lien-comparer]');
            lien.href = adresse(liste);
            lien.hidden = liste.length < 2;
        }
        document.querySelectorAll('[data-comparer]').forEach((bouton) => {
            const choisi = liste.includes(bouton.dataset.comparer);
            bouton.setAttribute('aria-pressed', String(choisi));
            bouton.textContent = choisi ? t('Retirer de la comparaison') : t('Comparer');
        });
    };

    document.querySelectorAll('[data-comparer]').forEach((bouton) =>
        bouton.addEventListener('click', () => {
            const liste = lireComparaison();
            const produit = bouton.dataset.comparer;
            if (liste.includes(produit)) {
                ecrire(liste.filter((s) => s !== produit));
            } else if (liste.length >= MAXIMUM) {
                annoncer(t('4 produits au plus : retirez-en un pour en comparer un autre.'));
            } else {
                ecrire([...liste, produit]);
                annoncer(t('Produit ajouté à la comparaison.'));
            }
            afficher();
        }),
    );
    barre?.querySelector('[data-vider-comparaison]').addEventListener('click', () => {
        ecrire([]);
        afficher();
    });
    if (page) {
        // Un produit dépublié a disparu du tableau : il sort aussi de la sélection.
        ecrire(JSON.parse(page.dataset.pageComparer));
        page.querySelectorAll('[data-retirer-comparaison]').forEach((bouton) =>
            bouton.addEventListener('click', () => {
                const reste = lireComparaison().filter((s) => s !== bouton.dataset.retirerComparaison);
                ecrire(reste);
                window.location.assign(adresse(reste));
            }),
        );
    }
    afficher();
}
