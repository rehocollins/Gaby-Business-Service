// Application installable : enregistre le service worker et propose l'installation quand le téléphone le permet.
export function initialiserInstallation() {
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    }

    const zone = document.querySelector('[data-installation]');
    if (!zone) return;
    const bouton = zone.querySelector('[data-installer]');
    let invitation = null;

    window.addEventListener('beforeinstallprompt', (evenement) => {
        evenement.preventDefault();
        invitation = evenement;
        zone.hidden = false;
        bouton.hidden = false;
    });
    bouton.addEventListener('click', async () => {
        if (!invitation) return;
        await invitation.prompt();
        invitation = null;
        zone.hidden = true;
    });
    window.addEventListener('appinstalled', () => (zone.hidden = true));

    // L'iPhone n'a pas de bouton d'installation : on explique le geste.
    const iphone = /iphone|ipad|ipod/i.test(navigator.userAgent) && !window.matchMedia('(display-mode: standalone)').matches;
    if (iphone) {
        zone.hidden = false;
        zone.querySelector('[data-aide-iphone]').hidden = false;
    }
}
