@extends('layouts.app')

@section('content')
    @php
        $niveaux = \App\Http\Controllers\UniversiteController::NIVEAUX;
        $creditsAttendus = 6 * \App\Http\Controllers\UniversiteController::CREDITS_SEMESTRE;
        $boutonAjout = 'background-color: var(--theme-accent) !important; color: var(--text-on-accent) !important; border: none;';
        $defaut = $parcours->isEmpty() ? 'parcours' : 'classes';
        $actif = fn ($id) => $id === $defaut;
    @endphp
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('configuration.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active" aria-current="page">Offre de formation (LMD)</li>
                </ol>
            </nav>
        </div>
    </div>

    @include('configuration.partials.flash')

    <div class="row g-4">
        <div class="col-12 col-lg-3">@include('configuration._menu')</div>
        <div class="col-12 col-lg-9">
            <ul class="nav nav-tabs mb-3" role="tablist" data-onglets="config-universite">
                <li class="nav-item"><button class="nav-link text-nowrap {{ $actif('classes') ? 'active theme-pill-active' : '' }}" data-bs-toggle="tab" data-bs-target="#classes" type="button"><i class="bi bi-people-fill me-1"></i>Classes <span class="badge theme-icon-soft ms-1">{{ $classes->count() }}</span></button></li>
                <li class="nav-item"><button class="nav-link text-nowrap {{ $actif('parcours') ? 'active theme-pill-active' : '' }}" data-bs-toggle="tab" data-bs-target="#parcours" type="button"><i class="bi bi-diagram-3-fill me-1"></i>Parcours et maquettes <span class="badge theme-icon-soft ms-1">{{ $parcours->count() }}</span></button></li>
                <li class="nav-item"><button class="nav-link text-nowrap" data-bs-toggle="tab" data-bs-target="#regles" type="button"><i class="bi bi-calculator me-1"></i>Règles de calcul</button></li>
                <li class="nav-item"><button class="nav-link text-nowrap" data-bs-toggle="tab" data-bs-target="#remuneration" type="button"><i class="bi bi-cash-coin me-1"></i>Rémunération</button></li>
            </ul>
            <div class="tab-content">
                {{-- Classes --}}
                <div class="tab-pane fade {{ $actif('classes') ? 'show active' : '' }}" id="classes" role="tabpanel">
                    <div class="card theme-card shadow-sm">
                        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <h5 class="mb-0 fw-bold"><i class="bi bi-people-fill me-2"></i>Classes de licence</h5>
                            @if($peutParametrer && $parcours->isNotEmpty())
                                <button type="button" class="btn btn-sm shadow-sm" style="{{ $boutonAjout }}" data-bs-toggle="modal" data-bs-target="#classeModal-new"><i class="bi bi-plus-lg"></i> {{ __('configuration.ajouter') }}</button>
                            @endif
                        </div>
                        <div class="card-body">
                            <p class="text-muted small mb-3">Une classe par niveau et par parcours, par exemple « L1 INFO », avec un groupe s'il y en a plusieurs (« L1 INFO G2 »). Les étudiants s'y inscrivent comme dans toute classe ; en fin d'année, ils passent au niveau suivant.</p>
                            @if($classes->isEmpty())
                                <p class="text-muted text-center py-2 mb-0">{{ $parcours->isEmpty() ? 'Créez d\'abord un parcours (onglet « Parcours et maquettes »).' : 'Aucune classe de licence.' }}</p>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead><tr><th>Classe</th><th class="text-center">Niveau</th><th>Parcours</th><th class="text-center">Semestres</th><th class="text-center">Groupe</th>@if($peutParametrer)<th class="text-center">Action</th>@endif</tr></thead>
                                        <tbody>
                                            @foreach($classes as $classe)
                                                @php $p = $parcours->firstWhere('id_parcours', $classe->id_lmd_parcours); $s = \App\Http\Controllers\UniversiteController::semestres((int) $classe->niveau_lmd); @endphp
                                                <tr>
                                                    <td class="fw-bold">{{ $classe->nom_classe }}</td>
                                                    <td class="text-center">{{ $niveaux[$classe->niveau_lmd] ?? '—' }}</td>
                                                    <td>{{ $p ? $p->code.' – '.$p->nom : '—' }}</td>
                                                    <td class="text-center">S{{ $s[0] }} et S{{ $s[1] }}</td>
                                                    <td class="text-center">{{ $classe->groupe ?? '—' }}</td>
                                                    @if($peutParametrer)
                                                        <td class="text-center"><button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#classeModal-{{ $classe->id_classe }}" title="{{ __('configuration.modifier') }}"><i class="bi bi-pencil text-warning"></i></button></td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Parcours --}}
                <div class="tab-pane fade {{ $actif('parcours') ? 'show active' : '' }}" id="parcours" role="tabpanel">
                    <div class="card theme-card shadow-sm">
                        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                            <h5 class="mb-0 fw-bold"><i class="bi bi-diagram-3-fill me-2"></i>Parcours de licence</h5>
                            @if($peutParametrer)
                                <button type="button" class="btn btn-sm shadow-sm" style="{{ $boutonAjout }}" data-bs-toggle="modal" data-bs-target="#parcoursModal-new"><i class="bi bi-plus-lg"></i> {{ __('configuration.ajouter') }}</button>
                            @endif
                        </div>
                        <div class="card-body">
                            <p class="text-muted small mb-3">Domaine, mention et parcours, puis la maquette : les UE de chaque semestre (S1 à S6) et leurs éléments constitutifs, avec les crédits ({{ \App\Http\Controllers\UniversiteController::CREDITS_SEMESTRE }} par semestre, {{ $creditsAttendus }} pour la licence).</p>
                            @if($parcours->isEmpty())
                                <p class="text-muted text-center py-3 mb-0">Aucun parcours. Ajoutez le premier, par exemple « INFO – Informatique de gestion ».</p>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead><tr><th>Code</th><th>Parcours</th><th>Domaine / mention</th><th class="text-center">UE</th><th class="text-center">Crédits</th><th class="text-center">Action</th></tr></thead>
                                        <tbody>
                                            @foreach($parcours as $p)
                                                @php $total = (int) ($credits[$p->id_parcours] ?? 0); @endphp
                                                <tr>
                                                    <td class="fw-bold">{{ $p->code }}</td>
                                                    <td>{{ $p->nom }}@unless($p->actif)<span class="badge bg-secondary ms-1">Fermé</span>@endunless</td>
                                                    <td class="small">{{ collect([$p->domaine, $p->mention])->filter()->implode(' / ') ?: '—' }}</td>
                                                    <td class="text-center">{{ $p->ues_count }}</td>
                                                    <td class="text-center"><span class="{{ $total === $creditsAttendus ? 'text-success fw-semibold' : 'text-warning' }}">{{ $total }} / {{ $creditsAttendus }}</span></td>
                                                    <td class="text-center text-nowrap">
                                                        <a href="{{ route('configuration.universite.maquette', $p->id_parcours) }}" class="btn btn-sm btn-light" title="Maquette"><i class="bi bi-list-ol text-primary"></i> Maquette</a>
                                                        @if($peutParametrer)
                                                            <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#parcoursModal-{{ $p->id_parcours }}" title="{{ __('configuration.modifier') }}"><i class="bi bi-pencil text-warning"></i></button>
                                                            <form method="POST" action="{{ route('configuration.universite.parcours.destroy', $p->id_parcours) }}" class="d-inline" onsubmit="return confirm('Supprimer le parcours {{ $p->code }} et ses {{ $p->ues_count }} UE ?');">
                                                                @csrf @method('DELETE')
                                                                <button class="btn btn-sm btn-light" title="{{ __('configuration.supprimer') }}"><i class="bi bi-trash text-danger"></i></button>
                                                            </form>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Règles --}}
                <div class="tab-pane fade" id="regles" role="tabpanel">
                    <div class="card theme-card shadow-sm">
                        <div class="card-header theme-header"><h5 class="mb-0 fw-bold"><i class="bi bi-calculator me-2"></i>Règles de calcul</h5></div>
                        <div class="card-body">
                            <p class="text-muted small mb-3">Valables pour toutes les classes de licence de l'école. Note d'un élément constitutif aujourd'hui : <strong>{{ \App\Support\Universite\ReglesLmd::formule($regles) }}</strong>.</p>
                            <form method="POST" action="{{ route('configuration.universite.regles') }}" class="row g-3">
                                @csrf @method('PUT')
                                <fieldset class="row g-3 m-0 p-0" @disabled(!$peutParametrer)>
                                    <div class="col-6 col-md-3"><label class="form-label">Poids du devoir</label><input type="number" name="poids_devoir" class="form-control" min="0" max="10" step="0.5" required value="{{ $regles['poids_devoir'] }}"></div>
                                    <div class="col-6 col-md-3"><label class="form-label">Poids de l'examen</label><input type="number" name="poids_examen" class="form-control" min="0.5" max="10" step="0.5" required value="{{ $regles['poids_examen'] }}"></div>
                                    <div class="col-6 col-md-3"><label class="form-label">Note pour acquérir une UE</label><input type="number" name="seuil" class="form-control" min="1" max="20" step="0.5" required value="{{ $regles['seuil'] }}"><div class="form-text">Sur 20.</div></div>
                                    <div class="col-6 col-md-3"><label class="form-label">Crédits pour passer</label><input type="number" name="credits_passage" class="form-control" min="0" max="60" required value="{{ $regles['credits_passage'] }}"><div class="form-text">Sur 60 dans l'année.</div></div>
                                    <div class="col-12">
                                        <label class="form-label">Rattrapage</label>
                                        <select name="rattrapage" class="form-select" data-sans-recherche>
                                            @foreach(\App\Support\Universite\ReglesLmd::RATTRAPAGES as $valeur => $libelle)
                                                <option value="{{ $valeur }}" @selected($regles['rattrapage'] === $valeur)>{{ $libelle }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-check">
                                            <input type="hidden" name="compensation_ue" value="0">
                                            <input class="form-check-input" type="checkbox" name="compensation_ue" value="1" id="compensation_ue" @checked($regles['compensation_ue'])>
                                            <label class="form-check-label" for="compensation_ue">Compensation entre les UE d'un semestre : une moyenne de semestre suffisante fait acquérir toutes ses UE (sauf les UE non compensables).</label>
                                        </div>
                                        <div class="form-check mt-2">
                                            <input type="hidden" name="compensation_semestres" value="0">
                                            <input class="form-check-input" type="checkbox" name="compensation_semestres" value="1" id="compensation_semestres" @checked($regles['compensation_semestres'])>
                                            <label class="form-check-label" for="compensation_semestres">Compensation entre les deux semestres de l'année : une moyenne annuelle suffisante fait acquérir les deux semestres.</label>
                                        </div>
                                    </div>
                                    <div class="col-12"><hr class="my-1"><h6 class="fw-bold mb-0">Délibération et documents</h6></div>
                                    <div class="col-6 col-md-3"><label class="form-label">Points de jury au plus</label><input type="number" name="points_jury_max" class="form-control" min="0" max="5" step="0.25" value="{{ $regles['points_jury_max'] }}"><div class="form-text">Par semestre, avec un motif. 0 : pas de points de jury.</div></div>
                                    <div class="col-12 col-md-9"><label class="form-label">Tutelle (en-tête des relevés et du procès-verbal)</label><input type="text" name="tutelle" class="form-control" maxlength="200" value="{{ $regles['tutelle'] }}"></div>
                                    <div class="col-12 col-md-6"><label class="form-label">Signataire : titre</label><input type="text" name="signataire_titre" class="form-control" maxlength="100" value="{{ $regles['signataire_titre'] }}" placeholder="Le Directeur des études"></div>
                                    <div class="col-12 col-md-6"><label class="form-label">Signataire : nom</label><input type="text" name="signataire_nom" class="form-control" maxlength="100" value="{{ $regles['signataire_nom'] }}" placeholder="Facultatif"></div>
                                    @if($peutParametrer)
                                        <div class="col-12"><button class="btn btn-primary">Enregistrer les règles</button></div>
                                    @endif
                                </fieldset>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- Rémunération des enseignants --}}
                <div class="tab-pane fade" id="remuneration" role="tabpanel">
                    <div class="card theme-card shadow-sm">
                        <div class="card-header theme-header"><h5 class="mb-0 fw-bold"><i class="bi bi-cash-coin me-2"></i>Rémunération des enseignants</h5></div>
                        <div class="card-body">
                            <p class="text-muted small">Les heures viennent des séances de cours validées (Licence → Cours et service). Un <strong>vacataire</strong> est payé au tarif de son grade pour chaque type de cours ;
                                un <strong>permanent</strong> (CDI, CDD) fait ses heures dues dans l'année (en équivalent TD), puis ses heures complémentaires sont payées au taux complémentaire de son grade.
                                Tarifs en F par heure ; 0 = à renseigner.</p>
                            <form method="POST" action="{{ route('configuration.universite.remuneration') }}">
                                @csrf @method('PUT')
                                <fieldset @disabled(!$peutParametrer)>
                                    <div class="row g-3 mb-3">
                                        @foreach(\App\Support\Universite\ServiceEnseignants::TYPES as $t => $libelle)
                                            <div class="col-4 col-md-2"><label class="form-label">1 h de {{ $t }} =</label>
                                                <div class="input-group"><input type="number" name="equivalences[{{ $t }}]" class="form-control" min="0.1" max="5" step="0.05" required value="{{ $grille['equivalences'][$t] }}"><span class="input-group-text">h TD</span></div></div>
                                        @endforeach
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-sm align-middle">
                                            <thead class="text-center"><tr><th class="text-start">Grade</th><th>Heures dues / an<div class="small fw-normal">permanents, éq. TD</div></th>
                                                @foreach(\App\Support\Universite\ServiceEnseignants::TYPES as $t => $libelle)<th>Vacation {{ $t }}<div class="small fw-normal">F / h</div></th>@endforeach
                                                <th>Heure complémentaire<div class="small fw-normal">F / h éq. TD</div></th></tr></thead>
                                            <tbody>
                                                @foreach($grille['grades'] as $cle => $g)
                                                    <tr>
                                                        <td class="fw-semibold">{{ $g['libelle'] }}</td>
                                                        <td><input type="number" name="grades[{{ $cle }}][heures_dues]" class="form-control form-control-sm text-end" min="0" max="1000" step="1" required value="{{ $g['heures_dues'] + 0 }}" aria-label="Heures dues {{ $g['libelle'] }}"></td>
                                                        @foreach([...array_keys(\App\Support\Universite\ServiceEnseignants::TYPES), 'complementaire'] as $tarif)
                                                            <td><input type="number" name="grades[{{ $cle }}][{{ $tarif }}]" class="form-control form-control-sm text-end" min="0" step="50" value="{{ $g[$tarif] + 0 }}" aria-label="{{ $tarif }} {{ $g['libelle'] }}"></td>
                                                        @endforeach
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                    @if($peutParametrer)<button class="btn btn-primary">Enregistrer la rémunération</button>@endif
                                </fieldset>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if($peutParametrer)
        @foreach([null, ...$parcours] as $p)
            @php $pid = $p?->id_parcours ?? 'new'; @endphp
            <div class="modal fade" id="parcoursModal-{{ $pid }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ $p ? route('configuration.universite.parcours.update', $p->id_parcours) : route('configuration.universite.parcours.store') }}" class="modal-content card theme-card">
                        @csrf @if($p) @method('PUT') @endif
                        <div class="modal-header"><h5 class="modal-title">{{ $p ? 'Modifier le parcours' : 'Nouveau parcours de licence' }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                        <div class="modal-body row g-3">
                            <div class="col-4"><label class="form-label">Code *</label><input name="code" class="form-control" maxlength="12" required value="{{ $p?->code }}" placeholder="INFO"></div>
                            <div class="col-8"><label class="form-label">Parcours *</label><input name="nom" class="form-control" maxlength="150" required value="{{ $p?->nom }}" placeholder="Informatique de gestion"></div>
                            <div class="col-6"><label class="form-label">Domaine</label><input name="domaine" class="form-control" maxlength="120" value="{{ $p?->domaine }}" placeholder="Sciences et technologies"></div>
                            <div class="col-6"><label class="form-label">Mention</label><input name="mention" class="form-control" maxlength="120" value="{{ $p?->mention }}" placeholder="Informatique"></div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input type="hidden" name="actif" value="0">
                                    <input class="form-check-input" type="checkbox" name="actif" value="1" id="actif_{{ $pid }}" @checked($p?->actif ?? true)>
                                    <label class="form-check-label" for="actif_{{ $pid }}">Parcours ouvert (décochez s'il ne recrute plus)</label>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Enregistrer</button></div>
                    </form>
                </div>
            </div>
        @endforeach

        @foreach([null, ...$classes] as $classe)
            @php $cid = $classe?->id_classe ?? 'new'; @endphp
            <div class="modal fade" id="classeModal-{{ $cid }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ $classe ? route('configuration.universite.classes.update', $classe->id_classe) : route('configuration.universite.classes.store') }}" class="modal-content card theme-card">
                        @csrf @if($classe) @method('PUT') @endif
                        <div class="modal-header"><h5 class="modal-title">{{ $classe ? 'Modifier '.$classe->nom_classe : 'Nouvelle classe de licence' }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                        <div class="modal-body row g-3">
                            <div class="col-4">
                                <label class="form-label">Niveau *</label>
                                <select name="niveau_lmd" class="form-select" required data-sans-recherche>
                                    @foreach($niveaux as $n => $libelle)
                                        <option value="{{ $n }}" @selected((int) ($classe?->niveau_lmd ?? 1) === $n)>{{ $libelle }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-8">
                                <label class="form-label">Parcours *</label>
                                <select name="id_lmd_parcours" class="form-select" required>
                                    @foreach($parcours as $p)
                                        <option value="{{ $p->id_parcours }}" @selected((int) $classe?->id_lmd_parcours === (int) $p->id_parcours)>{{ $p->code }} – {{ $p->nom }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6"><label class="form-label">Groupe</label><input name="groupe" class="form-control" maxlength="10" value="{{ $classe?->groupe }}" placeholder="G1"><div class="form-text">Facultatif, s'il y a plusieurs groupes.</div></div>
                            <div class="col-12 small text-muted">Le nom de la classe est formé automatiquement : niveau, parcours, groupe.</div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Enregistrer</button></div>
                    </form>
                </div>
            </div>
        @endforeach
    @endif
    @include('modulaire._onglets')
@endsection
