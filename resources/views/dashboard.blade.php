@extends('layouts.app')

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-4 mt-2">
    <div class="breadcrumb-title pe-3">Tableau de Bord</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Aperçu</li>
            </ol>
        </nav>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
@endif



<!-- Stats Cards (KPIs) -->
<div class="row g-4 mb-4">
    @if($voir['eleves'])
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">Total Élèves</p>
                    <h3 class="fw-bold mb-0">{{ number_format($totalEleves) }}</h3>
                    <div class="d-flex gap-3 small mt-2">
                        <span class="text-info"><i class="bi bi-gender-male"></i> {{ $totalGarcons }}</span>
                        <span class="text-pink"><i class="bi bi-gender-female"></i> {{ $totalFilles }}</span>
                    </div>
                </div>
                <div class="widget-icon theme-icon-box rounded-3">
                    <i class="bi bi-people fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    @endif
    @if($voir['enseignants'])
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">Enseignants</p>
                    <h3 class="fw-bold mb-0">{{ number_format($totalEnseignants) }}</h3>
                    <small class="text-muted d-block mt-2">Total des effectifs</small>
                </div>
                <div class="widget-icon theme-icon-box rounded-3">
                    <i class="bi bi-person-badge fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    @endif
    @if($voir['classes'])
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">{{ $modulaireSeul ? 'Cohortes' : 'Classes' }}</p>
                    <h3 class="fw-bold mb-0">{{ number_format($totalClasses) }}</h3>
                    <small class="text-muted d-block mt-2">{{ $modulaireSeul ? 'Classes modulaires' : ($superieur ? 'Classes de licence' : 'Divisions pédagogiques') }}</small>
                </div>
                <div class="widget-icon theme-icon-box rounded-3">
                    <i class="bi bi-door-open fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    @endif
    @if($voir['eleves'])
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">Taux d'Abandon</p>
                    <h3 class="fw-bold mb-0 text-danger">{{ $tauxAbandon }}%</h3>
                    <small class="text-muted d-block mt-2">{{ $totalAbandons }} élèves ont quitté</small>
                </div>
                <div class="widget-icon bg-danger-soft text-danger rounded-3 p-3">
                    <i class="bi bi-person-x fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    @endif
    @if($voir['eleves'])
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    @if($superieur && $licence)
                    <p class="text-muted text-uppercase small fw-bold mb-1">Admis en licence</p>
                    <h3 class="fw-bold mb-0 text-success">{{ number_format($licence['admis']) }}</h3>
                    <small class="text-muted d-block mt-2">{{ $licence['arretees'] }}/{{ $licence['classes']->count() }} délibération(s) arrêtée(s)</small>
                    @elseif($modulaireSeul)
                    <p class="text-muted text-uppercase small fw-bold mb-1">Modules validés</p>
                    <h3 class="fw-bold mb-0 text-success">{{ number_format($avancementCohortes->sum('valides')) }}</h3>
                    <small class="text-muted d-block mt-2">Résultats « Validé » dans les cohortes</small>
                    @else
                    <p class="text-muted text-uppercase small fw-bold mb-1">Diplômés</p>
                    <h3 class="fw-bold mb-0 text-success">{{ number_format($totalDiplomes) }}</h3>
                    <small class="text-muted d-block mt-2">
                        @if($estSante)
                            Ayant achevé leur formation avec succès
                        @else
                            Admis {{ $examensLabel }}, sortis avec succès
                        @endif
                    </small>
                    @endif
                </div>
                <div class="widget-icon bg-success-soft text-success rounded-3 p-3">
                    <i class="bi bi-mortarboard fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    @endif
    {{-- Trois cartes pour le promoteur : l'argent de l'année (avec le droit de voir les finances), sinon l'encadrement. --}}
    @php
        $carte = fn ($titre, $valeur, $detail, $icone, $couleur = null) => compact('titre', 'valeur', 'detail', 'icone', 'couleur');
        if ($recouvrement) {
            $cartesPromoteur = [
                $carte('Encaissé cette année', \App\Support\Devise::format($recouvrement['encaisse']),
                    'dont ' . \App\Support\Devise::format($recouvrement['encaisse_mois']) . ' ce mois-ci', 'bi-cash-coin', 'success'),
                $carte('Reste à recouvrer', \App\Support\Devise::format($recouvrement['reste']),
                    $recouvrement['taux'] !== null ? 'Taux de recouvrement : ' . number_format($recouvrement['taux'], 1, ',', ' ') . ' %' : 'Aucune formule de paiement', 'bi-hourglass-split', 'warning'),
                $carte('Élèves à jour', number_format($recouvrement['a_jour'], 0, ',', ' ') . ' / ' . number_format($recouvrement['avec_frais'], 0, ',', ' '),
                    $recouvrement['doivent'] > 0 ? number_format($recouvrement['doivent'], 0, ',', ' ') . ' élèves doivent encore' : 'Tous les frais sont payés', 'bi-check2-circle', 'primary'),
            ];
        } elseif (!$voir['eleves']) {
            $cartesPromoteur = [];
        } else {
            $moyenneClasse = $totalClasses > 0 ? round($totalEleves / $totalClasses, 1) : null;
            $partFilles = $totalEleves > 0 ? round($totalFilles / $totalEleves * 100, 1) : null;
            $cartesPromoteur = array_filter([
                !$voir['enseignants'] ? null : $carte('Élèves par enseignant', $elevesParEnseignant !== null ? number_format($elevesParEnseignant, 1, ',', ' ') : '—', 'Taux d\'encadrement', 'bi-person-workspace', 'primary'),
                $carte('Élèves par classe', $moyenneClasse !== null ? number_format($moyenneClasse, 1, ',', ' ') : '—', 'Effectif moyen', 'bi-grid-3x3-gap', 'info'),
                $carte('Part des filles', $partFilles !== null ? number_format($partFilles, 1, ',', ' ') . ' %' : '—', number_format($totalFilles, 0, ',', ' ') . ' filles inscrites', 'bi-gender-female', 'danger'),
            ]);
        }
    @endphp
    @foreach($cartesPromoteur as $c)
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">{{ $c['titre'] }}</p>
                    <h3 class="fw-bold mb-0 text-{{ $c['couleur'] }}">{{ $c['valeur'] }}</h3>
                    <small class="text-muted d-block mt-2">{{ $c['detail'] }}</small>
                </div>
                <div class="widget-icon bg-{{ $c['couleur'] }}-soft text-{{ $c['couleur'] }} rounded-3 p-3">
                    <i class="bi {{ $c['icone'] }} fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    @endforeach
</div>

@if($modulaireSeul)
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 bg-card">
            <div class="card-header bg-transparent border-0 p-4 pb-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="fw-bold mb-0">Avancement des cohortes</h5>
                <a href="{{ route('modulaire.index') }}" class="btn btn-sm btn-outline-primary">Formation modulaire</a>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Cohorte</th><th>Filière</th><th class="text-center">Apprenants</th><th class="text-center">Modules évalués</th><th class="text-center">Sessions en cours</th><th style="min-width: 200px;">Validation</th></tr>
                        </thead>
                        <tbody>
                            @forelse($avancementCohortes as $c)
                                <tr>
                                    <td class="fw-bold"><a href="{{ route('modulaire.classe', $c['id']) }}">{{ $c['nom'] }}</a></td>
                                    <td>{{ $c['filiere'] ?? '—' }}</td>
                                    <td class="text-center">{{ $c['effectif'] }}</td>
                                    <td class="text-center">{{ $c['evalues'] }}/{{ $c['prevus'] }}</td>
                                    <td class="text-center">@if($c['ouvertes'])<span class="badge bg-warning text-dark">{{ $c['ouvertes'] }}</span>@else — @endif</td>
                                    <td>
                                        @if($c['taux'] === null)
                                            <span class="text-muted small">Aucun module évalué</span>
                                        @else
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress flex-grow-1" style="height: 8px;"><div class="progress-bar bg-success" style="width: {{ $c['taux'] }}%"></div></div>
                                                <span class="fw-bold text-primary text-nowrap">{{ number_format($c['taux'], 0, ',', ' ') }}%</span>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center py-4 text-muted">Aucune cohorte. Créez-les dans Configuration → Formation modulaire.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@if($licence && $licence['classes']->isNotEmpty())
<div class="row g-4 mb-4" id="licence-avancement">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 bg-card">
            <div class="card-header bg-transparent border-0 p-4 pb-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="fw-bold mb-0">Avancement de la licence</h5>
                <div class="d-flex gap-2 flex-wrap">
                    @if($licence['seances_a_valider'])
                        <a href="{{ route('universite.seances') }}" class="btn btn-sm btn-outline-warning">{{ $licence['seances_a_valider'] }} séance(s) de cours à valider</a>
                    @endif
                    <a href="{{ route('universite.index') }}" class="btn btn-sm btn-outline-primary">Notes et résultats</a>
                </div>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Classe</th><th>Parcours</th><th class="text-center">Semestres</th><th class="text-center">Étudiants</th><th style="min-width: 200px;">Notes saisies</th><th>Délibération</th></tr>
                        </thead>
                        <tbody>
                            @foreach($licence['classes'] as $c)
                                <tr>
                                    <td class="fw-bold"><a href="{{ route('universite.classe', $c['id']) }}">{{ $c['nom'] }}</a></td>
                                    <td>{{ $c['parcours'] ?? '—' }}</td>
                                    <td class="text-center">{{ $c['semestres'] }}</td>
                                    <td class="text-center">{{ $c['effectif'] }}</td>
                                    <td>
                                        @if($c['taux'] === null)
                                            <span class="text-muted small">{{ $c['elements'] ? 'Aucun étudiant' : 'Maquette à compléter' }}</span>
                                        @else
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress flex-grow-1" style="height: 8px;"><div class="progress-bar {{ $c['taux'] >= 100 ? 'bg-success' : 'bg-primary' }}" style="width: {{ $c['taux'] }}%"></div></div>
                                                <span class="fw-bold text-primary text-nowrap">{{ number_format($c['taux'], 0, ',', ' ') }}%</span>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($c['arretee'])
                                            <span class="badge bg-success">Arrêtée</span> <span class="small text-muted">{{ $c['admis'] }}/{{ $c['effectif'] }} admis</span>
                                        @else
                                            <span class="badge bg-light text-dark">En cours</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@if(!$sansProgrammes && $voir['progression'])
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 bg-card">
            <div class="card-header bg-transparent border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Progression des enseignants par matière</h5>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Enseignant</th>
                                <th>Classe</th>
                                <th>Matière</th>
                                <th style="min-width: 240px;">Progression</th>
                                <th class="text-center">Leçons</th>
                                <th class="text-end">Heures</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($teacherProgressRows as $row)
                                <tr>
                                    <td class="fw-bold">{{ $row['teacher'] }}</td>
                                    <td>{{ $row['classe'] }}</td>
                                    <td>{{ $row['matiere'] }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height: 8px;">
                                                <div class="progress-bar bg-success" style="width: {{ $row['percent'] }}%"></div>
                                            </div>
                                            <span class="fw-bold text-primary text-nowrap">{{ $row['percent'] }}%</span>
                                        </div>
                                    </td>
                                    <td class="text-center">{{ $row['completed'] }}/{{ $row['total'] }}</td>
                                    <td class="text-end">{{ number_format($row['hours'], 1, ',', ' ') }} h</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">Aucune progression disponible pour le moment.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@endif

@if(!\App\Support\ProfilEcole::exclut('presences') && $voir['presences'])
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 bg-card">
            <div class="card-header bg-transparent border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Progression du cahier de présence</h5>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Enseignant</th>
                                <th>Classe</th>
                                <th>Leçon</th>
                                <th>Date</th>
                                <th style="min-width: 240px;">Progression</th>
                                <th class="text-end">Durée</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($presenceProgressRows as $row)
                                <tr>
                                    <td class="fw-bold">{{ $row['teacher'] }}</td>
                                    <td>{{ $row['classe'] }}</td>
                                    <td>{{ $row['titre'] }}</td>
                                    <td>{{ optional($row['date'])->format('d/m/Y') }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height: 8px;">
                                                <div class="progress-bar bg-success" style="width: {{ $row['percent'] }}%"></div>
                                            </div>
                                            <span class="fw-bold text-primary text-nowrap">{{ number_format($row['percent'], 0, ',', ' ') }}%</span>
                                        </div>
                                    </td>
                                    <td class="text-end">{{ number_format($row['hours'], 2, ',', ' ') }} h</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">Aucune progression de présence validée pour le moment.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@php
    $u = auth()->user();
    $actionsRapides = [
        'inscrire' => $u->droit === 'SupAdmin' || $u->userHasPermission('inscriptions_inscrire'),
        'payer' => $u->droit === 'SupAdmin' || $u->userHasPermission('paiements_apercu'),
        'licence' => $licence && \App\Support\Universite\Acces::peutVoirNotes(),
        'modulaire' => $modulaireSeul,
        'evaluations' => !\App\Support\ProfilEcole::exclut('evaluations') && ($u->droit === 'SupAdmin' || $u->userHasPermission('evaluation_apercu')),
    ];
    $voirEffectifs = $voir['classes'] || $voir['eleves'];
    $voirCaisse = $voir['caisse'] || !empty($caisseTenue);
    $voirActions = in_array(true, $actionsRapides, true);
    $voirGauche = $voirEffectifs || $voir['inscriptions'];
    $voirDroite = $voirCaisse || $voirActions;
@endphp
@if(!in_array(true, $voir, true) && !$voirActions && empty($caisseTenue) && !$licence && !$modulaireSeul)
    <div class="alert alert-info border-0 border-start border-info border-4">
        Bienvenue. Aucun indicateur n'est encore disponible pour votre compte : utilisez le menu à gauche pour accéder aux pages qui vous sont ouvertes.
    </div>
@endif
<div class="row g-4">
    @if($voirGauche)
    <!-- Indicateurs Pédagogiques & Effectifs -->
    <div class="{{ $voirDroite ? 'col-lg-8' : 'col-12' }}">
        @if($voirEffectifs)
        <div class="card border-0 shadow-sm rounded-4 bg-card mb-4">
            <div class="card-header bg-transparent border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Effectifs par Classe / Niveau</h5>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Classe / Niveau</th>
                                <th class="text-center">Total</th>
                                <th class="text-center">Garçons</th>
                                <th class="text-center">Filles</th>
                                <th class="text-end">Taux</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($classesData as $classe)
                                <tr>
                                    <td>
                                        <div class="fw-bold text-primary">{{ $classe['nom'] }}</div>
                                    </td>
                                    <td class="text-center"><span class="badge bg-primary-soft text-primary rounded-pill px-3">{{ $classe['total'] }}</span></td>
                                    <td class="text-center text-info"><i class="bi bi-gender-male"></i> {{ $classe['garcons'] }}</td>
                                    <td class="text-center text-pink"><i class="bi bi-gender-female"></i> {{ $classe['filles'] }}</td>
                                    <td class="text-end">
                                        <div class="progress" style="height: 6px; width: 60px; display: inline-block;">
                                            @php $percent = $totalEleves > 0 ? ($classe['total'] / $totalEleves) * 100 : 0; @endphp
                                            <div class="progress-bar bg-primary" style="width: {{ $percent }}%"></div>
                                        </div>
                                        <small class="ms-1 text-muted">{{ round($percent) }}%</small>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @endif

        @if($voir['inscriptions'])
        <div class="card border-0 shadow-sm rounded-4 bg-card">
            <div class="card-header bg-transparent border-0 p-4 pb-0">
                <h5 class="fw-bold mb-0">Inscriptions Récentes</h5>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Élève</th>
                                <th>Classe</th>
                                <th>Statut</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentEleves as $eleve)
                                <tr>
                                    <td>
                                        <div class="fw-bold">{{ $eleve->prenom_eleve }} {{ $eleve->nom_eleve }}</div>
                                        <small class="text-muted">{{ $eleve->matricule }}</small>
                                    </td>
                                    <td><span class="badge bg-light text-primary">{{ $eleve->classe->nom_classe ?? 'N/A' }}</span></td>
                                    <td><span class="badge bg-success-soft text-success px-2 py-1">Actif</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center py-4 text-muted">Aucune donnée récente.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif
    </div>

    @endif

    @if($voirDroite)
    <!-- Right Side: Actions & Finances -->
    <div class="{{ $voirGauche ? 'col-lg-4' : 'col-12' }}">
        @if($voirCaisse)
        <div class="card border-0 shadow-sm rounded-4 bg-card mb-4">
            <div class="card-body p-4">
                @if($voir['caisse'])
                <h5 class="fw-bold mb-3">Solde Caisse</h5>
                <div class="p-3 rounded-4 text-white mb-3" style="background-color: var(--theme-accent) !important;">
                    <p class="small mb-1 opacity-75">Disponible actuellement</p>
                    <h2 class="mb-0 fw-bold">{{ number_format($soldeCaisse, \App\Support\Devise::decimales(), ',', ' ') }} <small class="fs-6">{{ \App\Support\Devise::symbole() }}</small></h2>
                </div>
                <div class="d-flex align-items-center justify-content-between small">
                    <span class="text-muted">Recettes Totales</span>
                    <span class="fw-bold text-success">@devise($totalRecettes)</span>
                </div>
                @endif
                @if(!empty($caisseTenue))
                    {{-- Caisse Tenue : argent de la tenue encaissé par le vendeur, pas encore versé dans la grande caisse. --}}
                    <hr class="my-3">
                    <a href="{{ route('tenues.caisse') }}" class="d-flex align-items-center justify-content-between small text-decoration-none">
                        <span class="text-muted"><i class="bi bi-bag me-1"></i>Caisse Tenue</span>
                        <span class="fw-bold text-body">@devise($caisseTenue['solde'])</span>
                    </a>
                    @if($caisseTenue['en_attente'] > 0)
                        <div class="d-flex align-items-center justify-content-between small mt-1">
                            <span class="text-muted">Versement à confirmer</span>
                            <span class="fw-bold text-warning">@devise($caisseTenue['en_attente'])</span>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        @endif

        @if($voirActions)
        <div class="card border-0 shadow-sm rounded-4 bg-card">
            <div class="card-body p-4">
                <h5 class="mb-4 fw-bold">Actions Rapides</h5>
                <div class="d-grid gap-3">
                    @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('inscriptions_inscrire'))
                    <a href="{{ route('inscriptions.create') }}" class="btn btn-outline-primary text-start p-3 rounded-3 d-flex align-items-center transition">
                        <i class="bi bi-person-plus fs-4 me-3"></i>
                        <div>
                            <div class="fw-bold">Inscrire un élève</div>
                            <small class="text-muted">Ajouter un apprenant</small>
                        </div>
                    </a>
                    @endif
                    @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('paiements_apercu'))
                    <a href="{{ route('finances.paiements') }}" class="btn btn-outline-info text-start p-3 rounded-3 d-flex align-items-center transition">
                        <i class="bi bi-wallet2 fs-4 me-3"></i>
                        <div>
                            <div class="fw-bold">Nouveau Paiement</div>
                            <small class="text-muted">Enregistrer un versement</small>
                        </div>
                    </a>
                    @endif
                    @if($licence && \App\Support\Universite\Acces::peutVoirNotes())
                    <a href="{{ route('universite.index') }}" class="btn btn-outline-warning text-start p-3 rounded-3 d-flex align-items-center transition">
                        <i class="bi bi-journal-check fs-4 me-3"></i>
                        <div>
                            <div class="fw-bold">Notes de licence</div>
                            <small class="text-muted">Saisie par élément constitutif, résultats et délibération</small>
                        </div>
                    </a>
                    @if(\App\Support\Universite\Acces::peutSaisirSeances())
                    <a href="{{ route('universite.seances') }}" class="btn btn-outline-success text-start p-3 rounded-3 d-flex align-items-center transition">
                        <i class="bi bi-calendar-check fs-4 me-3"></i>
                        <div>
                            <div class="fw-bold">Séances de cours</div>
                            <small class="text-muted">CM, TD et TP des enseignants</small>
                        </div>
                    </a>
                    @endif
                    @elseif($modulaireSeul)
                    <a href="{{ route('modulaire.index') }}" class="btn btn-outline-warning text-start p-3 rounded-3 d-flex align-items-center transition">
                        <i class="bi bi-list-check fs-4 me-3"></i>
                        <div>
                            <div class="fw-bold">Formation modulaire</div>
                            <small class="text-muted">Notes des modules et sessions</small>
                        </div>
                    </a>
                    @elseif(!\App\Support\ProfilEcole::exclut('evaluations') && (auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('evaluation_apercu')))
                    <a href="{{ route('evaluations.index') }}" class="btn btn-outline-warning text-start p-3 rounded-3 d-flex align-items-center transition">
                        <i class="bi bi-journal-check fs-4 me-3"></i>
                        <div>
                            <div class="fw-bold">Évaluations</div>
                            <small class="text-muted">Saisir les notes</small>
                        </div>
                    </a>
                    @endif
                </div>
            </div>
        </div>
        @endif
    </div>
    @endif
</div>

<style>
    .widget-icon { width: 54px; height: 54px; display: flex; align-items: center; justify-content: center; }
    .text-pink { color: #ec4899; }
    .bg-primary-soft { background-color: rgba(var(--bs-primary-rgb), 0.1); }
    .bg-success-soft { background-color: rgba(var(--bs-success-rgb), 0.1); }
    .bg-danger-soft { background-color: rgba(var(--bs-danger-rgb), 0.1); }
    .bg-warning-soft { background-color: rgba(var(--bs-warning-rgb), 0.12); }
    .bg-info-soft { background-color: rgba(var(--bs-info-rgb), 0.1); }
</style>
@endsection
