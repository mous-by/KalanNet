/*
 * Confirmations de KalanNet : fenêtre SweetAlert plutôt que la boîte native du navigateur.
 *
 * - Formulaire : <form data-confirm="Supprimer ce module ?" [data-confirm-text="détail"] [data-confirm-danger]>
 * - Bouton d'envoi : <button data-confirm="…"> (seul ce bouton demande confirmation)
 * - Lien : <a href="…" data-confirm="…">
 * - En JavaScript : KalanConfirm('Titre', { texte, danger, oui, non }).then((ok) => { … })
 *
 * Sans SweetAlert (réseau coupé), la boîte native prend le relais : l'action reste protégée.
 */
(function () {
    'use strict';

    function estDanger(titre, options) {
        if (options && typeof options.danger === 'boolean') return options.danger;
        return /supprim|retir|annul|archiv|effac|définitiv|definitiv|réinitialis|reinitialis/i.test(titre || '');
    }

    function KalanConfirm(titre, options) {
        options = options || {};
        var danger = estDanger(titre, options);
        if (typeof window.Swal === 'undefined') {
            return Promise.resolve(window.confirm(options.texte ? titre + '\n\n' + options.texte : titre));
        }

        return window.Swal.fire({
            title: titre,
            text: options.texte || undefined,
            icon: danger ? 'warning' : 'question',
            showCancelButton: true,
            confirmButtonText: options.oui || (danger ? 'Oui, continuer' : 'Oui'),
            cancelButtonText: options.non || 'Non',
            confirmButtonColor: danger ? '#dc3545' : '#198754',
            cancelButtonColor: '#6c757d',
            reverseButtons: true,
            focusCancel: danger,
        }).then(function (r) { return !!r.isConfirmed; });
    }

    window.KalanConfirm = KalanConfirm;

    function options(element) {
        return {
            texte: element.dataset.confirmText || '',
            danger: element.hasAttribute('data-confirm-danger') ? true : undefined,
            oui: element.dataset.confirmOui || '',
            non: element.dataset.confirmNon || '',
        };
    }

    // Formulaires et boutons d'envoi : en phase de capture, avant les autres écouteurs de la page.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        // event.submitter manque sur les navigateurs anciens : dernier bouton cliqué du formulaire.
        var envoyeur = event.submitter || form.kalanDernierBouton || null;
        form.kalanDernierBouton = null;
        var bouton = envoyeur && envoyeur.dataset && envoyeur.dataset.confirm ? envoyeur : null;
        var source = bouton || (form.dataset.confirm ? form : null);
        if (!source || form.dataset.confirmOk === '1') {
            delete form.dataset.confirmOk;
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        KalanConfirm(source.dataset.confirm, options(source)).then(function (ok) {
            if (!ok) return;
            // Tour suivant : un envoi relancé pendant celui qu'on vient d'arrêter serait ignoré par le navigateur.
            setTimeout(function () { envoyer(form, envoyeur && envoyeur.form === form ? envoyeur : null); }, 0);
        });
    }, true);

    /** Relance l'envoi confirmé, avec le bouton cliqué (son nom et sa valeur partent avec le formulaire). */
    function envoyer(form, bouton) {
        form.dataset.confirmOk = '1';
        if (form.requestSubmit) {
            form.requestSubmit(bouton || undefined);
        } else {
            if (bouton && bouton.name) {
                var champ = document.createElement('input');
                champ.type = 'hidden';
                champ.name = bouton.name;
                champ.value = bouton.value;
                form.appendChild(champ);
            }
            delete form.dataset.confirmOk;
            form.submit();
        }
        // Formulaire ouvert dans un autre onglet (target="_blank") : la page reste, on redemandera la prochaine fois.
        setTimeout(function () { delete form.dataset.confirmOk; }, 1000);
    }

    // Liens et boutons hors formulaire.
    document.addEventListener('click', function (event) {
        var cible = event.target && event.target.nodeType === 1 ? event.target : event.target.parentElement;
        var envoi = cible && cible.closest ? cible.closest('button, input[type="submit"]') : null;
        if (envoi && envoi.form && (envoi.type === 'submit' || envoi.type === 'image')) {
            envoi.form.kalanDernierBouton = envoi;
            return; // confirmé à l'envoi du formulaire
        }
        var element = cible && cible.closest ? cible.closest('a[data-confirm], button[data-confirm]') : null;
        if (!element || element.dataset.confirmOk === '1') {
            if (element) delete element.dataset.confirmOk;
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        KalanConfirm(element.dataset.confirm, options(element)).then(function (ok) {
            if (!ok) return;
            if (element.tagName === 'A' && element.href) {
                if (element.target === '_blank') window.open(element.href, '_blank', 'noopener');
                else window.location.href = element.href;
            } else {
                element.dataset.confirmOk = '1';
                element.click();
            }
        });
    }, true);
})();
