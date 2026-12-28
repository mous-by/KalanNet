@extends('layouts.app')

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('configuration.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active" aria-current="page">Formation modulaire</li>
                </ol>
            </nav>
        </div>
    </div>

    @include('configuration.partials.flash')

    <div class="row g-4">
        <div class="col-12 col-lg-3">@include('configuration._menu')</div>
        <div class="col-12 col-lg-9">

            {{-- Onglet ouvert par défaut : l'étape à faire d'abord (cycles, puis filières), sinon les classes. --}}
            @php $defaut = $cycles->isEmpty() ? 'cycles' : ($filieres->isEmpty() ? 'filieres' : 'cohortes'); $actif = fn ($id) => $id === $defaut; @endphp
            <ul class="nav nav-tabs mb-3" role="tablist" data-onglets="config-modulaire">
                <li class="nav-item"><button class="nav-link text-nowrap {{ $actif('cohortes') ? 'active theme-pill-active' : '' }}" data-bs-toggle="tab" data-bs-target="#cohortes" type="button"><i class="bi bi-people-fill me-1"></i>Classes <span class="badge theme-icon-soft ms-1">{{ $cohortes->count() }}</span></button></li>
                <li class="nav-item"><button class="nav-link text-nowrap {{ $actif('filieres') ? 'active theme-pill-active' : '' }}" data-bs-toggle="tab" data-bs-target="#filieres" type="button"><i class="bi bi-diagram-3-fill me-1"></i>Filières et modules <span class="badge theme-icon-soft ms-1">{{ $filieres->count() }}</span></button></li>
                <li class="nav-item"><button class="nav-link text-nowrap {{ $actif('cycles') ? 'active theme-pill-active' : '' }}" data-bs-toggle="tab" data-bs-target="#cycles" type="button"><i class="bi bi-hourglass-split me-1"></i>Cycles <span class="badge theme-icon-soft ms-1">{{ $cycles->count() }}</span></button></li>
                <li class="nav-item"><button class="nav-link text-nowrap {{ $actif('frais-correction') ? 'active theme-pill-active' : '' }}" data-bs-toggle="tab" data-bs-target="#frais-correction" type="button"><i class="bi bi-calculator me-1"></i>Calcul et frais</button></li>
                @if($peutParametrer)
                    <li class="nav-item"><button class="nav-link text-nowrap {{ $actif('referentiel') ? 'active theme-pill-active' : '' }}" data-bs-toggle="tab" data-bs-target="#referentiel" type="button"><i class="bi bi-cloud-download me-1"></i>Référentiel</button></li>
                @endif
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade {{ $actif('cohortes') ? 'show active' : '' }}" id="cohortes" role="tabpanel">
            {{-- Cohortes --}}
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-people-fill me-2"></i>Classes modulaires (cohortes)</h5>
                    @if($peutParametrer && $cycles->isNotEmpty() && $filieres->isNotEmpty())
                        <button type="button" class="btn btn-sm shadow-sm" style="background-color: var(--theme-accent) !important; color: var(--text-on-accent) !important; border: none;"
                                data-bs-toggle="modal" data-bs-target="#cohorteModal-new">
                            <i class="bi bi-plus-lg"></i> {{ __('configuration.ajouter') }}
                        </button>
                    @endif
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-3">Une classe par cycle, filière, promotion (année d'entrée) et groupe, par exemple « BT AA 2025 G1 ». Les apprenants y restent d'une année à l'autre : on les réinscrit dans la même classe, avec les frais de l'année.</p>
                    <form method="GET" class="d-flex align-items-center flex-wrap gap-2 mb-3">
                        <label for="cohortes_annee" class="small fw-bold text-muted text-uppercase mb-0">Année scolaire</label>
                        <select id="cohortes_annee" name="annee" class="form-select form-select-sm w-auto" data-sans-recherche onchange="this.form.submit()">
                            @foreach($annees as $a)
                                <option value="{{ $a->id_anneeScolaire }}" @selected($annee && (int) $annee->id_anneeScolaire === (int) $a->id_anneeScolaire)>{{ $a->annee }}</option>
                            @endforeach
                            <option value="{{ \App\Support\ClassesAnnee::TOUTES }}" @selected(!$annee)>Toutes les années</option>
                        </select>
                        @if($annee && $masquees > 0)
                            <span class="small text-muted">{{ $masquees }} promotion(s) sortie(s) ou pas encore entrée(s) masquée(s) ·
                                <a href="{{ route('configuration.modulaire', ['annee' => \App\Support\ClassesAnnee::TOUTES]) }}">tout afficher</a></span>
                        @endif
                    </form>
                    @if($cohortes->isEmpty())
                        <p class="text-muted text-center py-2 mb-0">{{ $cycles->isEmpty() || $filieres->isEmpty() ? 'Créez d\'abord un cycle et une filière.' : ($masquees > 0 ? 'Aucune classe en formation pour cette année.' : 'Aucune classe modulaire.') }}</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead><tr><th>Classe</th><th>Cycle</th><th>Filière</th><th class="text-center">Promotion</th><th class="text-center">Groupe</th>@if($peutParametrer)<th class="text-center">Action</th>@endif</tr></thead>
                                <tbody>
                                    @foreach($cohortes as $cohorte)
                                        <tr>
                                            <td class="fw-bold">{{ $cohorte->nom_classe }}</td>
                                            <td>{{ $cycles->firstWhere('id_cycle', $cohorte->id_cycle)?->code ?? '—' }}</td>
                                            <td>{{ $filieres->firstWhere('id_filiere', $cohorte->id_filiere)?->code ?? '—' }}</td>
                                            <td class="text-center">{{ $cohorte->promotion }}</td>
                                            <td class="text-center">{{ $cohorte->groupe ?? '—' }}</td>
                                            @if($peutParametrer)
                                                <td class="text-center"><button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#cohorteModal-{{ $cohorte->id_classe }}" title="{{ __('configuration.modifier') }}"><i class="bi bi-pencil text-warning"></i></button></td>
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
                <div class="tab-pane fade {{ $actif('filieres') ? 'show active' : '' }}" id="filieres" role="tabpanel">
            {{-- Filières --}}
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-diagram-3-fill me-2"></i>Filières et référentiels de modules</h5>
                    @if($peutParametrer)
                        <button type="button" class="btn btn-sm shadow-sm" style="background-color: var(--theme-accent) !important; color: var(--text-on-accent) !important; border: none;"
                                data-bs-toggle="modal" data-bs-target="#filiereModal-new">
                            <i class="bi bi-plus-lg"></i> {{ __('configuration.ajouter') }}
                        </button>
                    @endif
                </div>
                <div class="card-body">
                    @if($filieres->isEmpty())
                        <p class="text-muted text-center py-3 mb-0">Aucune filière. Ajoutez-en une, ou chargez un référentiel (onglet « Charger un référentiel »).</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead><tr><th>Code</th><th>Filière</th><th>Cycle</th><th class="text-center">Modules</th><th class="text-center">Action</th></tr></thead>
                                <tbody>
                                    @foreach($filieres as $filiere)
                                        <tr>
                                            <td class="fw-bold">{{ $filiere->code }}</td>
                                            <td>{{ $filiere->nom_filiere }}@if($filiere->secteur)<span class="badge bg-light text-dark border ms-1">{{ \App\Models\Filiere::SECTEURS[$filiere->secteur] ?? '' }}</span>@endif</td>
                                            <td>{!! $filiere->cycle ? e($filiere->cycle->code) : '<span class="text-warning small">À préciser</span>' !!}</td>
                                            <td class="text-center">{{ $filiere->modules_count }}</td>
                                            <td class="text-center text-nowrap">
                                                <a href="{{ route('configuration.modulaire.filieres.show', $filiere->id_filiere) }}" class="btn btn-sm btn-light" title="Modules"><i class="bi bi-list-ol text-primary"></i> Modules</a>
                                                @if($peutParametrer)
                                                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#filiereModal-{{ $filiere->id_filiere }}" title="{{ __('configuration.modifier') }}"><i class="bi bi-pencil text-warning"></i></button>
                                                    <form method="POST" action="{{ route('configuration.modulaire.filieres.destroy', $filiere->id_filiere) }}" class="d-inline" onsubmit="return confirm('Supprimer la filière {{ $filiere->code }} et ses {{ $filiere->modules_count }} modules ?');">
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
                <div class="tab-pane fade {{ $actif('cycles') ? 'show active' : '' }}" id="cycles" role="tabpanel">
            {{-- Cycles --}}
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-hourglass-split me-2"></i>Cycles de formation</h5>
                    @if($peutParametrer)
                        <button type="button" class="btn btn-sm shadow-sm" style="background-color: var(--theme-accent) !important; color: var(--text-on-accent) !important; border: none;"
                                data-bs-toggle="modal" data-bs-target="#cycleModal-new">
                            <i class="bi bi-plus-lg"></i> {{ __('configuration.ajouter') }}
                        </button>
                    @endif
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-3">Durée normale de la formation et durée maximale, rattrapage compris. Il n'y a pas de redoublement : l'apprenant repasse en session les modules non validés.</p>
                    @if($cycles->isEmpty())
                        <div class="text-center py-3">
                            <p class="text-muted mb-2">Aucun cycle pour l'instant.</p>
                            @if($peutParametrer)
                                <form method="POST" action="{{ route('configuration.modulaire.cycles.defaut') }}">
                                    @csrf
                                    <button class="btn btn-outline-primary btn-sm"><i class="bi bi-magic me-1"></i>Créer BT (4 ans, 6 au plus) et CAP (2 ans, 4 au plus)</button>
                                </form>
                            @endif
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead><tr><th>Code</th><th>Nom</th><th class="text-center">Durée</th><th class="text-center">Durée maximale</th><th class="text-center">Filières</th>@if($peutParametrer)<th class="text-center">Action</th>@endif</tr></thead>
                                <tbody>
                                    @foreach($cycles as $cycle)
                                        <tr>
                                            <td class="fw-bold">{{ $cycle->code }}</td>
                                            <td>{{ $cycle->nom }}@if($cycle->aUnPalier())<div class="small text-muted">Palier {{ $cycle->palier_code }} en fin de {{ $cycle->palier_annee }}e année</div>@endif</td>
                                            <td class="text-center">{{ $cycle->duree_annees }} ans</td>
                                            <td class="text-center">{{ $cycle->duree_max_annees }} ans</td>
                                            <td class="text-center">{{ $cycle->filieres_count }}</td>
                                            @if($peutParametrer)
                                                <td class="text-center text-nowrap">
                                                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#cycleModal-{{ $cycle->id_cycle }}" title="{{ __('configuration.modifier') }}"><i class="bi bi-pencil text-warning"></i></button>
                                                    <form method="POST" action="{{ route('configuration.modulaire.cycles.destroy', $cycle->id_cycle) }}" class="d-inline" onsubmit="return confirm('Supprimer ce cycle ?');">
                                                        @csrf @method('DELETE')
                                                        <button class="btn btn-sm btn-light" title="{{ __('configuration.supprimer') }}"><i class="bi bi-trash text-danger"></i></button>
                                                    </form>
                                                </td>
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
                <div class="tab-pane fade {{ $actif('frais-correction') ? 'show active' : '' }}" id="frais-correction" role="tabpanel">
            {{-- Règles de calcul (public ou privé) --}}
            @php $regles = \App\Support\Modulaire\ReglesModulaires::depuis($ecole); @endphp
            <div class="card theme-card shadow-sm mb-3">
                <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-calculator me-2"></i>Règles de calcul</h5>
                    @if($regles->parDefaut())<span class="badge bg-light text-dark">Règles par défaut</span>@endif
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-3">Chaque établissement, public ou privé, règle ses calculs. Les modules <strong>disciplinaires</strong> (enseignement général : maths, français, EPS…) ne comptent ni dans le relevé de compétences, ni dans la moyenne, ni dans les dettes et la condition du diplôme.</p>
                    @if($peutParametrer)
                        <form method="POST" action="{{ route('configuration.modulaire.regles') }}" class="row g-3">
                            @csrf @method('PUT')
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Note retenue d'un module</label>
                                <select name="note_retenue" class="form-select form-select-sm" data-sans-recherche>
                                    @foreach(\App\Support\Modulaire\ReglesModulaires::NOTES_RETENUES as $cle => $libelle)
                                        <option value="{{ $cle }}" @selected($regles->noteRetenue === $cle)>{{ $libelle }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Moyenne de l'apprenant</label>
                                <select name="moyenne" class="form-select form-select-sm" data-sans-recherche>
                                    @foreach(\App\Support\Modulaire\ReglesModulaires::MOYENNES as $cle => $libelle)
                                        <option value="{{ $cle }}" @selected($regles->moyenne === $cle)>{{ $libelle }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <div class="small fw-semibold mb-1">Coefficients des catégories</div>
                                <div class="small text-muted mb-2">Ils pèsent les copies dans les frais « par copie pondérée », et la moyenne si elle est pondérée.</div>
                                <div class="row g-2">
                                    @foreach(\App\Support\Modulaire\Rubriques::REGLABLES as $rubrique)
                                        <div class="col-sm-4">
                                            <label class="form-label small mb-1">{{ \App\Support\Modulaire\Rubriques::LIBELLES[$rubrique] }}</label>
                                            <input type="number" name="coefficients[{{ $rubrique }}]" class="form-control form-control-sm" min="0.1" max="20" step="0.1" required value="{{ rtrim(rtrim(number_format($regles->coefficient($rubrique), 2, '.', ''), '0'), '.') }}">
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                            <div class="col-12 d-flex gap-2 flex-wrap">
                                <button class="btn btn-sm btn-primary">Enregistrer</button>
                                @unless($regles->parDefaut())
                                    <button class="btn btn-sm btn-outline-secondary" name="action" value="defaut" formnovalidate onclick="return confirm('Remettre les règles par défaut ?');">Remettre par défaut</button>
                                @endunless
                            </div>
                        </form>
                    @else
                        <ul class="small mb-0">
                            <li>{{ \App\Support\Modulaire\ReglesModulaires::NOTES_RETENUES[$regles->noteRetenue] }}</li>
                            <li>{{ \App\Support\Modulaire\ReglesModulaires::MOYENNES[$regles->moyenne] }}</li>
                            <li>Coefficients : @foreach(\App\Support\Modulaire\Rubriques::REGLABLES as $rubrique){{ \App\Support\Modulaire\Rubriques::LIBELLES[$rubrique] }} {{ str_replace('.', ',', (string) $regles->coefficient($rubrique)) }}@unless($loop->last) · @endunless @endforeach</li>
                        </ul>
                    @endif
                </div>
            </div>

            {{-- Frais de correction --}}
            @php $reglageFrais = \App\Support\Modulaire\FraisCorrection::reglage($ecole); @endphp
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-cash-coin me-2"></i>Frais de correction</h5>
                    <a href="{{ route('modulaire.frais') }}" class="btn btn-sm btn-light">État des frais</a>
                </div>
                <div class="card-body">
                    <p class="text-muted small">Dans le public, chaque copie corrigée est payée à part du salaire (475 F CFA par défaut). Dans le privé, les enseignants restent payés selon leur contrat : pas de frais par défaut.</p>
                    @if($peutParametrer)
                        <form method="POST" action="{{ route('configuration.modulaire.frais') }}" class="row g-2 align-items-end">
                            @csrf @method('PUT')
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Mode</label>
                                <select name="mode" class="form-select form-select-sm" data-sans-recherche>
                                    <option value="defaut" @selected($reglageFrais['par_defaut'])>Par défaut ({{ $ecole->estPublique() ? '475 F par copie' : 'aucun frais' }})</option>
                                    @foreach(\App\Support\Modulaire\FraisCorrection::MODES as $cle => $libelle)
                                        <option value="{{ $cle }}" @selected(!$reglageFrais['par_defaut'] && $reglageFrais['mode'] === $cle)>{{ $libelle }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">Montant (F CFA)</label>
                                <input type="number" name="montant" class="form-control form-control-sm" min="0" value="{{ $reglageFrais['par_defaut'] ? '' : $reglageFrais['montant'] }}" placeholder="{{ $reglageFrais['montant'] ?: '' }}">
                            </div>
                            <div class="col-md-3"><button class="btn btn-sm btn-primary w-100">Enregistrer</button></div>
                        </form>
                    @else
                        <p class="mb-0">{{ \App\Support\Modulaire\FraisCorrection::MODES[$reglageFrais['mode']] }}@if($reglageFrais['montant']) : {{ number_format($reglageFrais['montant'], 0, ',', ' ') }} F CFA @endif</p>
                    @endif
                </div>
            </div>

            {{-- Signature du Directeur des études sur le résultat de module --}}
            <div class="card theme-card shadow-sm mt-3">
                <div class="card-header theme-header">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-pen me-2"></i>Signature du Directeur des études</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small">Imprimés sous la signature du « Résultat de module ». Laissés vides : seulement « Le Directeur des études », sans nom.</p>
                    @if($peutParametrer)
                        <form method="POST" action="{{ route('configuration.modulaire.signataire') }}" class="row g-2 align-items-end">
                            @csrf @method('PUT')
                            <div class="col-md-5">
                                <label class="form-label small mb-1" for="de_titre">Titre</label>
                                <input type="text" name="de_titre" id="de_titre" class="form-control form-control-sm" maxlength="100" value="{{ old('de_titre', $ecole->modulaire_de_titre) }}" placeholder="Le Directeur des études">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1" for="de_nom">Prénom et nom</label>
                                <input type="text" name="de_nom" id="de_nom" class="form-control form-control-sm" maxlength="150" value="{{ old('de_nom', $ecole->modulaire_de_nom) }}" placeholder="Ex. : Moussa Traoré">
                            </div>
                            <div class="col-md-3"><button class="btn btn-sm btn-primary w-100">Enregistrer</button></div>
                        </form>
                    @else
                        <p class="mb-0">{{ $ecole->modulaire_de_titre ?: 'Le Directeur des études' }}@if($ecole->modulaire_de_nom) : <b>{{ $ecole->modulaire_de_nom }}</b>@endif</p>
                    @endif
                </div>
            </div>
                </div>
                <div class="tab-pane fade {{ $actif('referentiel') ? 'show active' : '' }}" id="referentiel" role="tabpanel">
            {{-- Chargement d'un référentiel de modules --}}
            @if($peutParametrer)
                <div class="card theme-card shadow-sm">
                    <div class="card-header theme-header">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-cloud-download me-2"></i>Charger un référentiel de modules</h5>
                    </div>
                    <form method="POST" action="{{ route('configuration.modulaire.referentiel') }}" class="card-body">
                        @csrf
                        <p class="text-muted small">Cochez les filières à créer avec leur liste de modules. Vous pourrez ensuite modifier chaque module (intitulé, rubrique, année prévue, seuil), en ajouter ou en supprimer. Une filière déjà présente garde ses modules : seuls les numéros manquants sont ajoutés.</p>
                        <div class="row g-2 mb-3">
                            @foreach($referentiel['filieres'] as $f)
                                @php $present = in_array($f['code'], $codesPresents, true); @endphp
                                <div class="col-12 col-md-6">
                                    <div class="border rounded p-2 h-100">
                                        <div class="form-check mb-0">
                                            <input class="form-check-input" type="checkbox" name="codes[]" value="{{ $f['code'] }}" id="ref-{{ $f['code'] }}" @checked(!$present && in_array($f['code'], old('codes', []), true))>
                                            <label class="form-check-label" for="ref-{{ $f['code'] }}">
                                                <strong>{{ $f['code'] }}</strong> – {{ $f['nom'] }}
                                                <span class="text-muted small">({{ count($f['modules']) }} modules)</span>
                                                @if($present)<span class="badge bg-success-subtle text-success ms-1">déjà présente</span>@endif
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-6">
                                <label class="form-label">Cycle des filières chargées</label>
                                <select name="id_cycle" class="form-select">
                                    <option value="">À préciser plus tard</option>
                                    @foreach($cycles as $cycle)
                                        <option value="{{ $cycle->id_cycle }}">{{ $cycle->libelle() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 text-md-end">
                                <button class="btn btn-primary"><i class="bi bi-download me-1"></i>Charger les filières cochées</button>
                            </div>
                        </div>
                    </form>
                </div>
            @endif
                </div>
            </div>
        </div>
    </div>

    @if($peutParametrer)
        @foreach([null, ...$cycles] as $cycle)
            @php $cid = $cycle?->id_cycle ?? 'new'; @endphp
            <div class="modal fade" id="cycleModal-{{ $cid }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ $cycle ? route('configuration.modulaire.cycles.update', $cycle->id_cycle) : route('configuration.modulaire.cycles.store') }}" class="modal-content card theme-card">
                        @csrf @if($cycle) @method('PUT') @endif
                        <div class="modal-header"><h5 class="modal-title">{{ $cycle ? 'Modifier le cycle' : 'Nouveau cycle' }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                        <div class="modal-body row g-3">
                            <div class="col-4"><label class="form-label">Code *</label><input name="code" class="form-control" maxlength="12" required value="{{ $cycle?->code }}" placeholder="BT"></div>
                            <div class="col-8"><label class="form-label">Nom *</label><input name="nom" class="form-control" maxlength="120" required value="{{ $cycle?->nom }}" placeholder="Brevet de technicien"></div>
                            <div class="col-6"><label class="form-label">Durée (années) *</label><input type="number" name="duree_annees" class="form-control" min="1" max="10" required value="{{ $cycle?->duree_annees ?? 2 }}"></div>
                            <div class="col-6"><label class="form-label">Durée maximale *</label><input type="number" name="duree_max_annees" class="form-control" min="1" max="15" required value="{{ $cycle?->duree_max_annees ?? 4 }}"><div class="form-text">Rattrapage compris.</div></div>
                            <div class="col-6"><label class="form-label">Palier (code)</label><input name="palier_code" class="form-control" maxlength="12" value="{{ $cycle?->palier_code }}" placeholder="CAP"></div>
                            <div class="col-6"><label class="form-label">Palier en fin d'année</label><input type="number" name="palier_annee" class="form-control" min="1" max="9" value="{{ $cycle?->palier_annee }}" placeholder="2"></div>
                            <div class="col-12 form-text mt-0">Facultatif. Le BT passe par le CAP en fin de 2e année : les documents du palier (relevés, résultats, listes avec et sans dette) portent sur les modules des années 1 à 2.</div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Enregistrer</button></div>
                    </form>
                </div>
            </div>
        @endforeach

        @foreach([null, ...$filieres] as $filiere)
            @php $fid = $filiere?->id_filiere ?? 'new'; @endphp
            <div class="modal fade" id="filiereModal-{{ $fid }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ $filiere ? route('configuration.modulaire.filieres.update', $filiere->id_filiere) : route('configuration.modulaire.filieres.store') }}" class="modal-content card theme-card">
                        @csrf @if($filiere) @method('PUT') @endif
                        <div class="modal-header"><h5 class="modal-title">{{ $filiere ? 'Modifier la filière' : 'Nouvelle filière' }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                        <div class="modal-body row g-3">
                            <div class="col-4"><label class="form-label">Code *</label><input name="code" class="form-control" maxlength="12" required value="{{ $filiere?->code }}" placeholder="AA"></div>
                            <div class="col-8"><label class="form-label">Nom *</label><input name="nom_filiere" class="form-control" maxlength="100" required value="{{ $filiere?->nom_filiere }}" placeholder="Agroalimentaire"></div>
                            <div class="col-12">
                                <label class="form-label">Cycle</label>
                                <select name="id_cycle" class="form-select">
                                    <option value="">À préciser</option>
                                    @foreach($cycles as $cycle)
                                        <option value="{{ $cycle->id_cycle }}" @selected((int) $filiere?->id_cycle === (int) $cycle->id_cycle)>{{ $cycle->libelle() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Secteur</label>
                                <select name="secteur" class="form-select" data-sans-recherche>
                                    <option value="">À préciser</option>
                                    @foreach(\App\Models\Filiere::SECTEURS as $code => $libelle)
                                        <option value="{{ $code }}" @selected($filiere?->secteur === $code)>{{ $libelle }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Colonne de la filière dans les tableaux d'effectifs du rapport (tertiaire ou industrie).</div>
                            </div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Enregistrer</button></div>
                    </form>
                </div>
            </div>
        @endforeach

        @foreach([null, ...$cohortes] as $cohorte)
            @php $kid = $cohorte?->id_classe ?? 'new'; @endphp
            <div class="modal fade" id="cohorteModal-{{ $kid }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ $cohorte ? route('configuration.modulaire.cohortes.update', $cohorte->id_classe) : route('configuration.modulaire.cohortes.store') }}" class="modal-content card theme-card">
                        @csrf @if($cohorte) @method('PUT') @endif
                        <div class="modal-header"><h5 class="modal-title">{{ $cohorte ? 'Modifier '.$cohorte->nom_classe : 'Nouvelle classe modulaire' }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                        <div class="modal-body row g-3">
                            <div class="col-6">
                                <label class="form-label">Cycle *</label>
                                <select name="id_cycle" class="form-select" required>
                                    @foreach($cycles as $cycle)
                                        <option value="{{ $cycle->id_cycle }}" @selected((int) $cohorte?->id_cycle === (int) $cycle->id_cycle)>{{ $cycle->code }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Filière *</label>
                                <select name="id_filiere" class="form-select" required>
                                    @foreach($filieres as $filiere)
                                        <option value="{{ $filiere->id_filiere }}" @selected((int) $cohorte?->id_filiere === (int) $filiere->id_filiere)>{{ $filiere->code }} – {{ $filiere->nom_filiere }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6"><label class="form-label">Promotion (année d'entrée) *</label><input type="number" name="promotion" class="form-control" min="2000" max="2100" required value="{{ $cohorte?->promotion ?? now()->year }}"></div>
                            <div class="col-6"><label class="form-label">Groupe</label><input name="groupe" class="form-control" maxlength="10" value="{{ $cohorte?->groupe }}" placeholder="G1"><div class="form-text">Facultatif, s'il y a plusieurs groupes.</div></div>
                            <div class="col-12 small text-muted">Le nom de la classe est formé automatiquement : cycle, filière, promotion, groupe.</div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Enregistrer</button></div>
                    </form>
                </div>
            </div>
        @endforeach
    @endif
    @include('modulaire._onglets')
@endsection
