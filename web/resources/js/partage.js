// Page « Partager un produit ». Rien n'est publié d'ici : on remet le texte et les photos
// à l'appareil, et la personne publie elle-même dans l'application de son choix.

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

// Les photos sont préparées d'avance : le partage doit partir dès l'appui sur le bouton,
// le navigateur le refuse si l'on attend le chargement à ce moment-là.
const fichiers = new Map();
const preparer = (caseACocher) => {
    const adresse = caseACocher.dataset.photo;
    if (!fichiers.has(adresse)) {
        fichiers.set(adresse, { pret: null });
        const entree = fichiers.get(adresse);
        entree.attente = fetch(adresse, { credentials: 'same-origin' })
            .then((reponse) => {
                if (!reponse.ok || reponse.headers.get('Content-Type') !== 'image/jpeg') {
                    throw new Error('photo indisponible');
                }
                return reponse.blob();
            })
            .then((contenu) => {
                entree.pret = new File([contenu], caseACocher.dataset.nom, { type: 'image/jpeg' });
            })
            .catch(() => fichiers.delete(adresse));
    }
    return fichiers.get(adresse);
};

const choisies = () => cases.filter((c) => c.checked);

const essai = new File([new Uint8Array(1)], 'essai.jpg', { type: 'image/jpeg' });
const partageDirect = typeof navigator.canShare === 'function' && navigator.canShare({ files: [essai] });

if (partageDirect) {
    choisies().forEach(preparer);
    document.querySelectorAll('[data-partage-direct]').forEach((bloc) => {
        bloc.hidden = false;
    });
    document.querySelectorAll('[data-titre-secours]').forEach((titre) => {
        titre.textContent = 'Ou à la main :';
    });
    cases.forEach((c) => c.addEventListener('change', () => c.checked && preparer(c)));
}

document.querySelectorAll('[data-partager]').forEach((bouton) => {
    bouton.addEventListener('click', async () => {
        const entrees = choisies().map(preparer);
        if (entrees.some((e) => !e || !e.pret)) {
            dire('Les photos se préparent encore. Réessayez dans un instant.');
            return;
        }
        const contenu = { text: texte.value };
        if (entrees.length > 0) {
            contenu.files = entrees.map((e) => e.pret);
        }
        copier(); // sans attendre : le partage doit suivre l'appui
        try {
            await navigator.share(contenu);
            dire(`Terminez la publication dans ${bouton.dataset.partager}.`);
        } catch (erreur) {
            if (erreur.name !== 'AbortError') {
                dire('Cet appareil n’a pas pu ouvrir le partage. Utilisez les boutons « à la main ».');
            }
        }
    });
});

document.querySelectorAll('[data-copier]').forEach((bouton) => {
    bouton.addEventListener('click', async () => {
        dire((await copier()) ? 'Texte copié.' : 'Copie impossible : le texte est sélectionné, copiez-le vous-même.');
    });
});

document.querySelectorAll('[data-telecharger]').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        const liste = choisies();
        liste.forEach((c) => {
            const lien = document.createElement('a');
            lien.href = c.dataset.photo;
            lien.download = c.dataset.nom;
            document.body.append(lien);
            lien.click();
            lien.remove();
        });
        dire(liste.length ? 'Téléchargement lancé. Votre navigateur peut demander d’autoriser plusieurs fichiers.' : 'Cochez au moins une photo.');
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
