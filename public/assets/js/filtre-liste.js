/*
 * Filtre immédiat d'une liste (partials/filtre-liste.blade.php) : à chaque lettre tapée, seuls les éléments dont le
 * texte contient la recherche restent affichés. Accents et majuscules ignorés ; plusieurs mots = tous présents.
 *   <input data-filtre-liste=".ligne-module" data-filtre-compteur="#compteur">
 * Un élément peut fixer le texte cherché avec data-filtre-texte (sinon tout son texte).
 * Un groupe (data-filtre-groupe) est masqué quand aucun de ses éléments ne reste visible.
 */
(function () {
    'use strict';

    const normaliser = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    function appliquer(champ) {
        const mots = normaliser(champ.value).split(/\s+/).filter(Boolean);
        const elements = document.querySelectorAll(champ.dataset.filtreListe);
        let visibles = 0;
        elements.forEach((el) => {
            const texte = normaliser(el.dataset.filtreTexte || el.textContent);
            const ok = mots.every((m) => texte.includes(m));
            el.classList.toggle('filtre-liste-masque', !ok);
            if (ok) visibles++;
        });
        document.querySelectorAll('[data-filtre-groupe]').forEach((groupe) => {
            const enfants = [...groupe.querySelectorAll(champ.dataset.filtreListe)];
            if (enfants.length) groupe.classList.toggle('filtre-liste-masque', !enfants.some((e) => !e.classList.contains('filtre-liste-masque')));
        });
        const compteur = champ.dataset.filtreCompteur ? document.querySelector(champ.dataset.filtreCompteur) : null;
        if (compteur) {
            compteur.textContent = mots.length ? (visibles ? `${visibles} sur ${elements.length}` : 'Aucun résultat') : '';
            compteur.classList.toggle('text-danger', mots.length > 0 && visibles === 0);
        }
    }

    function demarrer() {
        document.querySelectorAll('[data-filtre-liste]').forEach((champ) => {
            champ.addEventListener('input', () => appliquer(champ));
            // Échap vide le filtre ; Entrée ne soumet pas le formulaire qui l'entoure.
            champ.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && champ.value) { e.preventDefault(); champ.value = ''; appliquer(champ); }
                if (e.key === 'Enter') e.preventDefault();
            });
            if (champ.value) appliquer(champ);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', demarrer);
    else demarrer();
})();
