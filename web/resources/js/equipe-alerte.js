// Espace équipe : demande régulièrement s'il y a une nouvelle commande, sans recharger la page.
// La réponse ne contient que des nombres. Cette demande ne prolonge pas la session.
import { t } from './traduction.js';

const zone = document.querySelector('[data-alerte-commandes]');
const INTERVALLE = 45000;

if (zone) {
    const message = zone.querySelector('[data-alerte-message]');
    const son = zone.querySelector('[data-alerte-son]');
    const etat = zone.querySelector('[data-alerte-etat]');
    let derniere = Number(zone.dataset.derniere);
    let audio = null;

    // Le navigateur n'autorise le son qu'après un geste de la personne.
    const preparerSon = () => {
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        audio.resume();
    };
    const sonner = () => {
        if (!son.checked || !audio) return;
        [0, 0.25].forEach((retard) => {
            const note = audio.createOscillator();
            const volume = audio.createGain();
            note.frequency.value = 880;
            volume.gain.value = 0.2;
            note.connect(volume).connect(audio.destination);
            note.start(audio.currentTime + retard);
            note.stop(audio.currentTime + retard + 0.18);
        });
        // Le vibreur est refusé tant que la personne n'a pas touché la page.
        if (navigator.userActivation?.hasBeenActive ?? true) {
            navigator.vibrate?.([200, 100, 200]);
        }
    };

    try {
        son.checked = localStorage.getItem('gaby-sonnerie') === 'oui';
    } catch {
        // Stockage indisponible : la case reste à cocher à chaque visite.
    }
    if (son.checked) {
        document.addEventListener('pointerdown', preparerSon, { once: true });
    }
    son.addEventListener('change', () => {
        try {
            localStorage.setItem('gaby-sonnerie', son.checked ? 'oui' : 'non');
        } catch {
            // Rien à faire : le choix vaut pour cette page.
        }
        if (son.checked) {
            preparerSon();
            sonner();
        }
    });

    const minuteur = setInterval(async () => {
        let reponse;
        try {
            reponse = await fetch(zone.dataset.adresse, { headers: { Accept: 'application/json' } });
        } catch {
            return; // réseau coupé : on réessaie au prochain passage
        }
        if (reponse.status === 401 || reponse.status === 403) {
            clearInterval(minuteur);
            etat.textContent = t('Session terminée : reconnectez-vous pour être prévenu des nouvelles commandes.');
            etat.hidden = false;
            return;
        }
        if (!reponse.ok) return;
        const { latest } = await reponse.json();
        if (latest > derniere) {
            derniere = latest;
            // La liste montrera, en tête et marquées « Nouvelle », les commandes arrivées depuis l'ouverture de la page.
            const lien = message.querySelector('a');
            if (lien) lien.search = `?depuis=${Number(zone.dataset.derniere)}`;
            message.hidden = false;
            sonner();
        }
    }, Number(zone.dataset.intervalle) || INTERVALLE);
}
