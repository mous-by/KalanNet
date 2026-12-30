@extends('layouts.app')

@section('content')
    @include('universite._fil', ['fil' => ['Enseignants et service' => route('universite.enseignants', ['annee' => $annee?->id_anneeScolaire]), 'Séances de cours' => null]])
    @php
        $h = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
        $types = \App\Support\Universite\ServiceEnseignants::TYPES;
    @endphp

    <div class="card theme-card shadow-sm mb-3">
        <div class="card-header theme-header d-flex justify-content-between flex-wrap gap-2 align-items-center">
            <h6 class="mb-0 fw-bold"><i class="bi bi-calendar-plus me-1"></i>Nouvelle séance · {{ $annee?->annee }}</h6>
            @include('universite._annee')
        </div>
        <div class="card-body">
            @if(collect($elements)->every(fn ($c) => $c['ecues'] === []) || $enseignants->isEmpty())
                <p class="text-muted mb-0">Il faut au moins un enseignant et une classe de licence dont la maquette a des éléments constitutifs.</p>
            @else
                <form method="POST" action="{{ route('universite.seances.enregistrer', ['annee' => $annee?->id_anneeScolaire] + array_filter($filtres)) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-3"><label class="form-label">Enseignant</label>
                        <select name="id_enseignant" class="form-select" required>
                            <option value="">Choisir…</option>
                            @foreach($enseignants as $e)<option value="{{ $e->id_enseignant }}" @selected((int) old('id_enseignant') === (int) $e->id_enseignant)>{{ $e->nom_prenom_enseignant }}{{ $e->type_contrat_enseignant ? ' ('.$e->type_contrat_enseignant.')' : '' }}</option>@endforeach
                        </select></div>
                    <div class="col-md-4"><label class="form-label">Classe et élément constitutif</label>
                        <select name="element" class="form-select" required>
                            <option value="">Choisir…</option>
                            @foreach($elements as $idClasse => $c)
                                @if($c['ecues'])
                                    <optgroup label="{{ $c['classe']->nom_classe }}">
                                        @foreach($c['ecues'] as $idEcue => $ecue)<option value="{{ $idClasse }}:{{ $idEcue }}" @selected(old('element') === $idClasse.':'.$idEcue)>S{{ $ecue->ue->semestre }} · {{ $ecue->intitule }}</option>@endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select></div>
                    <div class="col-4 col-md-1"><label class="form-label">Type</label>
                        <select name="type" class="form-select" data-sans-recherche required>
                            @foreach($types as $t => $l)<option value="{{ $t }}" title="{{ $l }}" @selected(old('type', 'CM') === $t)>{{ $t }}</option>@endforeach
                        </select></div>
                    <div class="col-8 col-md-2"><label class="form-label">Date</label><input type="date" name="date_seance" class="form-control" required value="{{ old('date_seance', now()->toDateString()) }}"></div>
                    <div class="col-6 col-md-1"><label class="form-label">Heures</label><input type="number" name="heures" class="form-control" min="0.25" max="12" step="0.25" required value="{{ old('heures', 2) }}"></div>
                    <div class="col-6 col-md-1"><button class="btn btn-primary w-100"><i class="bi bi-plus-lg"></i> Ajouter</button></div>
                    <div class="col-md-9"><input type="text" name="observation" class="form-control form-control-sm" maxlength="255" placeholder="Observation (facultatif) : chapitre, salle…"></div>
                    @if($peutValider)
                        <div class="col-md-3"><div class="form-check"><input type="checkbox" name="valider" value="1" id="valider_seance" class="form-check-input"><label class="form-check-label small" for="valider_seance">Valider aussitôt</label></div></div>
                    @endif
                </form>
            @endif
        </div>
    </div>

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header">
            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="annee" value="{{ $annee?->id_anneeScolaire }}">
                <div class="col-6 col-md-2"><label class="form-label small mb-0">Mois</label><input type="month" name="mois" class="form-control form-control-sm" value="{{ $filtres['mois'] }}"></div>
                <div class="col-6 col-md-3"><label class="form-label small mb-0">Enseignant</label>
                    <select name="enseignant" class="form-select form-select-sm"><option value="">Tous</option>@foreach($enseignants as $e)<option value="{{ $e->id_enseignant }}" @selected($filtres['enseignant'] === $e->id_enseignant)>{{ $e->nom_prenom_enseignant }}</option>@endforeach</select></div>
                <div class="col-6 col-md-3"><label class="form-label small mb-0">Classe</label>
                    <select name="classe" class="form-select form-select-sm" data-sans-recherche><option value="">Toutes</option>@foreach($elements as $idClasse => $c)<option value="{{ $idClasse }}" @selected($filtres['classe'] === $idClasse)>{{ $c['classe']->nom_classe }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><label class="form-label small mb-0">Statut</label>
                    <select name="statut" class="form-select form-select-sm" data-sans-recherche><option value="">Toutes</option><option value="a_valider" @selected($filtres['statut'] === 'a_valider')>À valider</option><option value="validees" @selected($filtres['statut'] === 'validees')>Validées</option></select></div>
                <div class="col-md-2"><button class="btn btn-sm btn-light w-100"><i class="bi bi-funnel me-1"></i>Filtrer</button></div>
            </form>
        </div>
        <div class="card-body">
            @if($seances->isEmpty())
                <p class="text-muted text-center py-3 mb-0">Aucune séance.</p>
            @else
                <form method="POST" action="{{ route('universite.seances.valider') }}" id="form-validation-seances">
                    @csrf
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle mb-2">
                            <thead><tr>
                                @if($peutValider)<th style="width:32px"><input type="checkbox" class="form-check-input" onclick="document.querySelectorAll('.choix-seance').forEach(c => c.checked = this.checked)" aria-label="Tout cocher"></th>@endif
                                <th>Date</th><th>Enseignant</th><th>Classe</th><th>Élément constitutif</th><th class="text-center">Type</th><th class="text-center">Heures</th><th>Observation</th><th class="text-center">Statut</th><th></th></tr></thead>
                            <tbody>
                                @foreach($seances as $s)
                                    <tr>
                                        @if($peutValider)<td><input type="checkbox" name="ids[]" value="{{ $s->id_seance }}" class="form-check-input choix-seance" aria-label="Choisir la séance"></td>@endif
                                        <td class="text-nowrap">{{ $s->date_seance->format('d/m/Y') }}</td>
                                        <td>{{ $s->enseignant?->nom_prenom_enseignant }}</td>
                                        <td>{{ $s->classe?->nom_classe }}</td>
                                        <td>{{ $s->ecue?->intitule }}</td>
                                        <td class="text-center"><span class="badge theme-icon-soft" title="{{ $types[$s->type] ?? '' }}">{{ $s->type }}</span></td>
                                        <td class="text-center">{{ $h($s->heures) }}</td>
                                        <td class="small">{{ $s->observation }}</td>
                                        <td class="text-center">{!! $s->valide ? '<span class="badge bg-success">Validée</span>' : '<span class="badge bg-warning text-dark">À valider</span>' !!}</td>
                                        <td class="text-center">
                                            @unless($s->valide)
                                                <button type="submit" form="suppr-{{ $s->id_seance }}" class="btn btn-sm btn-light text-danger" title="Supprimer" aria-label="Supprimer la séance"><i class="bi bi-trash"></i></button>
                                            @endunless
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($peutValider)
                        <div class="d-flex gap-2">
                            <button name="action" value="valider" class="btn btn-sm btn-success"><i class="bi bi-check2-all me-1"></i>Valider la sélection</button>
                            <button name="action" value="devalider" class="btn btn-sm btn-outline-secondary">Remettre à valider</button>
                        </div>
                    @endif
                </form>
                @foreach($seances as $s)
                    @unless($s->valide)
                        <form method="POST" action="{{ route('universite.seances.supprimer', $s->id_seance) }}" id="suppr-{{ $s->id_seance }}" class="d-none" data-confirm-text="Supprimer cette séance ?">@csrf @method('DELETE')</form>
                    @endunless
                @endforeach
                <div class="mt-2">{{ $seances->links() }}</div>
            @endif
        </div>
    </div>
@endsection
