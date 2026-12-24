{{-- Onglets mémorisés : l'ancre de l'adresse (#cohortes…) choisit l'onglet, sinon le dernier ouvert sur cette page ;
     après un enregistrement (retour sur la page), on retrouve donc l'onglet où l'on était. --}}
@once
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('[data-onglets]').forEach(function (barre) {
                    const cle = 'onglet:' + barre.dataset.onglets;
                    const boutons = Array.from(barre.querySelectorAll('[data-bs-toggle="tab"]'));
                    const ouvrir = function (cible) {
                        const bouton = boutons.find(b => b.dataset.bsTarget === cible);
                        if (bouton && window.bootstrap) { bootstrap.Tab.getOrCreateInstance(bouton).show(); return true; }
                        return false;
                    };
                    boutons.forEach(function (b) {
                        b.addEventListener('shown.bs.tab', function () {
                            boutons.forEach(x => x.classList.toggle('theme-pill-active', x === b));
                            try { localStorage.setItem(cle, b.dataset.bsTarget); } catch (e) {}
                            history.replaceState(null, '', b.dataset.bsTarget);
                        });
                    });
                    if (!(location.hash && ouvrir(location.hash))) {
                        try { const memo = localStorage.getItem(cle); if (memo) ouvrir(memo); } catch (e) {}
                    }
                });
            });
        </script>
    @endpush
@endonce
