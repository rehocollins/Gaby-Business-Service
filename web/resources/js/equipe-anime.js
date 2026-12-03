// Accueil de l'équipe : le « lever de rideau » se joue une fois par onglet, puis tout reste immobile.
// Sans JavaScript, ou si le téléphone demande moins d'animation, la page s'affiche directement complète.
const rideau = document.querySelector('[data-rideau]');
const calme = matchMedia('(prefers-reduced-motion: reduce)').matches;

let dejaJoue = false;
try {
    dejaJoue = sessionStorage.getItem('gaby-rideau') === 'joue';
    if (rideau) sessionStorage.setItem('gaby-rideau', 'joue');
} catch {
    // Stockage indisponible : la séquence se joue à chaque visite.
}

if (rideau && !calme && !dejaJoue) {
    rideau.querySelectorAll('.rideau-raccourcis > li').forEach((li, i) => li.style.setProperty('--i', i));
    rideau.classList.add('joue');

    // Le compteur monte jusqu'au vrai nombre, déjà écrit dans la page.
    const compteur = rideau.querySelector('[data-compteur]');
    const fin = Number(compteur?.textContent);
    if (fin > 0) {
        const debut = performance.now();
        const avancer = (maintenant) => {
            const p = Math.min(1, (maintenant - debut) / 900);
            compteur.textContent = String(Math.round(fin * (1 - (1 - p) ** 3)));
            if (p < 1) requestAnimationFrame(avancer);
        };
        compteur.textContent = '0';
        requestAnimationFrame(avancer);
    }
}
