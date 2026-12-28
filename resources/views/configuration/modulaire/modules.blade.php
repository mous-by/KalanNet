@extends('layouts.app')

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('configuration.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('configuration.modulaire') }}">Formation modulaire</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $filiere->code }}</li>
                </ol>
            </nav>
        </div>
    </div>

    @include('configuration.partials.flash')

    @php
        $parAnnee = $modules->groupBy(fn ($m) => $m->annee_formation ?? 0)->sortKeys();
    @endphp

    <div class="row g-4">
        <div class="col-12 col-lg-3">@include('configuration._menu')</div>
        <div class="col-12 col-lg-9">
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-list-ol me-2"></i>{{ $filiere->code }} – {{ $filiere->nom_filiere }}
                        <span class="badge bg-light text-dark ms-1">{{ $filiere->cycle?->code ?? 'cycle à préciser' }}</span></h5>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('configuration.modulaire.modules.modele') }}" class="btn btn-sm btn-light"><i class="bi bi-file-earmark-excel text-success me-1"></i>Modèle Excel</a>
                        @if($peutParametrer)
                            <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#importModal"><i class="bi bi-upload me-1"></i>Importer</button>
                            <button type="button" class="btn btn-sm shadow-sm" style="background-color: var(--theme-accent) !important; color: var(--text-on-accent) !important; border: none;"
                                    data-bs-toggle="modal" data-bs-target="#moduleModal-new">
                                <i class="bi bi-plus-lg"></i> Ajouter un module
                            </button>
                        @endif
                    </div>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-3 small text-muted mb-3">
                        <span><strong>{{ $modules->count() }}</strong> modules</span>
                        @foreach($modules->groupBy(fn ($m) => $m->rubrique === 'transversale' ? 'generale' : $m->rubrique) as $rub => $liste)
                            <span>{{ $rubriques[$rub] ?? $rub }} : <strong>{{ $liste->count() }}</strong></span>
                        @endforeach
                    </div>

                    @if($anomalies)
                        <div class="alert alert-warning py-2 small">
                            <i class="bi bi-exclamation-triangle me-1"></i><strong>À vérifier :</strong> {{ implode(' ', $anomalies) }}
                        </div>
                    @endif

                    @if($modules->isEmpty())
                        <p class="text-muted text-center py-4 mb-0">Aucun module. Ajoutez-les un par un ou importez le modèle Excel rempli.</p>
                    @else
                        @if($modules->count() > 5)
                            @include('partials.filtre-liste', ['cible' => '.ligne-module-config', 'placeholder' => 'Filtrer : n°, intitulé ou rubrique'])
                        @endif
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead>
                                    <tr><th class="text-center">N°</th><th>Intitulé</th><th>Rubrique</th><th class="text-center">Coef.</th><th class="text-center">Année</th><th class="text-center">Seuil</th>@if($peutParametrer)<th class="text-center">Action</th>@endif</tr>
                                </thead>
                                <tbody>
                                    @foreach($modules as $module)
                                        <tr class="ligne-module-config">
                                            <td class="text-center fw-bold">{{ $module->numero }}</td>
                                            <td>
                                                {{ $module->intitule }}
                                                @if($module->enseignement_general)<span class="badge bg-info-subtle text-info-emphasis ms-1" title="Hors relevé de compétences, moyenne et dettes">Disciplinaire</span>@endif
                                                @if($module->est_stage)<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Stage</span>@endif
                                            </td>
                                            <td class="small">{{ $rubriques[$module->rubrique] ?? $module->rubrique }}</td>
                                            <td class="text-center">{{ str_replace('.', ',', (string) $module->coefficient()) }}</td>
                                            <td class="text-center">{{ $module->annee_formation ? $module->annee_formation.'e' : '—' }}</td>
                                            <td class="text-center">{{ rtrim(rtrim(number_format($module->seuil, 2, ',', ''), '0'), ',') }}</td>
                                            @if($peutParametrer)
                                                <td class="text-center text-nowrap">
                                                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#moduleModal-{{ $module->id_module }}" title="{{ __('configuration.modifier') }}"><i class="bi bi-pencil text-warning"></i></button>
                                                    <form method="POST" action="{{ route('configuration.modulaire.modules.destroy', $module->id_module) }}" class="d-inline" onsubmit="return confirm('Supprimer le module {{ $module->numero }} ?');">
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

                        @if($parAnnee->keys()->filter()->isNotEmpty())
                            <div class="d-flex flex-wrap gap-2 mt-3 small">
                                @foreach($parAnnee as $annee => $liste)
                                    <span class="badge bg-light text-dark border">{{ $annee ? $annee.'e année' : 'Année non précisée' }} : {{ $liste->count() }}</span>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if($peutParametrer)
        <div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('configuration.modulaire.modules.import', $filiere->id_filiere) }}" enctype="multipart/form-data" class="modal-content card theme-card">
                    @csrf
                    <div class="modal-header"><h5 class="modal-title">Importer les modules de {{ $filiere->code }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                    <div class="modal-body">
                        <p class="small text-muted">Remplissez le <a href="{{ route('configuration.modulaire.modules.modele') }}">modèle Excel</a>. Un module dont le numéro existe déjà est mis à jour ; les autres sont ajoutés. Le fichier est vérifié en entier : à la moindre erreur, rien n'est importé.</p>
                        <input type="file" name="fichier" class="form-control" accept=".xlsx,.xls" required>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Importer</button></div>
                </form>
            </div>
        </div>

        @foreach([null, ...$modules] as $module)
            @php $mid = $module?->id_module ?? 'new'; @endphp
            <div class="modal fade" id="moduleModal-{{ $mid }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-scrollable">
                    <form method="POST" action="{{ $module ? route('configuration.modulaire.modules.update', $module->id_module) : route('configuration.modulaire.modules.store', $filiere->id_filiere) }}" class="modal-content card theme-card">
                        @csrf @if($module) @method('PUT') @endif
                        <div class="modal-header"><h5 class="modal-title">{{ $module ? 'Modifier le module '.$module->numero : 'Nouveau module' }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                        <div class="modal-body row g-3">
                            <div class="col-3"><label class="form-label">N° *</label><input type="number" name="numero" class="form-control" min="1" max="999" required value="{{ $module?->numero ?? (($modules->max('numero') ?? 0) + 1) }}"></div>
                            <div class="col-9"><label class="form-label">Intitulé *</label><input name="intitule" class="form-control" maxlength="255" required value="{{ $module?->intitule }}"></div>
                            <div class="col-md-6">
                                <label class="form-label">Rubrique *</label>
                                <select name="rubrique" class="form-select" required>
                                    @foreach($rubriques as $cle => $libelle)
                                        <option value="{{ $cle }}" @selected(($module?->rubrique ?? 'particuliere') === $cle)>{{ $libelle }} (coef. {{ str_replace('.', ',', (string) \App\Support\Modulaire\ReglesModulaires::pour((int) $filiere->id_ecole)->coefficient($cle)) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Année prévue</label>
                                <select name="annee_formation" class="form-select">
                                    <option value="">—</option>
                                    @for($a = 1; $a <= $dureeMax; $a++)
                                        <option value="{{ $a }}" @selected($module?->annee_formation === $a)>{{ $a }}e année</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="col-md-3"><label class="form-label">Seuil (/100) *</label><input type="number" name="seuil" class="form-control" min="0" max="100" step="0.5" required value="{{ $module?->seuil ?? 60 }}"></div>
                            <div class="col-md-4"><label class="form-label">Volume horaire</label><input type="number" name="volume_horaire" class="form-control" min="0" max="5000" value="{{ $module?->volume_horaire }}"></div>
                            <div class="col-md-8 d-flex flex-column justify-content-end gap-1">
                                <div class="form-text">Catégorie « disciplinaire » : enseignement général (maths, français, EPS…), hors relevé de compétences, moyenne et dettes.</div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="est_stage" value="1" id="st-{{ $mid }}" @checked($module?->est_stage)>
                                    <label class="form-check-label" for="st-{{ $mid }}">Stage en entreprise</label>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Enregistrer</button></div>
                    </form>
                </div>
            </div>
        @endforeach
    @endif
@endsection
