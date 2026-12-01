// Page « Partager un produit ». Rien n'est publié d'ici : on remet le texte et les images
// à l'appareil, et la personne publie elle-même dans l'application de son choix.

import { t } from './traduction.js';
import { chargerPolice, dessinerAffiche } from './affiche';

const texte = document.getElementById('texte-partage');
const message = document.querySelector('[data-message]');
const cases = [...document.querySelectorAll('[data-photo]')];

const dire = (phrase) => {
    message.textContent = phrase;
};

const copier = async () => {
    try {
        await navigator.clipboard.writeText(texte.value);
        return true;
    } catch {
        // Presse-papiers refusé : le texte est sélectionné pour une copie à la main.
        texte.focus();
        texte.select();
        return false;
    }
};

const lirePhoto = async (adresse) => {
    const reponse = await fetch(adresse, { credentials: 'same-origin' });
    if (!reponse.ok || reponse.headers.get('Content-Type') !== 'image/jpeg') {
        throw new Error('photo indisponible');
    }
    return reponse.blob();
};

const telechargerLien = (adresse, nom) => {
    const lien = document.createElement('a');
    lien.href = adresse;
    lien.download = nom;
    document.body.append(lien);
    lien.click();
    lien.remove();
};

// --- L'affiche ---

const section = document.querySelector('[data-affiche]');
const toile = document.getElementById('affiche');
const etat = section.querySelector('[data-affiche-etat]');
const joindre = section.querySelector('[data-affiche-joindre]');
const boutonAffiche = section.querySelector('[data-affiche-telecharger]');
const selection = document.getElementById('affiche-photo');
const donnees = JSON.parse(section.dataset.affiche);

let affiche = null; // le fichier prêt, ou null tant qu'il se dessine
let demande = 0; // seul le dernier dessin demandé compte

const images = new Map();
const imageDe = (adresse) => {
    if (!images.has(adresse)) {
        images.set(
            adresse,
            lirePhoto(adresse)
                .then((contenu) => createImageBitmap(contenu))
                .catch((erreur) => {
                    images.delete(adresse); // on réessaiera au prochain dessin
                    throw erreur;
                }),
        );
    }
    return images.get(adresse);
};

const dessiner = async () => {
    const numero = ++demande;
    affiche = null;
    boutonAffiche.disabled = true;
    etat.textContent = t('L’affiche se prépare…');

    const format = section.querySelector('[name="format-affiche"]:checked').value;
    const adresse = selection ? selection.value : section.dataset.photoPrincipale;
    try {
        const [photo] = await Promise.all([adresse ? imageDe(adresse) : null, chargerPolice()]);
        if (numero !== demande) {
            return;
        }
        const caches = dessinerAffiche(toile, format, donnees, photo);
        const contenu = await new Promise((resoudre) => toile.toBlob(resoudre, 'image/jpeg', 0.92));
        if (numero !== demande) {
            return;
        }
        if (!contenu) {
            throw new Error('image impossible');
        }
        affiche = new File([contenu], `${section.dataset.nomAffiche}-${format}.jpg`, { type: 'image/jpeg' });
        boutonAffiche.disabled = false;
        etat.textContent = caches > 0
            ? t('Faute de place, :n choix ne sont pas détaillés sur l’affiche. Le texte les contient tous.', { n: caches })
            : '';
    } catch {
        if (numero === demande) {
            toile.getContext('2d').clearRect(0, 0, toile.width, toile.height);
            etat.textContent = t('L’affiche n’a pas pu être préparée. Rechargez la page.');
        }
    }
};

const telechargerAffiche = () => {
    const adresse = URL.createObjectURL(affiche);
    telechargerLien(adresse, affiche.name);
    // Le navigateur doit avoir eu le temps de lire le fichier.
    setTimeout(() => URL.revokeObjectURL(adresse), 60_000);
};

section.querySelectorAll('[name="format-affiche"]').forEach((choix) => choix.addEventListener('change', dessiner));
selection?.addEventListener('change', dessiner);
boutonAffiche.addEventListener('click', () => affiche && telechargerAffiche());
dessiner();

// --- Les photos seules ---

// Les photos sont préparées d'avance : le partage doit partir dès l'appui sur le bouton,
// le navigateur le refuse si l'on attend le chargement à ce moment-là.
const fichiers = new Map();
const preparer = (caseACocher) => {
    const adresse = caseACocher.dataset.photo;
    if (!fichiers.has(adresse)) {
        const entree = { pret: null };
        fichiers.set(adresse, entree);
        lirePhoto(adresse)
            .then((contenu) => {
                entree.pret = new File([contenu], caseACocher.dataset.nom, { type: 'image/jpeg' });
            })
            .catch(() => fichiers.delete(adresse));
    }
    return fichiers.get(adresse);
};

const choisies = () => cases.filter((c) => c.checked);

// --- L'envoi ---

const essai = new File([new Uint8Array(1)], 'essai.jpg', { type: 'image/jpeg' });
const partageDirect = typeof navigator.canShare === 'function' && navigator.canShare({ files: [essai] });

if (partageDirect) {
    choisies().forEach(preparer);
    document.querySelectorAll('[data-partage-direct]').forEach((bloc) => {
        bloc.hidden = false;
    });
    document.querySelectorAll('[data-titre-secours]').forEach((titre) => {
        titre.textContent = t('Ou à la main :');
    });
    cases.forEach((c) => c.addEventListener('change', () => c.checked && preparer(c)));
}

document.querySelectorAll('[data-partager]').forEach((bouton) => {
    bouton.addEventListener('click', async () => {
        const entrees = choisies().map(preparer);
        if (joindre.checked && !affiche) {
            dire(t('L’affiche n’est pas prête. Réessayez dans un instant, ou décochez « Joindre l’affiche ».'));
            return;
        }
        if (entrees.some((e) => !e || !e.pret)) {
            dire(t('Les photos se préparent encore. Réessayez dans un instant.'));
            return;
        }
        const envoi = [...(joindre.checked ? [affiche] : []), ...entrees.map((e) => e.pret)];
        const contenu = { text: texte.value };
        if (envoi.length > 0) {
            contenu.files = envoi;
        }
        copier(); // sans attendre : le partage doit suivre l'appui
        try {
            await navigator.share(contenu);
            dire(t('Terminez la publication dans :reseau.', { reseau: bouton.dataset.partager }));
        } catch (erreur) {
            if (erreur.name !== 'AbortError') {
                dire(t('Cet appareil n’a pas pu ouvrir le partage. Utilisez les boutons « à la main ».'));
            }
        }
    });
});

document.querySelectorAll('[data-copier]').forEach((bouton) => {
    bouton.addEventListener('click', async () => {
        dire((await copier()) ? t('Texte copié.') : t('Copie impossible : le texte est sélectionné, copiez-le vous-même.'));
    });
});

document.querySelectorAll('[data-telecharger]').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        const liste = choisies();
        if (joindre.checked && !affiche) {
            dire(t('L’affiche n’est pas prête. Réessayez dans un instant, ou décochez « Joindre l’affiche ».'));
            return;
        }
        if (joindre.checked) {
            telechargerAffiche();
        }
        liste.forEach((c) => telechargerLien(c.dataset.photo, c.dataset.nom));
        dire(joindre.checked || liste.length
            ? t('Téléchargement lancé. Votre navigateur peut demander d’autoriser plusieurs fichiers.')
            : t('Joignez l’affiche ou cochez au moins une photo.'));
    });
});

// Le compteur et le lien WhatsApp suivent les retouches du texte.
const suivre = () => {
    document.querySelector('[data-compteur]').textContent = [...texte.value].length;
    const whatsapp = document.querySelector('[data-whatsapp]');
    whatsapp.href = `https://wa.me/?text=${encodeURIComponent(texte.value)}`;
};
texte.addEventListener('input', suivre);
suivre();
