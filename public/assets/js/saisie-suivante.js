/*
 * Saisie des notes : passer tout seul à l'élève suivant dès que la note est complète.
 * Une note est complète quand elle ne peut plus s'allonger sans dépasser le barème :
 * sur 20, « 15 » (150 > 20) passe seul, « 2 » attend (20 est possible) ; sur 100, « 65 » passe, « 10 » attend.
 * Une note à virgule passe dès le premier chiffre après la virgule. Sinon : touche Entrée.
 * Le choix (interrupteur) est gardé dans le navigateur, le même pour toutes les saisies.
 */
(function () {
    var CLE = 'kalannet_saisie_auto_suivant';
    var PAUSE = 450; // laisse le temps de taper la virgule de « 12,5 »

    function lire(input) {
        if (input.validity && input.validity.badInput) return null;
        var v = String(input.value || '').trim().replace(',', '.');
        if (v === '' || isNaN(Number(v))) return null;
        return v;
    }

    function complete(input, max) {
        var v = lire(input);
        if (v === null) return false;
        var x = Number(v);
        max = Number(max) || 20;
        if (x < 0 || x > max) return false;
        return /\.\d/.test(v) || x * 10 > max;
    }

    function actif() {
        try { return localStorage.getItem(CLE) !== '0'; } catch (e) { return true; }
    }

    // Interrupteur : coché par défaut, mémorisé.
    function interrupteur(case_) {
        if (!case_) return;
        case_.checked = actif();
        case_.addEventListener('change', function () {
            try { localStorage.setItem(CLE, case_.checked ? '1' : '0'); } catch (e) {}
        });
    }

    /*
     * conteneur : élément qui contient les cases ; selecteur : les cases de note ;
     * max(input) : le barème ; suivant(input) : aller à la case suivante.
     */
    function surveiller(options) {
        var attente = null;
        options.conteneur.addEventListener('input', function (e) {
            var input = e.target;
            if (!input.matches || !input.matches(options.selecteur)) return;
            clearTimeout(attente);
            if (!actif() || !complete(input, options.max(input))) return;
            attente = setTimeout(function () {
                if (document.activeElement === input && complete(input, options.max(input))) options.suivant(input);
            }, PAUSE);
        });
        options.conteneur.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.matches && e.target.matches(options.selecteur)) clearTimeout(attente);
        });
    }

    function heure() {
        var d = new Date();
        return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    }

    window.KalanSaisieSuivante = { complete: complete, actif: actif, interrupteur: interrupteur, surveiller: surveiller, heure: heure };
})();
