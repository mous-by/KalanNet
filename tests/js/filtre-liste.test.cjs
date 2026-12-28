// Filtre immédiat des listes (public/assets/js/filtre-liste.js) : texte et listes déroulantes associées.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function element(attrs = {}, texte = '') {
    const ecouteurs = {};
    const classes = new Set();
    const el = {
        value: attrs.value || '',
        textContent: texte,
        dataset: {},
        getAttribute: (n) => (n in attrs ? attrs[n] : null),
        addEventListener: (type, f) => { ecouteurs[type] = f; },
        declencher: (type) => ecouteurs[type] && ecouteurs[type]({ key: '', preventDefault() {} }),
        classList: { toggle: (c, oui) => (oui ? classes.add(c) : classes.delete(c)), contains: (c) => classes.has(c) },
        masque: () => classes.has('filtre-liste-masque'),
    };
    for (const [n, v] of Object.entries(attrs)) {
        if (n.startsWith('data-')) el.dataset[n.slice(5).replace(/-([a-z])/g, (_, l) => l.toUpperCase())] = v;
    }
    return el;
}

function page() {
    const champ = element({ 'data-filtre-liste': '.ligne', 'data-filtre-selects': '#cycle, #promo' });
    const cycle = element({ 'data-filtre-cle': 'cycle' });
    const promo = element({ 'data-filtre-cle': 'promotion' });
    const lignes = [
        element({ 'data-filtre-texte': 'BT TFC 2024 Froid', 'data-filtre-cycle': '1', 'data-filtre-promotion': '2024' }),
        element({ 'data-filtre-texte': 'BT EM 2022 Électroménager', 'data-filtre-cycle': '1', 'data-filtre-promotion': '2022' }),
        element({ 'data-filtre-texte': 'CAP MDF 2024 Menuiserie', 'data-filtre-cycle': '2', 'data-filtre-promotion': '2024' }),
        element({ 'data-filtre-texte': '1re année fondamentale1' }),
    ];
    const document = {
        readyState: 'complete',
        querySelectorAll: (sel) => {
            if (sel === '[data-filtre-liste]') return [champ];
            if (sel === '.ligne') return lignes;
            if (sel === '#cycle, #promo') return [cycle, promo];
            return [];
        },
        querySelector: () => null,
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/assets/js/filtre-liste.js'), 'utf8'), { document });
    const visibles = () => lignes.filter((l) => !l.masque()).map((l) => l.dataset.filtreTexte.split(' ').slice(0, 2).join(' '));
    return { champ, cycle, promo, visibles };
}

test('le texte filtre sans tenir compte des accents ni des majuscules', () => {
    const p = page();
    p.champ.value = 'electromenager';
    p.champ.declencher('input');
    assert.deepStrictEqual(p.visibles(), ['BT EM']);
});

test('les listes se combinent entre elles et avec le texte', () => {
    const p = page();
    p.promo.value = '2024';
    p.promo.declencher('change');
    assert.deepStrictEqual(p.visibles(), ['BT TFC', 'CAP MDF']);
    p.cycle.value = '2';
    p.cycle.declencher('change');
    assert.deepStrictEqual(p.visibles(), ['CAP MDF']);
    p.champ.value = 'froid';
    p.champ.declencher('input');
    assert.deepStrictEqual(p.visibles(), []);
    // Revenir à « Tous » rend les lignes, y compris les classes sans cohorte.
    p.champ.value = '';
    p.cycle.value = '';
    p.promo.value = '';
    p.promo.declencher('change');
    assert.strictEqual(p.visibles().length, 4);
});
