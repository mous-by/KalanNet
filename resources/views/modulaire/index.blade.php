@extends('layouts.app')

@section('content')
    @include('modulaire._fil')

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-mortarboard-fill me-2"></i>Classes de la formation modulaire</h5>
            <div class="d-flex gap-2 flex-wrap">
            @if(\App\Support\Modulaire\Acces::peutGererFrais() || auth()->user()->id_enseignant)
                <a href="{{ route('modulaire.frais') }}" class="btn btn-sm btn-light"><i class="bi bi-cash-coin me-1"></i>Frais de correction</a>
            @endif
            <a href="{{ route('modulaire.anciens') }}" class="btn btn-sm btn-light"><i class="bi bi-briefcase me-1"></i>Anciens apprenants</a>
            @if(\App\Support\Modulaire\Acces::peutVoir())
                <div class="dropdown">
                    <button class="btn btn-sm btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-file-earmark-excel me-1"></i>Tableaux du rapport</button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('modulaire.rapport', 'rentree') }}">Rapport de rentrée</a></li>
                        <li><a class="dropdown-item" href="{{ route('modulaire.rapport', 'fin') }}">Rapport de fin d'année</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="{{ route('modulaire.rapport', 'succinct') }}">Rapport succinct (modèle ETP de l'académie)</a></li>
                    </ul>
                </div>
            @endif
            @if(\App\Support\Modulaire\Acces::peutParametrer())
                <a href="{{ route('configuration.modulaire') }}#cohortes" class="btn btn-sm btn-light"><i class="bi bi-gear me-1"></i>Cycles, filières, modules et classes</a>
            @endif
            </div>
        </div>
        <div class="card-body">
            @if($mesModules->isNotEmpty())
                <div class="mb-4">
                    <h6 class="fw-bold"><i class="bi bi-person-badge me-1"></i>Mes modules</h6>
                    <div class="list-group">
                        @foreach($mesModules as $a)
                            <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="{{ route('modulaire.saisie', [$a->id_classe, $a->id_module]) }}">
                                <span><strong>{{ $a->classe?->nom_classe }}</strong> · module {{ $a->module?->numero }} – {{ $a->module?->intitule }}</span>
                                <i class="bi bi-pencil-square text-primary"></i>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
            @if($cohortes->isEmpty())
                <p class="text-muted text-center py-4 mb-0">Aucune classe modulaire. Créez-la dans Configuration › Formation modulaire.</p>
            @else
                <div class="row g-3">
                    @foreach($cohortes as $cohorte)
                        <div class="col-12 col-sm-6 col-xl-4">
                            <a href="{{ route('modulaire.classe', $cohorte->id_classe) }}" class="card h-100 border shadow-sm text-decoration-none">
                                <div class="card-body">
                                    <div class="fw-bold fs-5 text-body">{{ $cohorte->nom_classe }}</div>
                                    <div class="text-muted small">Promotion {{ $cohorte->promotion }} · {{ $effectifs[$cohorte->id_classe] ?? 0 }} apprenant(s)</div>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
