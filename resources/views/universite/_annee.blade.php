{{-- Choix de l'année universitaire (garde les autres paramètres de la page). --}}
<form method="GET" class="d-flex align-items-center gap-2">
    @foreach(request()->except('annee') as $cle => $valeur)
        @if(is_scalar($valeur))<input type="hidden" name="{{ $cle }}" value="{{ $valeur }}">@endif
    @endforeach
    <label for="choix_annee" class="small fw-bold text-muted text-uppercase mb-0">Année universitaire</label>
    <select id="choix_annee" name="annee" class="form-select form-select-sm w-auto" data-sans-recherche onchange="this.form.submit()">
        @foreach($annees ?? \App\Support\AnneeAffichee::annees() as $a)
            <option value="{{ $a->id_anneeScolaire }}" @selected($annee && (int) $annee->id_anneeScolaire === (int) $a->id_anneeScolaire)>{{ $a->annee }}</option>
        @endforeach
    </select>
</form>
