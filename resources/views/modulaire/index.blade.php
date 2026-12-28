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
            <form method="GET" action="{{ route('modulaire.index') }}" class="d-flex align-items-center flex-wrap gap-2 mb-3">
                <label for="filtre_annee" class="small fw-bold text-muted text-uppercase mb-0">Année scolaire</label>
                <select id="filtre_annee" name="annee" class="form-select form-select-sm w-auto" data-sans-recherche onchange="this.form.submit()">
                    @foreach($annees as $a)
                        <option value="{{ $a->id_anneeScolaire }}" @selected($annee && (int) $annee->id_anneeScolaire === (int) $a->id_anneeScolaire)>{{ $a->annee }}</option>
                    @endforeach
                    <option value="{{ \App\Support\ClassesAnnee::TOUTES }}" @selected(!$annee)>Toutes les années</option>
                </select>
                @if($annee && $masquees > 0)
                    <span class="small text-muted">{{ $masquees }} promotion(s) sortie(s) ou pas encore entrée(s) masquée(s) ·
                        <a href="{{ route('modulaire.index', ['annee' => \App\Support\ClassesAnnee::TOUTES]) }}">tout afficher</a></span>
                @endif
            </form>
            @if($cohortes->isEmpty())
                <p class="text-muted text-center py-4 mb-0">{{ $masquees > 0 ? 'Aucune classe en formation pour cette année.' : 'Aucune classe modulaire. Créez-la dans Configuration › Formation modulaire.' }}</p>
            @else
                @if($cohortes->count() > 3)
                    @include('partials.filtre-liste', ['cible' => '.carte-cohorte', 'placeholder' => 'Filtrer : classe, promotion, filière…'])
                @endif
                <div class="row g-3">
                    @foreach($cohortes as $cohorte)
                        <div class="col-12 col-sm-6 col-xl-4 carte-cohorte">
                            <a href="{{ route('modulaire.classe', $cohorte->id_classe) }}" class="card h-100 border shadow-sm text-decoration-none">
                                <div class="card-body">
                                    <div class="fw-bold fs-5 text-body">{{ $cohorte->nom_classe }}</div>
                                    <div class="text-muted small">Promotion {{ $cohorte->promotion }} · {{ $effectifs[$cohorte->id_classe] ?? 0 }} apprenant(s)</div>
                                    @php $suivi = $suivis[$cohorte->id_classe] ?? null; @endphp
                                    @if($suivi && ($suivi['ouvertes'] || $suivi['sans_formateur']))
                                        <div class="d-flex flex-wrap gap-1 mt-2">
                                            @if($suivi['ouvertes'])<span class="badge bg-warning text-dark" title="Sessions dont les notes ne comptent pas encore"><i class="bi bi-pencil me-1"></i>{{ $suivi['ouvertes'] }} session(s) à arrêter ou en saisie</span>@endif
                                            @if($suivi['sans_formateur'])<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-person-x me-1"></i>{{ $suivi['sans_formateur'] }} module(s) sans formateur</span>@endif
                                        </div>
                                    @endif
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
