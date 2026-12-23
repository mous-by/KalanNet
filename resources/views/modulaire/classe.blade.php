@extends('layouts.app')

@section('content')
    @include('modulaire._fil', ['fil' => [$classe->nom_classe => null]])

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header">
            <h5 class="mb-0 fw-bold"><i class="bi bi-list-check me-2"></i>{{ $classe->nom_classe }} · modules évalués</h5>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-3 small text-muted mb-3">
                <span>{{ $cycle?->libelle() }}</span>
                <span>{{ $filiere?->code }} – {{ $filiere?->nom_filiere }}</span>
                <span><strong>{{ $effectif }}</strong> apprenant(s)</span>
                <span><strong>{{ $nbEvalues }}</strong> module(s) évalué(s) sur {{ $lignes->flatten(1)->count() }}</span>
            </div>

            @if($lignes->isEmpty())
                <p class="text-muted text-center py-4 mb-0">La filière n'a pas encore de modules.</p>
            @endif

            @foreach($lignes as $annee => $groupe)
                <h6 class="fw-bold mt-3">{{ $annee ? $annee.'e année' : 'Année non précisée' }}</h6>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle">
                        <thead><tr><th class="text-center" style="width:4rem">N°</th><th>Module</th><th class="text-center">Seuil</th><th>État</th><th class="text-center">Validé</th><th class="text-center">Session</th><th></th></tr></thead>
                        <tbody>
                            @foreach($groupe as $l)
                                <tr>
                                    <td class="text-center fw-bold">{{ $l['module']->numero }}</td>
                                    <td>{{ $l['module']->intitule }}</td>
                                    <td class="text-center">{{ rtrim(rtrim(number_format($l['module']->seuil, 2, ',', ''), '0'), ',') }}</td>
                                    <td>
                                        @switch($l['etat'])
                                            @case('non_commence')<span class="badge bg-light text-muted border">Pas encore évalué</span>@break
                                            @case('en_cours')<span class="badge bg-warning-subtle text-warning-emphasis">Session {{ $l['session'] }} en cours</span>@break
                                            @default<span class="badge bg-success-subtle text-success-emphasis">Session {{ $l['session'] }} arrêtée</span>
                                        @endswitch
                                    </td>
                                    <td class="text-center">{{ $l['bilan'] ? $l['bilan']['valide'] : '—' }}</td>
                                    <td class="text-center">{{ $l['bilan'] ? $l['bilan']['session'] : '—' }}</td>
                                    <td class="text-center"><a href="{{ route('modulaire.saisie', [$classe->id_classe, $l['module']->id_module]) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil-square text-primary me-1"></i>Notes</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    </div>
@endsection
