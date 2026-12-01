// Panier d'un visiteur : gardé sur l'appareil (localStorage). Il ne contient que
// des articles et des quantités ; les PRIX viennent toujours du serveur.
// Les coordonnées saisies à la livraison ne sont jamais gardées.

import { t } from './traduction.js';
const CLE = 'gaby-panier-apercu-2';
const MAX_PAR_LIGNE = 1000;
let memoire = []; // secours si le stockage est bloqué

export function lire() {
    try {
        const brut = JSON.parse(localStorage.getItem(CLE) || '[]');
        return Array.isArray(brut)
            ? brut.filter((a) => a && typeof a.p === 'string' && Number.isInteger(a.v) && Number.isInteger(a.q) && a.q > 0)
            : [];
    } catch {
        return memoire;
    }
}

let apresEcriture = null; // client connecté : le panier est aussi envoyé à la boutique
export const suivre = (fonction) => (apresEcriture = fonction);

/** @param silencieux vrai quand le contenu vient de la boutique ou qu'il ne faut pas l'y renvoyer */
export function ecrire(articles, silencieux = false) {
    memoire = articles;
    try {
        localStorage.setItem(CLE, JSON.stringify(articles));
    } catch {
        /* navigation privée : le panier dure le temps de la page */
    }
    majCompteur();
    if (!silencieux) apresEcriture?.(articles);
}

export function ajouter(p, v, q, stock) {
    const articles = lire();
    const ligne = articles.find((a) => a.p === p && a.v === v);
    const avant = ligne ? ligne.q : 0;
    const apres = Math.min(avant + q, stock, MAX_PAR_LIGNE);
    if (apres <= avant) return 0;
    if (ligne) ligne.q = apres;
    else articles.push({ p, v, q: apres });
    ecrire(articles);
    return apres - avant;
}

function changer(p, v, q) {
    ecrire(
        lire()
            .map((a) => (a.p === p && a.v === v ? { ...a, q: Math.min(Math.max(0, q), MAX_PAR_LIGNE) } : a))
            .filter((a) => a.q > 0),
    );
}

export function majCompteur() {
    const total = lire().reduce((somme, a) => somme + a.q, 0);
    document.querySelectorAll('[data-compteur-panier]').forEach((el) => {
        el.textContent = String(total);
        el.hidden = total === 0;
    });
}

async function envoyer(url, corps) {
    const reponse = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify(corps),
    });
    return { statut: reponse.status, donnees: await reponse.json().catch(() => ({})) };
}

const messageStatut = (statut) => {
    if (statut === 401 || statut === 403) return t('Votre session a changé. Rechargez la page et réessayez.');
    if (statut === 419) return t('La page a expiré. Rechargez-la.');
    if (statut === 429) return t('Trop de demandes. Patientez une minute.');
    return t('Une erreur est survenue. Vérifiez votre connexion et réessayez.');
};

function dessinerLignes(page, lignes) {
    const liste = page.querySelector('[data-lignes]');
    const modele = page.querySelector('[data-modele-ligne]');
    liste.replaceChildren(
        ...lignes.map((ligne) => {
            const el = modele.content.firstElementChild.cloneNode(true);
            el.dataset.p = ligne.p;
            el.dataset.v = String(ligne.v);
            const champ = (nom) => el.querySelector(`[data-champ="${nom}"]`);
            const montrer = (nom, texte) => {
                champ(nom).textContent = texte || '';
                champ(nom).hidden = !texte;
            };
            el.querySelectorAll('[data-teinte]').forEach((forme) => forme.setAttribute('fill', ligne.tint));
            if (ligne.image) {
                const photo = el.querySelector('[data-photo]');
                photo.src = ligne.image;
                photo.hidden = false;
                // Un élément SVG n'a pas la propriété « hidden » : on pose l'attribut et le style.
                el.querySelector('[data-dessin]').style.display = 'none';
            }
            champ('pastille').textContent = String(ligne.q);
            champ('nom').textContent = ligne.name;
            if (ligne.url) champ('nom').href = ligne.url;
            champ('variante').textContent = ligne.variant;
            champ('prix').textContent = ligne.unit ? t(':prix l’unité', { prix: ligne.unit }) : '';
            champ('total').textContent = ligne.total || '—';
            montrer('gros', ligne.wholesale ? t('Prix de gros appliqué') : ligne.hint);
            montrer('probleme', ligne.problem);
            const saisie = el.querySelector('[data-action="quantite"]');
            if (saisie) {
                saisie.value = String(ligne.q);
                saisie.max = String(Math.max(1, ligne.stock));
                el.querySelector('[data-action="plus"]').disabled = ligne.q >= ligne.stock;
            }
            return el;
        }),
    );
}

function pagePanier(page) {
    const un = (selecteur) => page.querySelector(selecteur);
    let tour = 0;

    async function actualiser() {
        const articles = lire();
        un('[data-vide]').hidden = articles.length > 0;
        if (!articles.length) {
            un('[data-contenu]').hidden = true;
            return;
        }
        const mien = ++tour;
        const { statut, donnees } = await envoyer(page.dataset.devis, { items: articles }).catch(() => ({ statut: 0 }));
        if (mien !== tour) return; // une réponse plus récente est attendue

        un('[data-erreur]').hidden = statut === 200;
        if (statut !== 200) {
            un('[data-erreur]').textContent = messageStatut(statut);
            return;
        }
        un('[data-contenu]').hidden = false;
        dessinerLignes(page, donnees.lines);
        un('[data-nombre]').textContent = String(donnees.count);
        un('[data-sous-total]').textContent = donnees.subtotal;
        un('[data-economie]').hidden = !donnees.savings;
        un('[data-economie] strong').textContent = donnees.savings || '';
        un('[data-commander]').setAttribute('aria-disabled', String(!donnees.valid));
        un('[data-commander]').tabIndex = donnees.valid ? 0 : -1;
        un('[data-bloque]').hidden = donnees.valid;
    }

    const cible = (el) => {
        const ligne = el.closest('[data-ligne-panier]');
        const p = ligne.dataset.p;
        const v = Number(ligne.dataset.v);
        return { p, v, q: lire().find((a) => a.p === p && a.v === v)?.q ?? 0 };
    };

    un('[data-lignes]').addEventListener('click', (e) => {
        const bouton = e.target.closest('button[data-action]');
        if (!bouton) return;
        const { p, v, q } = cible(bouton);
        changer(p, v, { plus: q + 1, moins: Math.max(1, q - 1), retirer: 0 }[bouton.dataset.action]);
        actualiser();
    });
    un('[data-lignes]').addEventListener('change', (e) => {
        if (e.target.dataset.action !== 'quantite') return;
        const { p, v } = cible(e.target);
        changer(p, v, Math.max(1, Math.floor(Number(e.target.value) || 1)));
        actualiser();
    });
    un('[data-vider]').addEventListener('click', () => {
        if (window.confirm(t('Vider le panier ?'))) {
            ecrire([]);
            actualiser();
        }
    });
    window.addEventListener('storage', actualiser); // autre onglet
    actualiser();
}

const CLE_DEMANDE = 'gaby-demande';

/** Résumé court d'un texte (FNV-1a) : sert à reconnaître une demande inchangée, sans la garder. */
const empreinteDe = (texte) => {
    let h = 0x811c9dc5;
    for (let i = 0; i < texte.length; i++) h = Math.imul(h ^ texte.charCodeAt(i), 0x01000193) >>> 0;
    return `${texte.length}-${h.toString(16)}`;
};

/**
 * Le même identifiant est renvoyé tant que la demande ne change pas (double appui, coupure) :
 * le serveur ne crée alors qu'une commande. Il reste sur l'appareil jusqu'à la confirmation.
 */
function identifiantDemande(demande) {
    const empreinte = empreinteDe(JSON.stringify(demande)); // jamais les coordonnées elles-mêmes
    try {
        const garde = JSON.parse(localStorage.getItem(CLE_DEMANDE) || 'null');
        if (garde?.empreinte === empreinte) return garde.id;
    } catch {
        /* stockage bloqué ou illisible : nouvel identifiant */
    }
    // getRandomValues fonctionne aussi sans https, contrairement à randomUUID.
    const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (o) => o.toString(16).padStart(2, '0')).join('');
    try {
        localStorage.setItem(CLE_DEMANDE, JSON.stringify({ empreinte, id }));
    } catch {
        /* navigation privée */
    }
    return id;
}

/** Page de confirmation : la commande est enregistrée, le panier de l'appareil est vidé. */
function pageConfirmation() {
    if (document.querySelector('[data-commande-enregistree]')) {
        ecrire([]);
        try {
            localStorage.removeItem(CLE_DEMANDE);
        } catch {
            /* rien à retirer */
        }
    }
    document.querySelector('[data-copier-recapitulatif]')?.addEventListener('click', async () => {
        const dire = document.querySelector('[data-copie]');
        try {
            await navigator.clipboard.writeText(document.getElementById('recapitulatif').textContent);
            dire.textContent = t('Récapitulatif copié.');
        } catch {
            dire.textContent = t('Copie impossible : sélectionnez le texte et copiez-le.');
        }
    });
}

function pageCommande(page) {
    const un = (selecteur) => page.querySelector(selecteur);
    const formulaire = un('[data-formulaire]');
    // Compte de l'équipe : pas de bouton de validation, le reste de la page fonctionne.
    const bouton = un('[data-valider]') ?? document.createElement('button');
    let devis = null;
    let tour = 0;
    let code = ''; // le code de réduction validé ; le serveur le revérifie à la commande

    const valeur = (nom) => new FormData(formulaire).get(nom);
    const mode = () => valeur('fulfillment_method');
    const choix = () => ({
        fulfillment_method: mode(),
        delivery_zone_id: { delivery: valeur('delivery_zone_id'), shipping: valeur('shipping_zone_id') }[mode()] ?? null,
        pickup_location_id: mode() === 'pickup' ? valeur('pickup_location_id') : null,
    });
    let paiementImpose = false; // l'expédition a coché « d'avance » à la place du client

    // Changer de mode masque des champs sans effacer la saisie.
    function appliquerMode() {
        page.querySelectorAll('[data-mode]').forEach((el) => (el.hidden = !el.dataset.mode.split(' ').includes(mode())));
        // « Votre ville » n'est demandée que pour une destination qui couvre plusieurs villes.
        const ville = un('[data-ville-champ]');
        if (ville) ville.hidden = !un('input[name="shipping_zone_id"]:checked')?.hasAttribute('data-ville-libre');
        const aLaReception = un('input[name="payment_choice"][value="on_delivery"]');
        if (mode() === 'shipping' && aLaReception.checked) {
            un('input[name="payment_choice"][value="advance"]').checked = true;
            paiementImpose = true;
        } else if (mode() !== 'shipping' && paiementImpose) {
            aLaReception.checked = true;
            paiementImpose = false;
        }
        un('[data-libelle-facturation]').textContent = { pickup: t('Utiliser mes coordonnées'), shipping: t('Identique au lieu de réception') }[mode()] ?? t('Identique à l’adresse de livraison');
        un('[data-facturation-autre]').hidden = valeur('facturation') !== 'other';
    }

    async function actualiser() {
        const articles = lire();
        un('[data-vide]').hidden = articles.length > 0;
        if (!articles.length) {
            un('[data-contenu]').hidden = true;
            return;
        }
        const mien = ++tour;
        bouton.disabled = true;
        const { statut, donnees } = await envoyer(page.dataset.devis, { items: articles, ...choix(), discount_code: code || null }).catch(() => ({ statut: 0 }));
        if (mien !== tour) return;
        un('[data-contenu]').hidden = false;

        if (statut !== 200) {
            alerte(messageStatut(statut));
            return;
        }
        devis = donnees;
        dessinerLignes(page, donnees.lines);
        un('[data-nombre]').textContent = String(donnees.count);
        un('[data-sous-total]').textContent = donnees.subtotal;
        un('[data-ligne-reduction]').hidden = !donnees.discount;
        un('[data-reduction]').textContent = donnees.discount ? `−${donnees.discount}` : '';
        un('[data-message-code]').hidden = !donnees.discount_message;
        un('[data-message-code]').textContent = donnees.discount_message || '';
        un('[data-retirer-code]').hidden = !code;
        un('[data-livraison]').textContent = donnees.delivery;
        un('[data-libelle-total]').textContent = donnees.delivery_chosen ? t('Total') : t('Total hors livraison');
        un('[data-total]').textContent = donnees.total;
        un('[data-total-resume]').textContent = donnees.total;
        bouton.textContent = donnees.delivery_chosen ? `${t('VALIDER LA COMMANDE')} — ${donnees.total}` : t('VALIDER LA COMMANDE');
        bouton.disabled = !donnees.valid;
        alerte(donnees.valid ? '' : t('Un article pose problème. Corrigez-le dans le panier.'));
    }

    function alerte(texte) {
        un('[data-erreur]').textContent = texte;
        un('[data-erreur]').hidden = !texte;
    }

    function effacerErreurs() {
        page.querySelectorAll('[data-erreur-de]').forEach((el) => (el.hidden = true));
        formulaire.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
        alerte('');
    }

    function montrerErreurs(erreurs) {
        let premiere = null;
        let autres = '';
        // En expédition, la destination et le lieu de réception ont leurs propres champs.
        const autres_noms = mode() === 'shipping' ? { delivery_zone_id: 'shipping_zone_id', neighborhood: 'shipping_place' } : {};
        Object.entries(erreurs).forEach(([recu, messages]) => {
            const nom = autres_noms[recu] ?? recu;
            const zone = page.querySelector(`[data-erreur-de="${CSS.escape(nom)}"]`);
            const champ = formulaire.elements[nom];
            if (champ instanceof HTMLElement) champ.setAttribute('aria-invalid', 'true');
            if (!zone) {
                autres = messages[0];
                return;
            }
            zone.textContent = messages[0];
            zone.hidden = false;
            premiere ??= champ instanceof HTMLElement ? champ : zone;
        });
        alerte(autres || t('Vérifiez les champs signalés.'));
        premiere?.scrollIntoView({ block: 'center' });
        premiere?.focus?.({ preventScroll: true });
    }

    function corps() {
        // Un code refusé à l'estimation n'est pas envoyé : le total affiché est celui sans réduction.
        const facultatifs = { save_profile: valeur('save_profile') === '1', offers: new FormData(formulaire).getAll('offers') };
        const donnees = { ...facultatifs, items: lire(), ...choix(), expected_total: devis?.total_amount ?? 0, terms_version: valeur('terms_version') || null, discount_code: devis?.discount ? code : null };
        for (const nom of ['contact', 'first_name', 'last_name', 'whatsapp_phone', 'secondary_phone', 'note', 'payment_choice']) {
            donnees[nom] = valeur(nom) || null;
        }
        if (mode() === 'delivery') {
            for (const nom of ['city', 'neighborhood', 'landmark']) donnees[nom] = valeur(nom) || null;
        }
        if (mode() === 'shipping') {
            donnees.neighborhood = valeur('shipping_place') || null;
            donnees.destination_city = valeur('destination_city') || null;
        }
        if (valeur('facturation') === 'other') {
            donnees.billing_address = {};
            for (const nom of ['country', 'first_name', 'last_name', 'address', 'city', 'province', 'postal_code', 'phone']) {
                donnees.billing_address[nom] = valeur(`billing_address.${nom}`) || null;
            }
        }
        return donnees;
    }

    un('[data-appliquer-code]').addEventListener('click', () => {
        code = un('[data-code]').value.trim();
        actualiser();
    });
    un('[data-code]').addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            un('[data-appliquer-code]').click();
        }
    });
    un('[data-retirer-code]').addEventListener('click', () => {
        code = '';
        un('[data-code]').value = '';
        actualiser();
    });

    formulaire.addEventListener('change', (e) => {
        appliquerMode();
        if (['fulfillment_method', 'delivery_zone_id', 'shipping_zone_id', 'pickup_location_id'].includes(e.target.name)) actualiser();
    });

    formulaire.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!page.dataset.envoi || bouton.disabled) return;
        effacerErreurs();
        bouton.disabled = true;
        const demande = corps();
        demande.request_id = identifiantDemande(demande);
        const { statut, donnees } = await envoyer(page.dataset.envoi, demande).catch(() => ({ statut: 0 }));

        if (statut === 200) {
            window.location.assign(donnees.redirect); // le panier est vidé sur la page de confirmation
            return;
        }
        bouton.disabled = false;
        if (statut === 422 && donnees.errors) {
            if (donnees.errors.items) await actualiser(); // prix ou stock : on remontre le panier à jour
            montrerErreurs(donnees.errors);
        } else {
            alerte(messageStatut(statut));
        }
    });

    // Récapitulatif ouvert sur grand écran, repliable sur téléphone.
    const grand = window.matchMedia('(min-width: 1024px)');
    const resume = un('[data-recapitulatif]');
    resume.open = grand.matches;
    grand.addEventListener('change', () => (resume.open = grand.matches));

    window.addEventListener('storage', actualiser); // autre onglet, ou panier du compte reçu
    appliquerMode();
    actualiser();
}

export function initialiser() {
    majCompteur();
    window.addEventListener('storage', majCompteur);
    const panier = document.querySelector('[data-page-panier]');
    if (panier) pagePanier(panier);
    const commande = document.querySelector('[data-page-commande]');
    if (commande) pageCommande(commande);
    pageConfirmation();
}
