// Lancer : node --test tests/js/affiche.test.mjs
import assert from 'node:assert/strict';
import test from 'node:test';
import { dessinerAffiche } from '../../resources/js/affiche.js';

/** Dessine sur une fausse toile (une lettre = 0,6 × la taille) et renvoie tout le texte écrit. */
const dessiner = (choix, livraison = 'Livraison') => {
    const ecrits = [];
    const polices = new Map();
    const toile = {};
    const ctx = {
        canvas: toile,
        font: '',
        measureText(texte) {
            return { width: texte.length * Number(/(\d+)px/.exec(this.font)[1]) * 0.6 };
        },
        fillText(texte) {
            ecrits.push(texte);
            polices.set(texte, Number(/(\d+)px/.exec(this.font)[1]));
        },
        fillRect() {},
        beginPath() {},
        roundRect() {},
        fill() {},
        drawImage() {},
    };
    toile.getContext = () => ctx;
    const caches = dessinerAffiche(toile, 'publication', { nom: 'Produit', details: [], choix, livraison }, { width: 900, height: 900 });

    return { texte: ecrits.join(' '), caches, polices };
};

test('un nom de variante très long ne fait jamais disparaître le prix', () => {
    const nom = ['Sachet de mélange traditionnel doux', 'Grande boîte refermable de cuisine', 'Parfum fumé au bois de brousse sec'].join(' / ');

    assert.match(dessiner([{ nom, prix: '2 500 FCFA', lignes: [] }]).texte, /2 500 FCFA l’unité/);
});

test('un nom court garde le prix sur la même ligne', () => {
    assert.match(dessiner([{ nom: '250 g', prix: '5 000 FCFA', lignes: [] }]).texte, /250 g : 5 000 FCFA l’unité/);
});

test('une longue phrase de livraison rétrécit pour tenir dans la bande', () => {
    const phrase = 'Livraison à Yaoundé, expédition ailleurs au Cameroun';

    const { polices } = dessiner([], phrase);

    // Fausse toile : une lettre = 0,6 × la taille. La largeur utile est 1080 - 70.
    assert.ok(phrase.length * polices.get(phrase) * 0.6 <= 1010);
});

test('les choix qui ne tiennent pas sont comptés et annoncés', () => {
    const choix = Array.from({ length: 20 }, (_, i) => ({ nom: `${i + 1} sachets`, prix: '2 500 FCFA', lignes: ['Quantité disponible : 20'] }));

    const { texte, caches } = dessiner(choix);

    assert.ok(caches > 0);
    assert.match(texte, new RegExp(`\\+ ${caches} autres choix`));
});
