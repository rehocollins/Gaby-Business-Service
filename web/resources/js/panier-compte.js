// Client connecté : le panier est aussi gardé par la boutique, pour le retrouver sur un autre appareil.
// Le panier de l'appareil reste la copie de travail ; seuls des articles et des quantités partent.
import { ecrire, lire, suivre } from './panier';

export async function initialiserPanierDuCompte() {
    const reglage = document.querySelector('meta[name="panier-compte"]');
    if (!reglage) return;
    const adresse = reglage.content;
    const entetes = () => ({
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
    });
    const envoyer = (mode, items) =>
        fetch(adresse, { method: 'POST', headers: entetes(), body: JSON.stringify({ mode, items: items.map(({ v, q }) => ({ v, q })) }), keepalive: true });

    // Après une déconnexion, le panier ne reste pas sur un téléphone partagé.
    document.querySelectorAll('form[action$="/deconnexion"]').forEach((f) => f.addEventListener('submit', () => ecrire([], true)));

    try {
        // Première page de la session : les deux paniers sont réunis. Ensuite, celui du compte fait foi.
        const reponse = reglage.dataset.fusion === '1' ? await envoyer('merge', lire()) : await fetch(adresse, { headers: { Accept: 'application/json' } });
        if (reponse.ok) {
            const { items } = await reponse.json();
            ecrire(items, true);
            window.dispatchEvent(new Event('storage')); // les pages du panier se redessinent
        }
    } catch {
        // Réseau coupé : le panier de l'appareil continue de fonctionner.
        return;
    }

    let attente;
    suivre((articles) => {
        clearTimeout(attente);
        attente = setTimeout(() => envoyer('replace', articles).catch(() => {}), 600);
    });
}
