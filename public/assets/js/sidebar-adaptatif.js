/*
 * Menu adaptatif (téléphone et tablette : ≤ 1025 px, ou tactile jusqu'à 1400 px) : barre d'icônes qui
 * s'ouvre au survol de la souris ou au premier toucher, et se referme quand
 * la souris sort, quand on touche ailleurs ou quand on change de page.
 * Sur ordinateur, le comportement d'origine (app.js) est gardé.
 */
(function () {
    'use strict';

    var petitEcran = window.matchMedia('(max-width: 1025px), (hover: none) and (pointer: coarse) and (max-width: 1400px)');
    var wrapper = document.querySelector('.wrapper');
    var menu = document.querySelector('.sidebar-wrapper');
    if (!wrapper || !menu) return;

    var minuterie = null;
    var ouvrir = function () {
        clearTimeout(minuterie);
        wrapper.classList.add('sidebar-hovered');
    };
    var fermer = function () {
        clearTimeout(minuterie);
        wrapper.classList.remove('sidebar-hovered');
    };
    var estOuvert = function () { return wrapper.classList.contains('sidebar-hovered'); };

    // Passage d'un écran à l'autre (rotation, fenêtre redimensionnée) : état propre.
    var appliquer = function () {
        if (petitEcran.matches) {
            wrapper.classList.remove('toggled');
            fermer();
        }
    };
    appliquer();
    if (petitEcran.addEventListener) petitEcran.addEventListener('change', appliquer);
    else if (petitEcran.addListener) petitEcran.addListener(appliquer);

    // Souris : survol = ouvert, sortie = fermé (petit délai pour ne pas clignoter).
    menu.addEventListener('pointerenter', function (e) {
        if (petitEcran.matches && e.pointerType === 'mouse') ouvrir();
    });
    menu.addEventListener('pointerleave', function (e) {
        if (!petitEcran.matches || e.pointerType !== 'mouse') return;
        clearTimeout(minuterie);
        minuterie = setTimeout(fermer, 250);
    });

    // Doigt (ou stylet) : le premier toucher sur le menu replié l'ouvre seulement,
    // sans suivre le lien touché ; les touchers suivants fonctionnent normalement.
    var dernierPointeur = 'mouse';
    menu.addEventListener('pointerdown', function (e) { dernierPointeur = e.pointerType || 'mouse'; }, true);
    // Navigateurs anciens sans événements « pointer » : le toucher se reconnaît à touchstart.
    menu.addEventListener('touchstart', function () { dernierPointeur = 'touch'; }, { capture: true, passive: true });
    menu.addEventListener('click', function (e) {
        if (!petitEcran.matches || estOuvert() || dernierPointeur === 'mouse') return;
        e.preventDefault();
        e.stopPropagation();
        ouvrir();
    }, true);

    // Toucher ailleurs (voile compris) : fermé.
    var toucherAilleurs = function (e) {
        if (!petitEcran.matches || !estOuvert()) return;
        if (!menu.contains(e.target)) {
            fermer();
            if (e.type === 'pointerdown' && e.target.closest && e.target.closest('.overlay')) e.preventDefault();
        }
    };
    document.addEventListener('pointerdown', toucherAilleurs, true);
    if (!window.PointerEvent) document.addEventListener('touchstart', toucherAilleurs, { capture: true, passive: true });
    var voile = document.querySelector('.wrapper > .overlay');
    if (voile) {
        voile.addEventListener('click', function (e) {
            if (!petitEcran.matches) return;
            e.stopImmediatePropagation();
            wrapper.classList.remove('toggled');
            fermer();
        }, true);
    }

    // Touche Échap : fermé.
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && petitEcran.matches && estOuvert()) fermer();
    });

    // Un lien de page suivi : on referme (utile quand la page est remplacée sans rechargement).
    menu.addEventListener('click', function (e) {
        if (!petitEcran.matches || !estOuvert()) return;
        var lien = e.target.closest ? e.target.closest('a[href]') : null;
        if (lien && !lien.classList.contains('has-arrow') && lien.getAttribute('href') !== '#' && lien.getAttribute('href').indexOf('javascript') !== 0) {
            setTimeout(fermer, 150);
        }
    });
})();
