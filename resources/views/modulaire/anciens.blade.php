@extends('layouts.app')

@section('content')
    @include('modulaire._fil')

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-briefcase me-2"></i>Anciens apprenants et insertion</h5>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <form method="GET" class="d-flex gap-2">
                    <select name="promotion" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Promotion">
                        <option value="">Toutes les promotions</option>
                        @foreach($promotions as $p)<option value="{{ $p }}" @selected($promotion === (int) $p)>Promotion {{ $p }}</option>@endforeach
                    </select>
                </form>
                <a class="btn btn-sm btn-light" href="{{ route('modulaire.anciens', array_filter(['promotion' => $promotion, 'format' => 'xlsx'])) }}"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
            </div>
        </div>
        <div class="card-body">
            <p class="text-muted small">Diplômés : apprenants qui ont validé tous les modules du référentiel. Depuis une cohorte, le bouton
                <strong>« Ajouter les diplômés aux anciens »</strong> les inscrit ici. Insertion : <strong>{{ $insertion['embauches'] }}</strong> en emploi sur {{ $insertion['total'] }}.</p>
            @if(count($anciens) > 5)
                @include('partials.filtre-liste', ['cible' => '.ligne-ancien', 'placeholder' => 'Filtrer : nom, matricule, employeur…'])
            @endif
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Apprenant</th><th>Promotion</th><th>Attestation</th><th>Employeur</th><th>Poste</th><th>Embauche</th><th>Téléphone</th>@if($peutModifier)<th></th>@endif</tr></thead>
                    <tbody>
                        @forelse($anciens as $a)
                            <tr class="ligne-ancien" data-filtre-texte="{{ $a->prenom_eleve }} {{ $a->nom_eleve }} {{ $a->matricule }} {{ $a->nom_classe }} {{ $a->promotion }} {{ $a->employeur ?? '' }} {{ $a->poste ?? '' }}">
                                <td><div class="fw-semibold">{{ \App\Support\NomEleve::complet($a) }}</div><div class="small text-muted">{{ $a->matricule }} · {{ $a->nom_classe }}</div></td>
                                <td>{{ $a->promotion }}</td>
                                @if($peutModifier)
                                    <td colspan="5">
                                        <form method="POST" action="{{ route('modulaire.anciens.update', $a->id_ancien) }}" class="row g-1" id="ancien-{{ $a->id_ancien }}">
                                            @csrf @method('PUT')
                                            <div class="col"><input type="date" name="date_attestation" class="form-control form-control-sm" value="{{ $a->date_attestation }}" aria-label="Date de l'attestation"></div>
                                            <div class="col"><input name="employeur" class="form-control form-control-sm" maxlength="190" value="{{ $a->employeur }}" placeholder="Employeur"></div>
                                            <div class="col"><input name="poste" class="form-control form-control-sm" maxlength="190" value="{{ $a->poste }}" placeholder="Poste"></div>
                                            <div class="col"><input type="date" name="date_embauche" class="form-control form-control-sm" value="{{ $a->date_embauche }}" aria-label="Date d'embauche"></div>
                                            <div class="col"><input name="telephone" class="form-control form-control-sm" maxlength="30" value="{{ $a->telephone }}" placeholder="Téléphone"></div>
                                        </form>
                                    </td>
                                    <td class="text-nowrap">
                                        <button form="ancien-{{ $a->id_ancien }}" class="btn btn-sm btn-primary" title="Enregistrer"><i class="bi bi-check2"></i></button>
                                        <form method="POST" action="{{ route('modulaire.anciens.destroy', $a->id_ancien) }}" class="d-inline" onsubmit="return confirm('Retirer cet apprenant des anciens ?');">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-light" title="Retirer"><i class="bi bi-trash text-danger"></i></button>
                                        </form>
                                    </td>
                                @else
                                    <td>{{ $a->date_attestation ? date('d/m/Y', strtotime($a->date_attestation)) : '' }}</td>
                                    <td>{{ $a->employeur }}</td><td>{{ $a->poste }}</td>
                                    <td>{{ $a->date_embauche ? date('d/m/Y', strtotime($a->date_embauche)) : '' }}</td><td>{{ $a->telephone }}</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Aucun ancien apprenant pour l'instant.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
