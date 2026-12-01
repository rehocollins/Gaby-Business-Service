// Traduction des textes affichés par le navigateur. Le texte français est la clé : le dictionnaire
// (lang/en.json) est dans la page quand une autre langue est choisie. Aucun service en ligne.
let dictionnaire;

function charger() {
    try {
        return JSON.parse(globalThis.document?.getElementById('traductions')?.textContent || '{}');
    } catch {
        return {};
    }
}

/** Exemple d'appel : t(texteFrançais, { n: 3 }) remplace « :n ». */
export function t(texte, valeurs = {}) {
    dictionnaire ??= charger();
    return Object.entries(valeurs).reduce((s, [nom, valeur]) => s.replaceAll(`:${nom}`, String(valeur)), dictionnaire[texte] ?? texte);
}
