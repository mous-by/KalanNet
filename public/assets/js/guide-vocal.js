/*
 * Explication pas à pas lue à voix haute (partials/guide-vocal.blade.php).
 * Synthèse vocale du navigateur (speechSynthesis) dans la langue choisie, gratuite, avec la voix la plus naturelle
 * disponible pour cette langue (voir voixPour).
 * Une étape = une lecture : l'étape lue est surlignée, et un clic sur une étape reprend la lecture à partir d'elle.
 */
(function () {
    'use strict';

    const synthese = 'speechSynthesis' in window ? window.speechSynthesis : null;
    let guideActif = null;

    // Voix de la langue, la plus naturelle d'abord : voix en ligne de Chrome (« Google français »), voix « Natural » ou
    // « Online » d'Edge, voix « Premium » ou « Enhanced » d'Apple. eSpeak (Linux), robotique et peu compréhensible,
    // ne vient qu'en dernier.
    function voixPour(langue) {
        if (!synthese) return null;
        const prefixe = langue.split('-')[0].toLowerCase();
        const candidates = synthese.getVoices().filter((v) => v.lang && v.lang.toLowerCase().replace('_', '-').startsWith(prefixe));
        const note = (v) => {
            const nom = (v.name || '').toLowerCase();
            let n = 0;
            if (/google|natural|online|neural|premium|enhanced|siri/.test(nom)) n += 100;
            if (!v.localService) n += 20;
            if (v.lang.toLowerCase() === langue.toLowerCase()) n += 10;
            if (v.default) n += 5;
            if (/espeak|mbrola|pico/.test(nom)) n -= 100;
            return n;
        };
        return candidates.sort((a, b) => note(b) - note(a))[0] || null;
    }

    // Chrome charge la liste des voix après la page : on l'attend une fois (au plus 1,5 s).
    function quandVoixPretes(suite) {
        if (!synthese || synthese.getVoices().length) { suite(); return; }
        let fait = false;
        const lancer = () => { if (!fait) { fait = true; suite(); } };
        synthese.addEventListener('voiceschanged', lancer, { once: true });
        setTimeout(lancer, 1500);
    }

    function initialiser(racine) {
        const textes = JSON.parse(racine.dataset.textes || '{}');
        const libelles = JSON.parse(racine.dataset.libelles || '{}');
        const variantes = racine.dataset.variantes ? JSON.parse(racine.dataset.variantes) : null;
        const langue = racine.dataset.langue || document.documentElement.lang || 'fr-FR';
        const carte = racine.querySelector('[data-guide-carte]');
        const liste = racine.querySelector('[data-guide-etapes]');
        const titre = racine.querySelector('[data-guide-titre]');
        const message = racine.querySelector('[data-guide-message]');
        const boutonPause = racine.querySelector('[data-guide-pause]');
        const etat = { etapes: [], index: 0, enLecture: false, enPause: false, utterance: null };

        function cleCourante() {
            if (variantes && racine.dataset.selon) {
                const coche = document.querySelector(racine.dataset.selon + ':checked');
                if (coche && variantes[coche.value]) return variantes[coche.value];
            }
            return racine.dataset.defaut;
        }

        function afficher() {
            const guide = textes[cleCourante()] || { titre: '', etapes: [] };
            titre.textContent = guide.titre;
            etat.etapes = guide.etapes;
            liste.innerHTML = '';
            guide.etapes.forEach((texte, i) => {
                const li = document.createElement('li');
                li.textContent = texte;
                li.title = (libelles.etape || '') + ' ' + (i + 1);
                li.addEventListener('click', () => lire(i));
                liste.appendChild(li);
            });
        }

        function surligner(i) {
            liste.querySelectorAll('li').forEach((li, n) => li.classList.toggle('guide-en-cours', n === i));
            const li = liste.children[i];
            if (li && li.scrollIntoView) li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }

        function majBoutonPause() {
            boutonPause.querySelector('span').textContent = etat.enPause ? libelles.reprendre : libelles.pause;
            boutonPause.querySelector('i').className = etat.enPause ? 'bi bi-play-fill me-1' : 'bi bi-pause-fill me-1';
            boutonPause.disabled = !synthese;
        }

        function arreter() {
            etat.enLecture = false;
            etat.enPause = false;
            if (synthese) synthese.cancel();
            surligner(-1);
            majBoutonPause();
        }

        function direEtape(i) {
            if (!etat.enLecture || i >= etat.etapes.length) { arreter(); return; }
            etat.index = i;
            surligner(i);
            const u = new SpeechSynthesisUtterance(etat.etapes[i]);
            u.lang = langue;
            const voix = voixPour(langue);
            if (voix) u.voice = voix;
            u.rate = 0.9;
            u.onend = () => { if (etat.utterance === u && etat.enLecture && !etat.enPause) direEtape(i + 1); };
            u.onerror = (e) => { if (etat.utterance === u && e.error !== 'interrupted' && e.error !== 'canceled') arreter(); };
            etat.utterance = u; // gardée : Chrome peut sinon l'abandonner en cours de lecture
            synthese.speak(u);
        }

        function lire(depuis) {
            if (guideActif && guideActif !== controle) guideActif.arreter();
            guideActif = controle;
            carte.classList.remove('d-none');
            if (!synthese) {
                message.textContent = libelles.sans_voix;
                message.classList.remove('d-none');
                majBoutonPause();
                return;
            }
            synthese.cancel();
            quandVoixPretes(() => {
                const voix = voixPour(langue);
                message.textContent = voix ? (libelles.voix || 'Voix') + ' : ' + voix.name : libelles.voix_absente;
                message.classList.remove('d-none');
                etat.enLecture = true;
                etat.enPause = false;
                majBoutonPause();
                direEtape(depuis || 0);
            });
        }

        const controle = { arreter };

        afficher();
        if (variantes && racine.dataset.selon) {
            document.querySelectorAll(racine.dataset.selon).forEach((radio) => radio.addEventListener('change', () => {
                const relire = etat.enLecture;
                arreter();
                afficher();
                if (relire) lire(0);
            }));
        }

        racine.querySelector('[data-guide-ecouter]').addEventListener('click', () => { afficher(); lire(0); });
        racine.querySelector('[data-guide-arreter]').addEventListener('click', arreter);
        racine.querySelector('[data-guide-fermer]').addEventListener('click', () => { arreter(); carte.classList.add('d-none'); });
        boutonPause.addEventListener('click', () => {
            if (!synthese || !etat.enLecture) { lire(etat.index); return; }
            if (etat.enPause) {
                // Reprise : relire l'étape en cours (resume() est peu fiable sur Android).
                etat.enPause = false;
                synthese.cancel();
                majBoutonPause();
                direEtape(etat.index);
            } else {
                etat.enPause = true;
                synthese.cancel();
                majBoutonPause();
            }
        });
    }

    window.addEventListener('pagehide', () => { if (synthese) synthese.cancel(); });

    function demarrer() {
        document.querySelectorAll('[data-guide-vocal]').forEach(initialiser);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', demarrer);
    else demarrer();
})();
