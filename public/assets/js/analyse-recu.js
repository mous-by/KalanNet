/**
 * Analyse du texte lu sur un reçu Mobile Money (Orange Money, Wave, MobiCash) : montant envoyé,
 * numéro qui a reçu l'argent et identifiant de la transaction.
 * Même logique que l'application mobile (mobile/lib/analyseRecu.ts) : toute correction se fait des deux côtés.
 * Fichier utilisable dans le navigateur (window.KalanAnalyseRecu) et dans les tests (node).
 */
(function (racine, fabrique) {
    if (typeof module === 'object' && module.exports) {
        module.exports = fabrique();
    } else {
        racine.KalanAnalyseRecu = fabrique();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var MOT_A_EVITER = /(solde|balance|commission|frais|fee|taxe)\W*(?:\w+\W+){0,4}$/i;
    var MOT_ENVOI = /(envoy|transf|pay[ée]|paiement|montant|d[ée]bit|re[çc]u|depot|d[ée]p[ôo]t)/i;

    function versNombre(brut) {
        // « 5 000 », « 5.000 », « 5,000 » ou « 5000,00 » => 5000
        var sansDecimales = String(brut).trim().replace(/[.,]\d{1,2}$/, '');
        var chiffres = sansDecimales.replace(/[\s.,]/g, '');
        if (!/^\d+$/.test(chiffres)) return undefined;
        var n = Number(chiffres);
        return n > 0 ? n : undefined;
    }

    function chiffresSeuls(s) {
        return String(s).replace(/\D/g, '');
    }

    /** Identifiant comparable malgré les erreurs de lecture courantes (O/0, I/1, espaces, points). */
    function normaliserIdRecu(id) {
        return String(id).toUpperCase().replace(/[^A-Z0-9]/g, '').replace(/O/g, '0').replace(/[IL]/g, '1');
    }

    function analyserTexteRecu(texteBrut, numerosService) {
        numerosService = numerosService || [];
        var texte = String(texteBrut || '').replace(/\s+/g, ' ').trim();
        var resultat = { numeroConnu: false, texte: texteBrut || '' };

        // Montant envoyé : un nombre suivi de FCFA / F CFA / XOF / F, qui n'est ni le solde ni les frais.
        var motif = /(\d{1,3}(?:[ .,]\d{3})+|\d+)(?:[.,]\d{1,2})?\s*(?:F\s?CFA|FCFA|XOF|F)(?![A-Za-z])/gi;
        var candidats = [];
        var m;
        while ((m = motif.exec(texte)) !== null) {
            var avant = texte.slice(Math.max(0, m.index - 40), m.index);
            var valeur = versNombre(m[1]);
            if (valeur !== undefined && !MOT_A_EVITER.test(avant)) {
                candidats.push({ valeur: valeur, avant: avant });
            }
        }
        var prefere = candidats.filter(function (c) { return MOT_ENVOI.test(c.avant); })[0] || candidats[0];
        if (prefere) resultat.montant = prefere.valeur;

        // Numéro destinataire : d'abord l'un des numéros du service, même écrit « 74 74 56 69 ».
        for (var i = 0; i < numerosService.length; i++) {
            var ch = chiffresSeuls(numerosService[i]).slice(-8);
            if (ch.length < 8) continue;
            if (new RegExp(ch.split('').join('[\\s.]?')).test(texte)) {
                resultat.numeroDestinataire = ch;
                resultat.numeroConnu = true;
                break;
            }
        }
        if (!resultat.numeroDestinataire) {
            var n = texte.match(/(?:\bau|\bà|\ba|\bvers|\bto|destinataire|b[ée]n[ée]ficiaire)\s*:?\s*(?:\+?223\s?)?((?:\d[\s.]?){8})(?!\d)/i);
            if (n) resultat.numeroDestinataire = chiffresSeuls(n[1]);
        }

        // Identifiant de transaction : « ID: CI261226.1722.A01584 », « Trans ID », « Réf ».
        // Il doit contenir au moins 3 chiffres ; lu à moitié (moins de 12 caractères), il est ignoré.
        var JETON = '([A-Z0-9][A-Z0-9.,\\-]{5,}(?:\\s[A-Z0-9.,\\-]*\\d[A-Z0-9.,\\-]*)?)';
        var motsCles = ['trans(?:action)?\\s*id', 'id', 'r[ée]f(?:[ée]rence)?(?:\\s*transfert)?'];
        for (var j = 0; j < motsCles.length; j++) {
            var t = texte.match(new RegExp('\\b' + motsCles[j] + '\\s*[:.,]?\\s*' + JETON, 'i'));
            if (!t) continue;
            var normalise = normaliserIdRecu(t[1]);
            if (normalise.length >= 12 && (normalise.match(/\d/g) || []).length >= 3) {
                resultat.idTransaction = normalise;
                break;
            }
        }

        if (/orange|\bOFM\b|\bOM\b/i.test(texte)) resultat.canal = 'ORANGE_MONEY';
        else if (/wave/i.test(texte)) resultat.canal = 'WAVE';
        else if (/moov|mobicash|malitel/i.test(texte)) resultat.canal = 'MOBICASH';

        return resultat;
    }

    return { analyserTexteRecu: analyserTexteRecu, normaliserIdRecu: normaliserIdRecu };
});
