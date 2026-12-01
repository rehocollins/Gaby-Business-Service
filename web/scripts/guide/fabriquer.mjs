// Fabrique le guide d'achat (PDF, vidéo MP4 et image d'attente) à partir des captures.
//
// À refaire quand le parcours d'achat, les zones ou les moyens de paiement changent :
//   1. lancer une boutique D'ESSAI sur le port 8010, reliée à une base « _test » avec un catalogue,
//      et un numéro fictif dans SHOP_WHATSAPP_NUMBER (le bouton WhatsApp doit apparaître) ;
//   2. node scripts/guide/captures.mjs <dossier>       (passe une commande d'essai, coordonnées inventées)
//   3. node scripts/guide/fabriquer.mjs <dossier>      (écrit dans public/guide)
// Seul Chrome est nécessaire. La vidéo est enregistrée en temps réel : compter un peu plus d'une minute.
import { mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { ouvrirChrome } from './chrome.mjs';

const web = fileURLToPath(new URL('../../', import.meta.url));
const dossier = process.argv[2];
const sortie = `${web}public/guide`;
mkdirSync(sortie, { recursive: true });

const etapes = JSON.parse(readFileSync(`${web}resources/guide/etapes.json`, 'utf8'));
const images = etapes.map((e) => `data:image/jpeg;base64,${readFileSync(`${dossier}/${e.image}.jpg`).toString('base64')}`);
const polices = readdirSync(`${web}public/build/assets`).find((f) => /^fonts-.*\.css$/.test(f));
const echapper = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;');
const AVIS = 'Les images sont des exemples : les prix, les zones et les frais affichés dans la boutique font foi.';
const PRUDENCE = 'Ne communiquez jamais votre code secret Mobile Money.';

const c = await ouvrirChrome(9337);
const remplacerPage = async (html) => {
    await c.aller('http://127.0.0.1:8010/panier'); // même origine : polices et logo de la boutique
    const { frameTree } = await c.envoyer('Page.getFrameTree');
    await c.envoyer('Page.setDocumentContent', { frameId: frameTree.frame.id, html });
    await c.attendre(500);
    await c.evaluer('Promise.all([...document.images].map((i) => i.decode().catch(() => {}))).then(() => document.fonts.ready).then(() => true)');
};

try {
    // 1. PDF : un résumé d'une page, puis deux étapes illustrées par page.
    const pages = [];
    for (let i = 0; i < etapes.length; i += 2) {
        pages.push(`<section class="paire">${etapes.slice(i, i + 2).map((e, j) => `<article>
            <h2><span>${i + j + 1}</span>${echapper(e.titre)}</h2><p>${echapper(e.texte)}</p>
            <img src="${images[i + j]}" alt="Écran de la boutique pour l’étape ${i + j + 1} : ${echapper(e.titre)}"></article>`).join('')}</section>`);
    }
    await remplacerPage(`<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Comment acheter chez Gaby Business &amp; Services</title>
    <link rel="stylesheet" href="/build/assets/${polices}"><style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 11pt/1.45 Montserrat, sans-serif; color: #1c1c1c; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        header img { width: 72mm; }
        h1 { font-size: 21pt; line-height: 1.2; color: #174a30; margin: 6mm 0 2mm; }
        .points { background: #fdf6e9; border-radius: 4mm; padding: 4mm 6mm 4mm 10mm; margin: 4mm 0; }
        ol { padding-left: 6mm; } ol li { margin-bottom: 2.2mm; } ol strong { color: #174a30; }
        .note { font-size: 9.5pt; color: #444; border-top: 1px solid #ddd; padding-top: 3mm; }
        .paire { break-before: page; display: grid; grid-template-columns: 1fr 1fr; gap: 8mm; }
        h2 { font-size: 12.5pt; color: #174a30; margin: 0 0 2mm; display: flex; gap: 2.5mm; align-items: center; }
        h2 span { flex: none; display: grid; place-items: center; width: 8mm; height: 8mm; border-radius: 50%; background: #174a30; color: #fff; font-size: 11pt; }
        article p { margin: 0 0 4mm; min-height: 24mm; font-size: 10pt; }
        article img { display: block; width: 100%; border: 1px solid #cfcfcf; border-radius: 4mm; }
    </style></head><body>
    <header><img src="/images/marque/logo-horizontal.webp" alt="Gaby Business &amp; Services"></header>
    <h1>Comment acheter sur notre boutique</h1>
    <ul class="points"><li><strong>Aucun compte n’est nécessaire</strong> pour commander.</li><li>Aucun paiement ne se fait sur le site.</li><li>Livraison à Yaoundé ; expédition dans les autres villes, payée d’avance après confirmation.</li></ul>
    <ol>${etapes.map((e) => `<li><strong>${echapper(e.titre)}.</strong> ${echapper(e.texte)}</li>`).join('')}</ol>
    <p class="note">${AVIS}<br><strong>${PRUDENCE}</strong></p>
    ${pages.join('')}</body></html>`);
    const { data: pdf } = await c.envoyer('Page.printToPDF', { preferCSSPageSize: true, printBackground: true, generateTaggedPDF: true });
    writeFileSync(`${sortie}/guide-achat.pdf`, Buffer.from(pdf, 'base64'));
    console.log('PDF écrit');

    // 2. Vidéo verticale (téléphone), sans son : le texte est écrit à l'image.
    await remplacerPage(`<!doctype html><html lang="fr"><head><meta charset="utf-8"><link rel="stylesheet" href="/build/assets/${polices}"></head>
    <body style="font-family:Montserrat"><canvas width="720" height="1280"></canvas></body></html>`);
    const video = await c.evaluer(`(async () => {
        const etapes = ${JSON.stringify(etapes)}, sources = ${JSON.stringify(images)};
        await Promise.all([400, 600, 700].map((p) => document.fonts.load(p + ' 30px Montserrat', 'éàœ’«»')));
        const charger = (src) => new Promise((ok, ko) => { const i = new Image(); i.onload = () => ok(i); i.onerror = ko; i.src = src; });
        const photos = await Promise.all(sources.map(charger));
        const logo = await charger('/images/marque/logo-horizontal.webp');
        const toile = document.querySelector('canvas'), x = toile.getContext('2d');
        const VERT = '#174a30', OR = '#e8a317', CREME = '#fdf6e9';

        const lignes = (texte, largeur) => texte.split(' ').reduce((l, mot) => {
            const essai = l.length ? l[l.length - 1] + ' ' + mot : mot;
            if (l.length && x.measureText(essai).width <= largeur) l[l.length - 1] = essai; else l.push(mot);
            return l;
        }, []);
        const ecrire = (texte, y, taille, graisse, couleur, interligne = 1.3) => {
            x.font = graisse + ' ' + taille + 'px Montserrat';
            x.fillStyle = couleur;
            x.textAlign = 'center';
            for (const l of lignes(texte, 650)) { x.fillText(l, 360, y); y += taille * interligne; }
            return y;
        };
        const fond = (couleur) => { x.fillStyle = couleur; x.fillRect(0, 0, 720, 1280); };

        const intro = () => {
            fond(CREME);
            x.drawImage(logo, 60, 260, 600, 600 * logo.height / logo.width);
            let y = ecrire('Comment acheter sur notre boutique', 600, 52, 700, VERT);
            ecrire('Aucun compte n’est nécessaire', y + 50, 34, 600, '#1c1c1c');
        };
        const etape = (n) => () => {
            fond(CREME);
            x.fillStyle = VERT; x.fillRect(0, 0, 720, 250);
            ecrire('ÉTAPE ' + (n + 1) + ' SUR ' + etapes.length, 42, 22, 700, OR);
            const y = ecrire(etapes[n].titre, 92, 38, 700, '#fff', 1.2);
            ecrire(etapes[n].texte, y + 6, 25, 400, '#fff', 1.28);
            const h = 996, l = h * photos[n].width / photos[n].height;
            x.drawImage(photos[n], (720 - l) / 2, 266, l, h);
            x.strokeStyle = '#bbb'; x.lineWidth = 2; x.strokeRect((720 - l) / 2, 266, l, h);
        };
        const fin = () => {
            fond(VERT);
            let y = ecrire('Merci pour votre confiance', 480, 48, 700, '#fff');
            y = ecrire(${JSON.stringify(PRUDENCE)}, y + 60, 32, 600, OR);
            ecrire(${JSON.stringify(AVIS)}, y + 70, 26, 400, '#fff', 1.45);
        };
        const scenes = [[intro, 3500], ...etapes.map((_, n) => [etape(n), 6000]), [fin, 5000]];
        const total = scenes.reduce((s, [, d]) => s + d, 0);

        const type = ['video/mp4;codecs=avc1.42E01F', 'video/mp4;codecs=avc1', 'video/mp4'].find((t) => MediaRecorder.isTypeSupported(t));
        if (!type) throw new Error('Ce Chrome ne sait pas enregistrer en MP4');
        const dessiner = (t) => {
            let reste = t;
            const [scene] = scenes.find(([, d]) => (reste -= d) < 0) ?? scenes[scenes.length - 1];
            scene();
            x.fillStyle = OR; x.fillRect(0, 1272, 720 * Math.min(1, t / total), 8); // avancement
        };
        dessiner(0);
        const enregistreur = new MediaRecorder(toile.captureStream(25), { mimeType: type, videoBitsPerSecond: 900000 });
        const morceaux = [];
        enregistreur.ondataavailable = (e) => morceaux.push(e.data);
        const arrete = new Promise((r) => (enregistreur.onstop = r));
        enregistreur.start();
        const debut = performance.now();
        await new Promise((r) => {
            const boucle = setInterval(() => {
                const t = performance.now() - debut;
                dessiner(t);
                if (t >= total) { clearInterval(boucle); r(); }
            }, 40);
        });
        enregistreur.stop();
        await arrete;
        const blob = new Blob(morceaux, { type: 'video/mp4' });
        const enTexte = (b) => new Promise((r) => { const f = new FileReader(); f.onload = () => r(f.result.split(',')[1]); f.readAsDataURL(b); });

        // Contrôle : le fichier se relit, avec la bonne durée.
        const lecteur = document.createElement('video');
        lecteur.preload = 'auto';
        lecteur.src = URL.createObjectURL(blob);
        await new Promise((ok, ko) => { lecteur.onloadeddata = ok; lecteur.onerror = () => ko(new Error('vidéo illisible')); });

        intro();
        const affiche = toile.toDataURL('image/jpeg', 0.85).split(',')[1];
        return { type, attendue: total / 1000, lue: lecteur.duration, largeur: lecteur.videoWidth, hauteur: lecteur.videoHeight, mp4: await enTexte(blob), affiche };
    })()`);
    writeFileSync(`${sortie}/guide-achat.mp4`, Buffer.from(video.mp4, 'base64'));
    writeFileSync(`${sortie}/guide-achat-affiche.jpg`, Buffer.from(video.affiche, 'base64'));
    console.log('Vidéo écrite', { type: video.type, dureeAttendue: video.attendue, dureeLue: video.lue, taille: `${video.largeur}×${video.hauteur}` });
} finally {
    console.log('erreurs du navigateur :', c.erreurs.length ? c.erreurs : 'aucune');
    c.fermer();
}
