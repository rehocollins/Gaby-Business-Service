// Connexion Firebase. Chargé seulement sur les pages de connexion.
// La session de référence est celle de Laravel : Firebase ne garde rien sur l'appareil.
import { t } from './traduction.js';
import { initializeApp } from 'firebase/app';
import {
    GoogleAuthProvider,
    browserPopupRedirectResolver,
    connectAuthEmulator,
    createUserWithEmailAndPassword,
    inMemoryPersistence,
    initializeAuth,
    sendEmailVerification,
    sendPasswordResetEmail,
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
    const information = zone.querySelector('[data-information]');
    const boutons = zone.querySelectorAll('[data-bouton-connexion]');
    const invitation = zone.dataset.invitation || null;

    const afficher = (texte) => {
        message.textContent = texte;
        message.hidden = !texte;
    };
    const informer = (texte) => {
        information.textContent = texte;
        information.hidden = !texte;
    };
    const occuper = (occupe) => boutons.forEach((bouton) => (bouton.disabled = occupe));

    // Identifiants refusés : le même message dans tous les cas, pour ne pas révéler quels comptes existent.
    const MAUVAIS_IDENTIFIANTS = t('Adresse e-mail ou mot de passe incorrect.');
    const ERREURS = {
        'auth/invalid-credential': MAUVAIS_IDENTIFIANTS,
        'auth/invalid-email': MAUVAIS_IDENTIFIANTS,
        'auth/user-not-found': MAUVAIS_IDENTIFIANTS,
        'auth/wrong-password': MAUVAIS_IDENTIFIANTS,
        'auth/user-disabled': t('Ce compte est désactivé. Contactez la boutique.'),
        'auth/too-many-requests': t('Trop d’essais. Patientez avant de recommencer.'),
        'auth/network-request-failed': t('Réseau indisponible. Vérifiez votre connexion Internet.'),
        'auth/popup-blocked': t('Le navigateur a bloqué la fenêtre Google. Autorisez les fenêtres pour ce site, puis recommencez.'),
        'auth/popup-closed-by-user': t('La fenêtre Google a été fermée avant la fin.'),
        'auth/cancelled-popup-request': '',
        'auth/unauthorized-domain': t('Cette adresse n’est pas autorisée dans Firebase.'),
        'auth/operation-not-allowed': t('Ce mode de connexion n’est pas activé dans Firebase.'),
        'auth/admin-restricted-operation': t('La création de compte est bloquée dans Firebase. Prévenez le propriétaire.'),
        'auth/email-already-in-use': t('Un compte existe déjà avec cette adresse. Appuyez sur « Se connecter », ou sur « Mot de passe oublié » pour en choisir un.'),
        'auth/weak-password': t('Mot de passe trop faible : choisissez-en un plus long.'),
        'auth/password-does-not-meet-requirements': t('Mot de passe trop faible : choisissez-en un plus long.'),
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
            body: JSON.stringify({ id_token: idToken, invitation }),
        });
        const contenu = await reponse.json().catch(() => ({}));
        // Adresse pas encore confirmée : le lien est renvoyé avant de refermer la session Firebase.
        if (contenu.reason === 'email_not_verified') {
            await sendEmailVerification(identifiants.user)
                .then(() => informer(t('Un nouvel e-mail de confirmation vient de partir.')))
                .catch(() => {});
        }
        await signOut(auth);

        if (reponse.ok && contenu.redirect) {
            window.location.assign(contenu.redirect);
            return true;
        }
        if (reponse.status === 419) {
            afficher(t('La page a expiré. Rechargez-la, puis recommencez.'));
        } else if (reponse.status === 429) {
            afficher(t('Trop d’essais. Patientez une minute.'));
        } else {
            afficher(contenu.reason ? contenu.message : t('La connexion a échoué. Réessayez.'));
        }
        return false;
    }

    // « connecter » est appelé tout de suite après le clic, sinon le navigateur bloque la fenêtre Google.
    async function tenter(connecter) {
        afficher('');
        informer('');
        const tentative = connecter();
        occuper(true);
        let ouverte = false;
        try {
            ouverte = await ouvrirSession(await tentative);
        } catch (erreur) {
            afficher(ERREURS[erreur.code] ?? t('La connexion a échoué. Réessayez.'));
        } finally {
            if (!ouverte) {
                occuper(false);
            }
        }
    }

    // Personne invitée : elle crée elle-même son mot de passe, que la boutique ne voit jamais.
    async function preparer(action, reussite) {
        afficher('');
        informer('');
        occuper(true);
        try {
            await action();
            informer(reussite);
        } catch (erreur) {
            afficher(ERREURS[erreur.code] ?? t('La demande a échoué. Réessayez.'));
        } finally {
            occuper(false);
        }
    }

    zone.querySelector('[data-bouton-creer]')?.addEventListener('click', () => {
        const email = zone.querySelector('#equipe-email').value.trim();
        const champ = zone.querySelector('#equipe-mot-de-passe');
        if (!email || champ.value.length < 8) {
            afficher(t('Saisissez votre adresse e-mail et un mot de passe de 8 caractères au moins.'));
            return;
        }
        preparer(async () => {
            const cree = await createUserWithEmailAndPassword(auth, email, champ.value);
            champ.value = '';
            await sendEmailVerification(cree.user);
            await signOut(auth);
        }, t('Compte créé. Ouvrez le lien reçu par e-mail, puis revenez ici et appuyez sur « Se connecter ».'));
    });

    zone.querySelector('[data-bouton-oubli]')?.addEventListener('click', () => {
        const email = zone.querySelector('#equipe-email').value.trim();
        if (!email) {
            afficher(t('Écrivez d’abord votre adresse e-mail.'));
            return;
        }
        // Même réponse que le compte existe ou non.
        preparer(() => sendPasswordResetEmail(auth, email), t('Si un compte existe avec cette adresse, un e-mail vient de partir pour choisir un mot de passe.'));
    });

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
            afficher(t('Saisissez votre adresse e-mail et votre mot de passe.'));
            return;
        }
        const motDePasse = champ.value;
        champ.value = '';
        tenter(() => signInWithEmailAndPassword(auth, email, motDePasse));
    });

    occuper(false);
}
