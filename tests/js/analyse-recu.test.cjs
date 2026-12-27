// Analyse du texte lu sur un reçu Mobile Money : node --test tests/js/
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

// Chargé comme dans le navigateur (script classique qui expose window.KalanAnalyseRecu).
const bac = { self: {} };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/assets/js/analyse-recu.js'), 'utf8'), bac);
const { analyserTexteRecu, normaliserIdRecu } = bac.self.KalanAnalyseRecu;

const NUMEROS = ['74745669', '67205736'];

// Texte réellement lu sur la photo d'un reçu Orange Money envoyé par un client.
const RECU_ORANGE_LU = `Boutique: GANAME ELECTRONIQUE
Canal: ORANGE_MONEY
Référence transfert: —
SUCCESS
Vous avez envoye 5000
FCFA au 74745669
Commission: 0 FCFA,
Votre nouveau solde
est de 24635 FCFA. ID,
C1261226.1722 A01584
OFM MALI`;

test('reçu Orange Money réel : montant envoyé, pas le solde ni la commission', () => {
    const r = analyserTexteRecu(RECU_ORANGE_LU, NUMEROS);
    assert.equal(r.montant, 5000);
    assert.equal(r.numeroDestinataire, '74745669');
    assert.equal(r.numeroConnu, true);
    assert.equal(r.canal, 'ORANGE_MONEY');
    assert.equal(r.idTransaction, normaliserIdRecu('CI261226.1722.A01584'));
});

test('exemple du scénario sur une ligne', () => {
    const r = analyserTexteRecu('Vous avez envoyé 5000 FCFA au 74745669. Commission: 0 FCFA. Votre nouveau solde est de 24635 FCFA', NUMEROS);
    assert.equal(r.montant, 5000);
});

test('formats « 5 000 », « 5.000 » et « 10.000F »', () => {
    assert.equal(analyserTexteRecu('Transfert de 15 000 FCFA vers 67 20 57 36 réussi. Frais : 150 FCFA. Nouveau solde 2.350 FCFA', NUMEROS).montant, 15000);
    assert.equal(analyserTexteRecu('Paiement de 5 000 F CFA effectué', NUMEROS).montant, 5000);
    assert.equal(analyserTexteRecu('Vous avez envoyé 5.000 XOF', NUMEROS).montant, 5000);
    const wave = analyserTexteRecu('Wave — Vous avez envoyé 10.000F à 74745669', NUMEROS);
    assert.equal(wave.montant, 10000);
    assert.equal(wave.canal, 'WAVE');
});

test('le solde et la commission ne sont jamais pris', () => {
    assert.equal(analyserTexteRecu('Votre solde est de 30000 FCFA. Paiement de 5000 FCFA effectué au 74745669', NUMEROS).montant, 5000);
    assert.equal(analyserTexteRecu('Commission 250 FCFA. Solde 12000 FCFA', NUMEROS).montant, undefined);
});

test("un numéro qui n'est pas celui du service est signalé", () => {
    const r = analyserTexteRecu('Vous avez envoyé 5000 FCFA au 76112233', NUMEROS);
    assert.equal(r.numeroDestinataire, '76112233');
    assert.equal(r.numeroConnu, false);
});

test('photo illisible : rien de deviné', () => {
    const r = analyserTexteRecu('mr ES ~~ ', NUMEROS);
    assert.equal(r.montant, undefined);
    assert.equal(r.numeroDestinataire, undefined);
    assert.equal(r.idTransaction, undefined);
});

// La version de l'application mobile (TypeScript) doit lire exactement comme celle du site.
test('application mobile : même résultat que le site', async () => {
    const mobile = await import('../../mobile/lib/analyseRecu.ts');
    const textes = [
        RECU_ORANGE_LU,
        'Transfert de 15 000 FCFA vers 67 20 57 36 réussi. Frais : 150 FCFA. Nouveau solde 2.350 FCFA',
        'Wave — Vous avez envoyé 10.000F à 74745669',
        'Votre solde est de 30000 FCFA. Paiement de 5000 FCFA effectué au 74745669',
        'Commission 250 FCFA. Solde 12000 FCFA',
        'mr ES ~~ ',
    ];
    for (const t of textes) {
        assert.deepEqual(JSON.parse(JSON.stringify(mobile.analyserTexteRecu(t, NUMEROS))), JSON.parse(JSON.stringify(analyserTexteRecu(t, NUMEROS))));
    }
});
