/**
 * Lecture de la photo du reçu Mobile Money dans le navigateur de l'école (tesseract.js, fichiers servis par
 * le site dans /ocr : la photo ne part vers aucun service extérieur) et comparaison avec la somme due,
 * calculée par le serveur et portée par chaque formule (data-du, data-detail).
 *
 * - montant lu inférieur au dû : message de refus, envoi bloqué, lien « Le montant lu est faux ? » ;
 * - montant égal ou supérieur : message vert ;
 * - photo illisible : message jaune, l'envoi reste possible (le SupAdmin vérifiera).
 * Le serveur refait toujours la comparaison : ce script n'est qu'une aide.
 */
(function () {
    'use strict';

    var DELAI_MAX_MS = 60000;
    var travailleur = null;

    function chargerMoteur() {
        if (window.Tesseract) return Promise.resolve(window.Tesseract);
        return new Promise(function (ok, ko) {
            var s = document.createElement('script');
            s.src = '/ocr/tesseract.min.js';
            s.onload = function () { ok(window.Tesseract); };
            s.onerror = ko;
            document.head.appendChild(s);
        });
    }

    function obtenirTravailleur() {
        if (!travailleur) {
            travailleur = chargerMoteur().then(function (T) {
                return T.createWorker('fra', 1, { workerPath: '/ocr/worker.min.js', corePath: '/ocr', langPath: '/ocr', gzip: false });
            }).catch(function (e) { travailleur = null; throw e; });
        }
        return travailleur;
    }

    /** Réduit les grandes photos (2 000 px au plus) et agrandit ×2 les petites captures. */
    function preparerImage(fichier) {
        if (!window.createImageBitmap) return Promise.resolve(fichier);
        return createImageBitmap(fichier).then(function (image) {
            var plusGrand = Math.max(image.width, image.height);
            var echelle = plusGrand > 2000 ? 2000 / plusGrand : plusGrand < 1000 ? 2 : 1;
            if (echelle === 1) return fichier;
            var canvas = document.createElement('canvas');
            canvas.width = Math.round(image.width * echelle);
            canvas.height = Math.round(image.height * echelle);
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            return canvas;
        }).catch(function () { return fichier; });
    }

    /** Montant lu sur la photo, ou null (illisible, erreur, trop long). Ne lève jamais d'erreur. */
    function lireMontant(fichier) {
        var lecture = obtenirTravailleur().then(function (w) {
            return preparerImage(fichier).then(function (source) { return w.recognize(source); });
        }).then(function (r) {
            var analyse = window.KalanAnalyseRecu.analyserTexteRecu((r && r.data && r.data.text) || '');
            return analyse.montant || null;
        }).catch(function () { return null; });
        var delai = new Promise(function (ok) { setTimeout(function () { ok(null); }, DELAI_MAX_MS); });
        return Promise.race([lecture, delai]);
    }

    function fcfa(n) {
        return Math.round(n).toLocaleString('fr-FR').replace(/\u202f|\u00a0/g, ' ') + ' FCFA';
    }

    function brancher(form) {
        var wrapper = form.querySelector('.js-receipt-wrapper');
        var fileInput = form.querySelector('.js-receipt-input');
        var choix = form.querySelector('select[name="offre_id"]');
        if (!wrapper || !fileInput || !choix) return;

        var champLu = document.createElement('input');
        champLu.type = 'hidden'; champLu.name = 'montant_lu';
        var champConteste = document.createElement('input');
        champConteste.type = 'hidden'; champConteste.name = 'montant_conteste'; champConteste.value = '0';
        form.appendChild(champLu); form.appendChild(champConteste);

        var zone = document.createElement('div');
        zone.className = 'small mt-2 d-none';
        zone.setAttribute('role', 'status');
        zone.setAttribute('aria-live', 'polite');
        wrapper.appendChild(zone);

        var boutons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
        var etat = { lecture: false, lu: null, conteste: false, numero: 0 };

        function bloquer(oui) {
            boutons.forEach(function (b) { b.disabled = oui; });
        }

        function afficher(classe, html) {
            zone.className = 'small mt-2 alert py-2 px-3 mb-0 ' + classe;
            zone.innerHTML = html;
        }

        function evaluer() {
            if (etat.lecture) return;
            var option = choix.options[choix.selectedIndex];
            var du = option && option.dataset.du ? parseInt(option.dataset.du, 10) : null;
            var detail = option && option.dataset.detail ? option.dataset.detail : '';
            champLu.value = etat.lu !== null ? String(etat.lu) : '';
            champConteste.value = etat.conteste ? '1' : '0';

            if (!fileInput.files || !fileInput.files[0]) {
                zone.className = 'd-none'; zone.innerHTML = ''; bloquer(false);
                return;
            }
            if (etat.lu === null) {
                afficher('alert-warning', '<i class="bi bi-exclamation-triangle me-1"></i>Montant non lu : le SupAdmin vérifiera votre reçu.');
                bloquer(false);
                return;
            }
            if (du === null) {
                afficher('alert-light border', 'Montant lu : ' + fcfa(etat.lu) + '. Choisissez la formule pour le comparer au montant à payer.');
                bloquer(false);
                return;
            }
            if (etat.lu >= du) {
                afficher('alert-success', '<i class="bi bi-check-circle me-1"></i>Montant lu : ' + fcfa(etat.lu) + ' ✓');
                bloquer(false);
                return;
            }
            if (etat.conteste) {
                afficher('alert-warning', '<i class="bi bi-flag me-1"></i>Lecture contestée : votre demande sera envoyée et le SupAdmin comparera avec la photo.');
                bloquer(false);
                return;
            }
            afficher('alert-danger',
                'Le reçu montre <strong>' + fcfa(etat.lu) + '</strong>, mais le montant à payer est de <strong>' + fcfa(du) + '</strong>'
                + (detail ? ' (' + detail.replace(/</g, '&lt;') + ')' : '') + '. '
                + 'Envoyez le complément ou choisissez la formule qui correspond à votre paiement.'
                + '<div class="mt-1"><a href="#" class="link-danger fw-semibold js-montant-faux">Le montant lu est faux ?</a></div>');
            bloquer(true);
            zone.querySelector('.js-montant-faux').addEventListener('click', function (e) {
                e.preventDefault();
                etat.conteste = true;
                evaluer();
            });
        }

        fileInput.addEventListener('change', function () {
            etat.lu = null; etat.conteste = false;
            var fichier = fileInput.files && fileInput.files[0];
            if (!fichier) { evaluer(); return; }
            var numero = ++etat.numero;
            etat.lecture = true;
            bloquer(true);
            afficher('alert-info', '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Lecture du reçu en cours…');
            lireMontant(fichier).then(function (montant) {
                if (numero !== etat.numero) return; // une autre photo a été choisie entre-temps
                etat.lecture = false;
                etat.lu = montant;
                evaluer();
            });
        });
        choix.addEventListener('change', function () { etat.conteste = false; evaluer(); });
        var retirer = wrapper.querySelector('.js-btn-remove-receipt');
        if (retirer) retirer.addEventListener('click', function () { etat.numero++; etat.lecture = false; etat.lu = null; setTimeout(evaluer, 0); });

        form.addEventListener('submit', function (e) {
            if (etat.lecture) { e.preventDefault(); }
        });
    }

    window.KalanLectureRecu = { lireMontant: lireMontant };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form').forEach(function (form) {
            if (form.querySelector('.js-receipt-wrapper') && form.querySelector('select[name="offre_id"]')) brancher(form);
        });
    });
})();
