// Connexion Firebase. Chargé seulement sur les pages de connexion.
// La session de référence est celle de Laravel : Firebase ne garde rien sur l'appareil.
import { initializeApp } from 'firebase/app';
import {
    GoogleAuthProvider,
    browserPopupRedirectResolver,
    connectAuthEmulator,
    inMemoryPersistence,
    initializeAuth,
    signInWithEmailAndPassword,
    signInWithPopup,
    signOut,
} from 'firebase/auth';

const zone = document.querySelector('[data-connexion]');

if (zone) {
    const reglages = JSON.parse(zone.dataset.connexion);
    const auth = initializeAuth(initializeApp(reglages.app), {
        persistence: inMemoryPersistence,
        popupRedirectResolver: browserPopupRedirectResolver,
    });
    if (reglages.emulator) {
        connectAuthEmulator(auth, reglages.emulator, { disableWarnings: true });
    }
    auth.languageCode = 'fr';

    const message = zone.querySelector('[data-message]');
    const boutons = zone.querySelectorAll('[data-bouton-connexion]');

    const afficher = (texte) => {
        message.textContent = texte;
        message.hidden = !texte;
    };
    const occuper = (occupe) => boutons.forEach((bouton) => (bouton.disabled = occupe));

    // Identifiants refusés : le même message dans tous les cas, pour ne pas révéler quels comptes existent.
    const MAUVAIS_IDENTIFIANTS = 'Adresse e-mail ou mot de passe incorrect.';
    const ERREURS = {
        'auth/invalid-credential': MAUVAIS_IDENTIFIANTS,
        'auth/invalid-email': MAUVAIS_IDENTIFIANTS,
        'auth/user-not-found': MAUVAIS_IDENTIFIANTS,
        'auth/wrong-password': MAUVAIS_IDENTIFIANTS,
        'auth/user-disabled': 'Ce compte est désactivé. Contactez la boutique.',
        'auth/too-many-requests': 'Trop d’essais. Patientez avant de recommencer.',
        'auth/network-request-failed': 'Réseau indisponible. Vérifiez votre connexion Internet.',
        'auth/popup-blocked': 'Le navigateur a bloqué la fenêtre Google. Autorisez les fenêtres pour ce site, puis recommencez.',
        'auth/popup-closed-by-user': 'La fenêtre Google a été fermée avant la fin.',
        'auth/cancelled-popup-request': '',
        'auth/unauthorized-domain': 'Cette adresse n’est pas autorisée dans Firebase.',
        'auth/operation-not-allowed': 'Ce mode de connexion n’est pas activé dans Firebase.',
    };

    // Envoie le jeton à Laravel, qui le vérifie et ouvre sa propre session.
    async function ouvrirSession(identifiants) {
        const idToken = await identifiants.user.getIdToken();
        const reponse = await fetch('/session', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify({ id_token: idToken }),
        });
        await signOut(auth);

        const contenu = await reponse.json().catch(() => ({}));
        if (reponse.ok && contenu.redirect) {
            window.location.assign(contenu.redirect);
            return true;
        }
        if (reponse.status === 419) {
            afficher('La page a expiré. Rechargez-la, puis recommencez.');
        } else if (reponse.status === 429) {
            afficher('Trop d’essais. Patientez une minute.');
        } else {
            afficher(contenu.reason ? contenu.message : 'La connexion a échoué. Réessayez.');
        }
        return false;
    }

    // « connecter » est appelé tout de suite après le clic, sinon le navigateur bloque la fenêtre Google.
    async function tenter(connecter) {
        afficher('');
        const tentative = connecter();
        occuper(true);
        let ouverte = false;
        try {
            ouverte = await ouvrirSession(await tentative);
        } catch (erreur) {
            afficher(ERREURS[erreur.code] ?? 'La connexion a échoué. Réessayez.');
        } finally {
            if (!ouverte) {
                occuper(false);
            }
        }
    }

    zone.querySelector('[data-bouton-google]')?.addEventListener('click', () => {
        const google = new GoogleAuthProvider();
        // Par défaut, le kit ne demande que le profil : l'adresse est demandée explicitement.
        google.addScope('email');
        google.setCustomParameters({ prompt: 'select_account' });
        tenter(() => signInWithPopup(auth, google));
    });

    zone.querySelector('[data-formulaire-equipe]')?.addEventListener('submit', (evenement) => {
        evenement.preventDefault();
        const email = zone.querySelector('#equipe-email').value.trim();
        const champ = zone.querySelector('#equipe-mot-de-passe');
        if (!email || !champ.value) {
            afficher('Saisissez votre adresse e-mail et votre mot de passe.');
            return;
        }
        const motDePasse = champ.value;
        champ.value = '';
        tenter(() => signInWithEmailAndPassword(auth, email, motDePasse));
    });

    occuper(false);
}
