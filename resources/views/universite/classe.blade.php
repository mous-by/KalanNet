@extends('layouts.app')

@section('content')
    @include('universite._fil', ['fil' => [$classe->nom_classe => null]])
    @php $natures = \App\Models\LmdUe::NATURES; @endphp

    <div class="card theme-card shadow-sm mb-3">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="fw-bold mb-1">{{ $classe->nom_classe }}</h5>
                <div class="small text-muted">{{ $parcours ? $parcours->code.' – '.$parcours->nom : '' }} · {{ $effectif }} étudiant(s) · Note d'un élément : {{ \App\Support\Universite\ReglesLmd::formule($resultats->regles) }}</div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @include('universite._annee')
                <a href="{{ route('universite.resultats', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire]) }}" class="btn btn-sm btn-success"><i class="bi bi-bar-chart-line me-1"></i>Résultats</a>
                <a href="{{ route('universite.deliberation', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire]) }}" class="btn btn-sm btn-primary"><i class="bi bi-people me-1"></i>Délibération</a>
            </div>
        </div>
    </div>

    @if($resultats->ues->isEmpty())
        <div class="alert alert-warning">La maquette de ce parcours n'a pas encore d'UE pour les semestres S{{ $resultats->semestres[0] }} et S{{ $resultats->semestres[1] }}.
            @if(\App\Support\Universite\Acces::peutParametrer() && $parcours)<a href="{{ route('configuration.universite.maquette', $parcours->id_parcours) }}">Compléter la maquette</a>@endif</div>
    @endif

    @if($resultats->estArretee())
        <div class="alert alert-info small"><i class="bi bi-lock me-1"></i>Délibération arrêtée le {{ $resultats->deliberation->arretee_at->format('d/m/Y') }} : les notes ne se modifient plus.</div>
    @endif

    @php $dettes = $resultats->uesEnDette(); @endphp
    @if($dettes->isNotEmpty())
        <div class="card theme-card shadow-sm mb-3 border-warning">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-exclamation-circle me-1"></i>Dettes des niveaux précédents</h6></div>
            <div class="card-body">
                <p class="small text-muted">UE non acquises à la délibération d'une année précédente : leurs notes se saisissent ici, pour les seuls étudiants concernés. Une dette non soldée empêche le passage.</p>
                @foreach($dettes as $ue)
                    @php $concernes = $resultats->etudiantsEnDette($ue->id_ue)->count(); @endphp
                    <div class="mb-2">
                        <div class="fw-semibold mb-1">S{{ $ue->semestre }} · {{ $ue->code }} – {{ $ue->intitule }} <span class="badge bg-warning text-dark ms-1">{{ $concernes }} étudiant(s)</span></div>
                        <div class="list-group">
                            @foreach($ue->ecues as $ecue)
                                <a href="{{ route('universite.saisie', ['id' => $classe->id_classe, 'ecue' => $ecue->id_ecue, 'annee' => $annee?->id_anneeScolaire]) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                                    <span>{{ $ecue->intitule }} <span class="small text-muted">· {{ $ecue->credits }} cr.</span></span>
                                    <span class="badge bg-light text-muted border">{{ (int) ($saisies[$ecue->id_ecue] ?? 0) }} / {{ $concernes }} noté(s)</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @foreach($resultats->semestres as $s)
        @php $ues = $resultats->ues->get($s, collect()); @endphp
        <div class="card theme-card shadow-sm mb-3">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold">Semestre {{ $s }} <span class="badge theme-icon-soft ms-1">{{ $ues->sum(fn ($ue) => $ue->credits()) }} crédits</span></h6></div>
            <div class="card-body">
                @forelse($ues as $ue)
                    <div class="mb-3">
                        <div class="fw-semibold mb-1">{{ $ue->code }} – {{ $ue->intitule }}
                            <span class="badge bg-light text-dark border ms-1">{{ $natures[$ue->nature] ?? $ue->nature }}</span>
                            @if($ue->non_compensable)<span class="badge bg-danger-subtle text-danger-emphasis ms-1">Non compensable</span>@endif
                            <span class="badge theme-icon-soft ms-1">{{ $ue->credits() }} cr.</span></div>
                        <div class="list-group">
                            @foreach($ue->ecues as $ecue)
                                @php $n = (int) ($saisies[$ecue->id_ecue] ?? 0); @endphp
                                <a href="{{ route('universite.saisie', ['id' => $classe->id_classe, 'ecue' => $ecue->id_ecue, 'annee' => $annee?->id_anneeScolaire]) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                    <span>{{ $ecue->code ? $ecue->code.' – ' : '' }}{{ $ecue->intitule }} <span class="small text-muted">· {{ $ecue->credits }} cr.</span></span>
                                    <span class="badge {{ $effectif && $n >= $effectif ? 'bg-success' : ($n ? 'bg-warning text-dark' : 'bg-light text-muted border') }}">{{ $n }} / {{ $effectif }} noté(s)</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="text-muted mb-0">Aucune UE.</p>
                @endforelse
            </div>
        </div>
    @endforeach
@endsection
