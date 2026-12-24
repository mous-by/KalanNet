{{--
    Trimestre de 6e année (Fondamental I) : une note au-dessus de 10 ouvre une fenêtre qui rappelle la saisie sur 10
    et le coefficient de la matière (appliqué par KalanNet au calcul), et propose de ramener la note sur 10.
    window.KalanAideSurDix({ valeur, matiere, coef, cible, convertir(note) }).
--}}
<script>
window.KalanAideSurDix = window.KalanAideSurDix || function (o) {
    const coef = Number(o.coef) || 1;
    const valeur = Number(o.valeur);
    const nombre = (n) => (Math.round(n * 100) / 100).toLocaleString('fr-FR');
    const echapper = (t) => { const s = document.createElement('span'); s.textContent = t ?? ''; return s.innerHTML; };
    const matiere = o.matiere ? `<b>${echapper(o.matiere)}</b>` : 'cette matière';
    const exemple = coef > 1 ? ` Par exemple, 8/10 compte pour ${nombre(8 * coef)} dans la moyenne.` : '';
    const convertible = coef > 1 && valeur > 10 && valeur <= 10 * coef;
    const html = `<p class="mb-2">Au trimestre de 6e année, les notes se saisissent <b>sur 10</b> (vous avez saisi ${nombre(valeur)}).</p>`
        + `<p class="mb-2">Pour ${matiere}, le coefficient est <b>${nombre(coef)}</b> : KalanNet multiplie lui-même la note par ce coefficient.${exemple}</p>`
        + (convertible ? `<p class="mb-0">Si vous avez noté sur ${nombre(10 * coef)}, la note sur 10 est ${nombre(valeur)} ÷ ${nombre(coef)} = <b>${nombre(valeur / coef)}</b>.</p>` : '<p class="mb-0">Corrigez la note : un nombre de 0 à 10.</p>');
    const fin = (note) => { if (typeof o.convertir === 'function') o.convertir(note); };
    if (!window.Swal) { window.alert(html.replace(/<[^>]+>/g, '')); fin(null); return; }
    window.Swal.fire({
        icon: 'info', title: 'Note sur 10', html,
        target: o.cible || 'body',
        showCancelButton: convertible,
        confirmButtonText: convertible ? `Mettre ${nombre(valeur / coef)}` : 'Corriger la note',
        cancelButtonText: 'Corriger moi-même',
    }).then((r) => fin(convertible && r.isConfirmed ? Math.round((valeur / coef) * 100) / 100 : null));
};
</script>
