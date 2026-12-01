// L'affiche d'un produit : une seule image avec la photo, le nom, les prix et la quantité.
// Elle est dessinée dans le navigateur, avec la police de la boutique.

import { t } from './traduction.js';
export const FORMATS = {
    publication: { largeur: 1080, hauteur: 1350 }, // Facebook, Instagram
    statut: { largeur: 1080, hauteur: 1920 }, // statut WhatsApp, story, TikTok
};

const VERT = '#174a2f';
const VERT_FONCE = '#103621';
const OR = '#e8a317';
const CREME = '#fff8ec';
const EPICE = '#7a2416';

const MARGE = 70;
const BANDE_HAUT = 130;
const BANDE_BAS = 110;
// La photo garde au moins cette part de la hauteur : au-delà, le texte rétrécit.
const PART_PHOTO = 0.36;

const police = (poids, taille) => `${poids} ${Math.round(taille)}px Montserrat, system-ui, sans-serif`;

export const chargerPolice = () =>
    Promise.all([400, 600, 700].map((poids) => document.fonts.load(police(poids, 40), 'Aé’▸'))).catch(() => {});

/** Découpe un texte en lignes qui tiennent dans la largeur ; un mot trop long est coupé. */
const decouper = (ctx, texte, largeur) => {
    const lignes = [];
    let ligne = '';
    for (const mot of texte.split(/\s+/).filter(Boolean)) {
        const essai = ligne ? `${ligne} ${mot}` : mot;
        if (ctx.measureText(essai).width <= largeur) {
            ligne = essai;
            continue;
        }
        if (ligne) {
            lignes.push(ligne);
        }
        ligne = '';
        for (const lettre of mot) {
            if (ligne && ctx.measureText(ligne + lettre).width > largeur) {
                lignes.push(ligne);
                ligne = '';
            }
            ligne += lettre;
        }
    }
    if (ligne) {
        lignes.push(ligne);
    }
    return lignes;
};

const limiter = (ctx, lignes, maximum, largeur) => {
    if (lignes.length <= maximum) {
        return lignes;
    }
    const gardees = lignes.slice(0, maximum);
    let derniere = gardees[maximum - 1];
    while (derniere && ctx.measureText(`${derniere}…`).width > largeur) {
        derniere = derniere.slice(0, -1);
    }
    gardees[maximum - 1] = `${derniere.trimEnd()}…`;
    return gardees;
};

/** Les lignes de texte sous la photo, à une échelle donnée, avec `visibles` choix affichés. */
const composer = (ctx, donnees, echelle, visibles) => {
    const largeur = ctx.canvas.width - 2 * MARGE;
    const rangs = [];
    const ajouter = (texte, poids, taille, couleur, { avant = 0, maximum = 2 } = {}) => {
        const corps = taille * echelle;
        ctx.font = police(poids, corps);
        limiter(ctx, decouper(ctx, texte, largeur), maximum, largeur).forEach((ligne, i) => {
            rangs.push({ ligne, font: ctx.font, couleur, avant: i === 0 ? avant * echelle : 0, hauteur: corps * 1.25 });
        });
    };

    ajouter(donnees.nom, 700, 64, VERT_FONCE, { maximum: 3 });
    if (donnees.details.length > 0) {
        ajouter(donnees.details.join('  •  '), 600, 36, '#404040', { avant: 10 });
    }

    const choix = donnees.choix.slice(0, visibles);
    const seul = donnees.choix.length === 1 && donnees.choix[0].nom === null;
    choix.forEach((c) => {
        if (seul) {
            if (c.prix) {
                ajouter('Prix à l’unité', 600, 30, VERT, { avant: 22 });
                ajouter(c.prix, 700, 82, EPICE);
            }
        } else {
            const prix = c.prix ? `${c.prix} l’unité` : null;
            const ensemble = [c.nom, prix].filter(Boolean).join(' : ');
            ctx.font = police(700, 40 * echelle);
            // Un nom trop long peut être abrégé, jamais le prix : il passe alors sur sa propre ligne.
            const separes = c.nom && prix && ctx.measureText(ensemble).width > largeur;
            (separes ? [c.nom, prix] : [ensemble].filter(Boolean)).forEach((ligne, i) => {
                ajouter(ligne, 700, 40, EPICE, { avant: i === 0 ? 22 : 0 });
            });
        }
        c.lignes.forEach((l, i) => ajouter(l, 600, seul ? 36 : 31, VERT, { avant: i === 0 ? 6 : 0 }));
    });

    // Rien ne disparaît en silence : s'il manque de la place, l'affiche le dit.
    const caches = donnees.choix.length - choix.length;
    if (caches > 0) {
        ajouter(`+ ${caches} autre${caches > 1 ? 's' : ''} choix : demandez-nous`, 600, 32, VERT_FONCE, { avant: 22 });
    }

    return { rangs, hauteur: rangs.reduce((total, r) => total + r.avant + r.hauteur, 0), caches };
};

const ajuster = (ctx, donnees, place) => {
    let visibles = donnees.choix.length;
    for (;;) {
        for (let echelle = 1; echelle >= 0.7; echelle -= 0.05) {
            const bloc = composer(ctx, donnees, echelle, visibles);
            if (bloc.hauteur <= place) {
                return bloc;
            }
        }
        if (visibles <= 1) {
            return composer(ctx, donnees, 0.7, visibles);
        }
        visibles -= 1;
    }
};

/** Dessine l'affiche et renvoie le nombre de choix qui n'ont pas trouvé de place. */
export const dessinerAffiche = (toile, format, donnees, photo) => {
    const { largeur, hauteur } = FORMATS[format];
    toile.width = largeur;
    toile.height = hauteur;
    const ctx = toile.getContext('2d');
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';

    ctx.fillStyle = CREME;
    ctx.fillRect(0, 0, largeur, hauteur);

    ctx.fillStyle = VERT_FONCE;
    ctx.fillRect(0, 0, largeur, BANDE_HAUT);
    ctx.fillStyle = OR;
    ctx.font = police(700, 62);
    ctx.fillText('Gaby Spices', largeur / 2, BANDE_HAUT / 2);

    ctx.fillStyle = VERT;
    ctx.fillRect(0, hauteur - BANDE_BAS, largeur, BANDE_BAS);
    ctx.fillStyle = CREME;
    // La phrase de livraison doit tenir dans la bande : elle rétrécit s'il le faut.
    let corps = 40;
    do {
        ctx.font = police(600, corps);
    } while (ctx.measureText(donnees.livraison).width > largeur - MARGE && --corps > 20);
    ctx.fillText(donnees.livraison, largeur / 2, hauteur - BANDE_BAS / 2);

    const utile = hauteur - BANDE_HAUT - BANDE_BAS;
    const intervalle = 36;
    const photoMinimum = photo ? hauteur * PART_PHOTO : 0;
    const bloc = ajuster(ctx, donnees, utile - photoMinimum - 3 * intervalle);

    let haut;
    if (photo) {
        const cadre = { x: MARGE, y: BANDE_HAUT + intervalle, l: largeur - 2 * MARGE, h: utile - bloc.hauteur - 3 * intervalle };
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.roundRect(cadre.x, cadre.y, cadre.l, cadre.h, 32);
        ctx.fill();

        // La photo est montrée en entier, jamais rognée.
        const rapport = Math.min((cadre.l - 40) / photo.width, (cadre.h - 40) / photo.height);
        const l = photo.width * rapport;
        const h = photo.height * rapport;
        ctx.drawImage(photo, cadre.x + (cadre.l - l) / 2, cadre.y + (cadre.h - h) / 2, l, h);
        haut = cadre.y + cadre.h + intervalle;
    } else {
        haut = BANDE_HAUT + (utile - bloc.hauteur) / 2;
    }

    bloc.rangs.forEach((rang) => {
        haut += rang.avant;
        ctx.font = rang.font;
        ctx.fillStyle = rang.couleur;
        ctx.fillText(rang.ligne, largeur / 2, haut + rang.hauteur / 2);
        haut += rang.hauteur;
    });

    return bloc.caches;
};
