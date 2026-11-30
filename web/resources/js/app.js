// Amélioration progressive de l'aperçu. Les montants calculés ici sont une
// ESTIMATION : seul le serveur fixe les prix d'une commande.

const fcfa = (n) => `${new Intl.NumberFormat('fr-FR').format(n)} FCFA`;

// Onglets : sans JavaScript, tous les contenus restent visibles.
document.querySelectorAll('[data-onglets]').forEach((root) => {
    const boutons = [...root.querySelectorAll('[data-onglet]')];
    const panneaux = [...root.querySelectorAll('[data-panneau]')];
    const ouvrir = (nom) => {
        boutons.forEach((b) => {
            const actif = b.dataset.onglet === nom;
            b.setAttribute('aria-selected', String(actif));
            b.classList.toggle('border-vert', actif);
            b.classList.toggle('font-bold', actif);
        });
        panneaux.forEach((p) => (p.hidden = p.dataset.panneau !== nom));
    };
    boutons.forEach((b) => b.addEventListener('click', () => ouvrir(b.dataset.onglet)));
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
                else if (gros !== null && seuil <= stock) message += ` · encore ${seuil - quantite} pour le prix de gros`;
            }
            ligne.querySelector('[data-resultat]').textContent = message;
            articles += quantite;
            total += unitaire * quantite;
        });
        panneau.querySelector('[data-articles]').textContent = String(articles);
        panneau.querySelector('[data-total]').textContent = fcfa(total);
    };
    panneau.addEventListener('input', recalculer);
    recalculer();
}
