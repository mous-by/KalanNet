@extends('layouts.app')

@section('content')
<div class="d-flex align-items-center gap-2 mb-3">
    <a href="{{ route('appels-epreuves.index', ['id_classe' => $appel->id_classe, 'id_annee_scolaire' => $appel->id_annee_scolaire]) }}" class="btn btn-sm btn-outline-secondary" title="Retour">
        <i class="bi bi-arrow-left"></i>
    </a>
    <h5 class="fw-bold mb-0">Modifier l'appel</h5>
</div>

@if($errors->any())
    <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('appels-epreuves.update', $appel->id_controle_eleve) }}">
    @csrf
    @method('PUT')
    <div class="card theme-card shadow-sm mb-4">
        <div class="card-header theme-header">
            <h5 class="fw-bold mb-0"><i class="bi bi-pencil-square me-2"></i>{{ $appel->classe?->nom_classe }} — {{ $appel->matiere?->nom_matiere }} — {{ $appel->trimestre?->nom_trimestre }}</h5>
        </div>
        <div class="card-body row g-3">
            <div class="col-md-3">
                <label class="form-label fw-bold">Date</label>
                <input type="date" name="date" class="form-control" value="{{ old('date', $appel->date?->format('Y-m-d')) }}" required>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold">Libellé</label>
                <input name="libelle" class="form-control" value="{{ old('libelle', $appel->libelle) }}" required maxlength="255">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Début</label>
                <input type="time" name="heure_debut" class="form-control" value="{{ old('heure_debut', substr((string) $appel->heure_debut, 0, 5)) }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Fin</label>
                <input type="time" name="heure_fin" class="form-control" value="{{ old('heure_fin', substr((string) $appel->heure_fin, 0, 5)) }}" required>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="notifier_parent" value="1" id="notifier-parent" @checked(old('notifier_parent'))>
                    <label class="form-check-label fw-bold" for="notifier-parent">Prévenir les parents des élèves dont le statut change</label>
                </div>
            </div>
        </div>
    </div>

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="fw-bold mb-0"><i class="bi bi-people me-2"></i>Statut des élèves</h5>
            <span class="small" id="nb-changes"></span>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0">
                <thead><tr><th>Élève</th><th style="width: 320px;">Statut</th></tr></thead>
                <tbody>
                @foreach($lignes as $ligne)
                    <tr>
                        <td>
                            <div class="fw-bold">{{ $ligne->eleve?->prenom_eleve }} {{ $ligne->eleve?->nom_eleve }}</div>
                            <small class="text-muted">{{ $ligne->eleve?->matricule }}</small>
                        </td>
                        <td>
                            <select name="statuts[{{ $ligne->id_controle_eleve }}]" class="form-select statut-appel" data-initial="{{ $ligne->id_controle }}" data-sans-recherche required>
                                @foreach($statuts as $statut)
                                    <option value="{{ $statut->id_controle }}" @selected((int) old('statuts.'.$ligne->id_controle_eleve, $ligne->id_controle) === (int) $statut->id_controle)>{{ $statut->type_controle }}{{ abs((float) $statut->penalite_conduite) > 0 ? ' (-'.abs((float) $statut->penalite_conduite).' conduite)' : '' }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white d-flex justify-content-end gap-2">
            <a href="{{ route('appels-epreuves.index', ['id_classe' => $appel->id_classe, 'id_annee_scolaire' => $appel->id_annee_scolaire]) }}" class="btn btn-outline-secondary">Annuler</a>
            <button class="btn btn-primary shadow-sm px-4" type="submit"><i class="bi bi-check2-circle me-1"></i>Enregistrer les modifications</button>
        </div>
    </div>
</form>

@push('scripts')
<script>
    // Statuts changés : ligne surlignée et compteur, pour voir ce qui sera corrigé.
    (function () {
        const selects = document.querySelectorAll('.statut-appel');
        const compteur = document.getElementById('nb-changes');
        function maj() {
            let n = 0;
            selects.forEach(function (s) {
                const change = s.value !== s.dataset.initial;
                s.closest('tr').classList.toggle('table-warning', change);
                if (change) n++;
            });
            compteur.textContent = n ? n + ' statut(s) modifié(s)' : '';
        }
        selects.forEach(function (s) { s.addEventListener('change', maj); });
        maj();
    })();
</script>
@endpush
@endsection
