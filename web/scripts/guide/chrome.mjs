// Pilote un Chrome sans fenêtre (protocole DevTools), avec un profil jetable.
import { spawn } from 'node:child_process';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const attendre = (ms) => new Promise((r) => setTimeout(r, ms));

export async function ouvrirChrome(port = 9333) {
    const profil = mkdtempSync(join(tmpdir(), 'gaby-guide-'));
    const chrome = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', [
        '--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profil}`,
        '--no-first-run', '--disable-extensions', '--hide-scrollbars', '--autoplay-policy=no-user-gesture-required', 'about:blank',
    ], { stdio: 'ignore' });

    let cible;
    for (let i = 0; i < 100 && !cible; i++) {
        await attendre(200);
        cible = await fetch(`http://127.0.0.1:${port}/json/list`).then((r) => r.json()).then((l) => l.find((c) => c.type === 'page')).catch(() => null);
    }
    if (!cible) throw new Error('Chrome ne répond pas');

    const ws = new WebSocket(cible.webSocketDebuggerUrl);
    await new Promise((ok, ko) => { ws.onopen = ok; ws.onerror = ko; });
    let numero = 0;
    const enCours = new Map();
    const erreurs = [];
    ws.onmessage = ({ data }) => {
        const m = JSON.parse(data);
        if (m.id) {
            const p = enCours.get(m.id);
            enCours.delete(m.id);
            m.error ? p.ko(new Error(m.error.message)) : p.ok(m.result);
        } else if (m.method === 'Runtime.exceptionThrown') {
            erreurs.push(m.params.exceptionDetails.text);
        } else if (m.method === 'Log.entryAdded' && m.params.entry.level === 'error') {
            erreurs.push(`${m.params.entry.text} ${m.params.entry.url ?? ''}`);
        }
    };
    const envoyer = (method, params = {}) => new Promise((ok, ko) => {
        enCours.set(++numero, { ok, ko });
        ws.send(JSON.stringify({ id: numero, method, params }));
    });
    await envoyer('Page.enable');
    await envoyer('Runtime.enable');
    await envoyer('Log.enable');

    const evaluer = async (expression) => {
        const r = await envoyer('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description ?? r.exceptionDetails.text);
        return r.result.value;
    };
    const jusqua = async (expression, delai = 20000) => {
        const fin = Date.now() + delai;
        while (Date.now() < fin) {
            if (await evaluer(expression).catch(() => false)) return;
            await attendre(150);
        }
        throw new Error(`Attente dépassée : ${expression}`);
    };
    const aller = async (url) => {
        await envoyer('Page.navigate', { url });
        await attendre(300);
        await jusqua('document.readyState === "complete"');
    };

    return { envoyer, evaluer, jusqua, aller, attendre, erreurs, fermer: () => { ws.close(); chrome.kill(); } };
}
