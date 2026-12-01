// Achat complet SANS COMPTE sur la boutique d'essai, avec des coordonnées inventées.
// Usage : node captures.mjs <dossier de sortie> — sert aussi de vérification à l'écran.
import { mkdirSync, writeFileSync } from 'node:fs';
import { ouvrirChrome } from './chrome.mjs';

const BASE = 'http://127.0.0.1:8010';
const sortie = process.argv[2];
mkdirSync(sortie, { recursive: true });

const c = await ouvrirChrome();
await c.envoyer('Emulation.setDeviceMetricsOverride', { width: 390, height: 780, deviceScaleFactor: 2, mobile: true });

// Le bandeau « APERÇU » n'existe qu'en développement : il n'a pas sa place dans le guide.
const preparer = () => c.evaluer(`(() => {
    [...document.querySelectorAll('body > *')].filter((e) => e.textContent.trim().startsWith('APERÇU')).forEach((e) => (e.style.display = 'none'));
    document.querySelectorAll('[data-installation]').forEach((e) => (e.style.display = 'none'));
})()`);

/** Entoure l'élément à toucher, le place à l'écran, prend la photo, puis retire le cadre. */
async function photo(nom, selecteur, bloc = 'center') {
    await preparer();
    if (selecteur) {
        const trouve = await c.evaluer(`(() => {
            const e = [...document.querySelectorAll(${JSON.stringify(selecteur)})].find((x) => x.offsetParent !== null || getComputedStyle(x).position === 'fixed');
            if (!e) return false;
            e.scrollIntoView({ block: ${JSON.stringify(bloc)} });
            e.dataset.guide = '1';
            e.style.outline = '4px solid #d11507';
            e.style.outlineOffset = '2px';
            return true;
        })()`);
        if (!trouve) throw new Error(`Introuvable à l'écran : ${selecteur} (${nom})`);
    } else {
        await c.evaluer('window.scrollTo(0, 0)');
    }
    await c.evaluer('Promise.all([...document.images].filter((i) => !i.complete && i.loading !== "lazy").map((i) => new Promise((r) => (i.onload = i.onerror = r))))');
    await c.attendre(700);
    const { data } = await c.envoyer('Page.captureScreenshot', { format: 'jpeg', quality: 88 });
    writeFileSync(`${sortie}/${nom}.jpg`, Buffer.from(data, 'base64'));
    await c.evaluer(`document.querySelectorAll('[data-guide]').forEach((e) => { e.style.outline = ''; delete e.dataset.guide; })`);
    console.log('photo', nom);
}

const toucher = (selecteur) => c.evaluer(`(() => {
    const e = [...document.querySelectorAll(${JSON.stringify(selecteur)})].find((x) => x.offsetParent !== null || getComputedStyle(x).position === 'fixed');
    if (!e) throw new Error('Introuvable : ' + ${JSON.stringify(selecteur)});
    e.click();
})()`);

const saisir = (nom, valeur) => c.evaluer(`(() => {
    const e = document.querySelector('[name="${nom}"]');
    e.value = ${JSON.stringify(valeur)};
    e.dispatchEvent(new Event('input', { bubbles: true }));
    e.dispatchEvent(new Event('change', { bubbles: true }));
})()`);

try {
    await c.aller(`${BASE}/`);
    // Premier produit de l'accueil qui a une vraie photo et du stock.
    const liens = await c.evaluer(`[...new Set([...document.querySelectorAll('a[href*="/produit/"]')].filter((a) => a.querySelector('img[src*="/storage/photos/"]')).map((a) => a.href))]`);
    if (!liens.length) throw new Error('Aucun produit avec photo sur l’accueil');
    await c.evaluer(`document.querySelector('a[href="${new URL(liens[0]).pathname}"], a[href="${liens[0]}"]').dataset.premier = '1'`);
    await photo('1-choisir', '[data-premier]');

    let ajoutable = false;
    for (const lien of liens) {
        await c.aller(lien);
        ajoutable = await c.evaluer(`[...document.querySelectorAll('[data-ajouter]')].some((b) => !b.disabled)`);
        if (ajoutable) break;
    }
    if (!ajoutable) throw new Error('Aucun produit avec photo ne peut être ajouté');
    await photo('2-ajouter', '[data-ajouter]');
    await toucher('[data-ajouter]');
    await c.jusqua(`[...document.querySelectorAll('[data-compteur-panier]')].some((e) => !e.hidden)`);

    await c.aller(`${BASE}/panier`);
    await c.jusqua(`!document.querySelector('[data-contenu]').hidden`);
    await photo('3-panier', '[data-commander]');

    await c.aller(`${BASE}/commande`);
    await c.jusqua(`!document.querySelector('[data-contenu]').hidden`);
    await photo('4-sans-compte', null);

    await saisir('contact', '600 00 00 00');
    await saisir('first_name', 'Awa');
    await saisir('last_name', 'Exemple');
    await saisir('neighborhood', 'Quartier exemple');
    await saisir('landmark', 'Près de la pharmacie (exemple)');
    await saisir('whatsapp_phone', '600 00 00 00');
    await c.evaluer(`document.querySelector('[name="first_name"]').closest('section').scrollIntoView()`);
    await photo('5-coordonnees', 'section:has([name="first_name"])', 'start');

    await toucher('input[name="delivery_zone_id"]');
    await c.jusqua(`document.querySelector('[data-valider]').textContent.includes('—') && !document.querySelector('[data-valider]').disabled`);
    await photo('6-zone', 'fieldset:has([name="delivery_zone_id"])');
    await photo('7-paiement', 'fieldset:has([name="payment_choice"])', 'start');
    await photo('8-valider', '[data-valider]');

    await toucher('[data-valider]');
    await c.jusqua(`location.pathname.endsWith('/confirmation') && document.readyState === 'complete'`);
    await photo('9-confirmation', null);
    await photo('10-whatsapp', 'a[href^="https://wa.me/"]');

    console.log('panier vidé :', await c.evaluer(`localStorage.getItem('gaby-panier-apercu-2')`));
    console.log('page :', await c.evaluer(`location.pathname`), '| compte proposé en lien « Mes commandes » :', await c.evaluer(`document.body.textContent.includes('Mes commandes') && !!document.querySelector('main a[href$="/compte"]')`));
    console.log('largeur qui déborde :', await c.evaluer(`document.documentElement.scrollWidth > window.innerWidth`));
} finally {
    console.log('erreurs du navigateur :', c.erreurs.length ? c.erreurs : 'aucune');
    c.fermer();
}
